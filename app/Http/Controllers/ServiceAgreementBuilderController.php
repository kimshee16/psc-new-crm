<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\MigrationAgent;
use App\Models\ServiceAgreement;
use App\Models\ServiceAgreementSetting;
use App\Models\ServiceAgreementTemplate;
use App\Services\DocuSignSandbox;
use App\Support\PSC\ServiceAgreementBuilder;
use App\Support\PSC\ServiceAgreementSigning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ServiceAgreementBuilderController extends Controller
{
    public function show(Request $request, int $application, ServiceAgreementBuilder $builder): Response
    {
        $record = $this->application($request, $application);
        $template = ServiceAgreementTemplate::defaultFor($record->category, $record->application_workflow_id);
        $agreement = $this->active($record) ?? ServiceAgreement::where('application_id', $record->id)->latest('version')->first();
        abort_if($agreement && (int) $agreement->client_id !== (int) $record->client_id, 409, 'The client on this application has changed.');
        $problem = $agreement ? [] : $builder->problems($record, $template);
        $stage = $agreement && $agreement->status !== 'Draft'
            ? 6
            : ($agreement ? max(1, min($request->integer('stage', $agreement->stage), $agreement->stage)) : 1);
        $draft = $agreement?->draft ?? [];
        $agents = MigrationAgent::orderBy('first_name')->orderBy('last_name')->get()
            ->filter(fn (MigrationAgent $agent) => $builder->agentIsReady($agent))->keyBy('id');
        $agent = $agents->get($draft['agent_id'] ?? null);
        $configuration = ServiceAgreementSetting::findOrFail(1);
        $settings = $configuration->values();
        $fees = $builder->fees($record, $draft['costs'] ?? []);
        $signature = $agreement && $stage >= 5 && $agent ? $this->signature($agent) : null;

        return response()->view('crm.applications.agreement-builder.index', [
            'title' => 'PSC CRM - Service Agreement', 'record' => $record, 'agreement' => $agreement,
            'problem' => $problem, 'stage' => $stage, 'draft' => $draft, 'agents' => $agents, 'agent' => $agent,
            'signature' => $signature,
            'subtype' => $builder->subtype($record), 'address' => $builder->address($record),
            'fees' => $fees,
            'requiresGuardian' => $this->requiresGuardian($record),
            'signingAvailable' => app(DocuSignSandbox::class)->configured(),
            'reviewChecks' => $agreement && $stage >= 5
                ? $builder->reviewChecks($record, $draft, $fees, $signature !== null, $this->guideAvailable($configuration))
                : [],
            'variants' => $agreement && $stage === 2 ? $builder->variants($record)->get() : collect(),
            'guideName' => $configuration->guide_name ?? 'OMARA-Consumer-Guide.pdf',
            'subject' => strtr($settings['subject'], ['{subclass}' => (string) $builder->subtype($record)]),
            'message' => strtr($settings['message'], ['{client_name}' => trim($record->client?->first_name.' '.$record->client?->surname)]),
            'history' => ServiceAgreement::where('application_id', $record->id)->orderByDesc('version')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, int $application, ServiceAgreementBuilder $builder): RedirectResponse
    {
        DB::transaction(function () use ($request, $application, $builder): void {
            $record = $this->application($request, $application, lock: true);
            if ($this->active($record)) {
                return;
            }
            $template = ServiceAgreementTemplate::defaultFor($record->category, $record->application_workflow_id);
            $problems = $builder->problems($record, $template);
            if ($problems !== []) {
                throw ValidationException::withMessages(['application' => $problems]);
            }

            $agreement = ServiceAgreement::create([
                'application_id' => $record->id, 'client_id' => $record->client_id,
                'version' => 1 + (int) ServiceAgreement::where('application_id', $record->id)->max('version'),
                'status' => 'Draft', 'stage' => 1, 'revision' => 1,
                'service_agreement_template_version_id' => $template->currentVersion->id,
                'draft' => $builder->templateDefaults($template->currentVersion) + [
                    'agent_id' => $record->migrationAgentDetails->id, 'other_agents' => [], 'dependants' => [], 'instalments' => [],
                ],
            ]);
            $agreement->log('created', $request->user());
        });

        return $this->back($application, 1);
    }

    public function save(Request $request, int $application, ServiceAgreementBuilder $builder): RedirectResponse
    {
        $form = $request->validate([
            'stage' => ['required', 'integer', 'between:1,6'],
            'revision' => ['required', 'integer', 'min:1'],
            'action' => ['nullable', Rule::in(['continue', 'reset', 'switch', 'send'])],
        ]);
        $stage = (int) $form['stage'];
        $action = $form['action'] ?? 'continue';
        abort_if($action === 'send' && $stage !== 6, 422);
        DB::transaction(function () use ($request, $application, $builder, $stage, $action, $form): void {
            $record = $this->application($request, $application, lock: true);
            $agreement = $this->active($record) ?? abort(404);
            abort_unless($agreement->status === 'Draft' && $stage <= $agreement->stage, 409);
            abort_if($agreement->client_id !== $record->client_id, 409, 'The client on this application has changed.');
            if ($agreement->revision !== (int) $form['revision']) {
                throw ValidationException::withMessages(['revision' => 'This draft changed. Reload the page before saving.']);
            }
            $draft = $agreement->draft;
            $next = $stage === 6 ? 6 : $stage + 1;
            if ($stage === 2 && $action !== 'continue') {
                $selected = $request->validate(['template_id' => ['required', 'integer']]);
                $template = $builder->variants($record)->findOrFail($selected['template_id']);
                $version = $template->currentVersion;
                $draft = $builder->templateDefaults($version) + $draft;
                $draft['instalments'] = [];
                $agreement->service_agreement_template_version_id = $version->id;
                $next = 2;
            } else {
                if ($stage >= 5) {
                    $this->validateReview($record, $builder, $draft);
                }
                $updates = match ($stage) {
                    1 => $this->parties($request, $builder, $record),
                    2 => $this->scope($request),
                    3 => $this->costs($request, $builder, $record, $draft['costs']),
                    4 => $this->instalments($request, $builder, $record, $draft),
                    5 => [],
                    6 => $this->email($request),
                };
                $draft = $updates + $draft;
            }
            if ($action === 'send') {
                $this->sendForSignature($record, $agreement, $builder, $draft, $request);
                return;
            }
            $agreement->update(['draft' => $draft, 'stage' => $next, 'revision' => $agreement->revision + 1]);
            $agreement->log($stage === 5 ? 'reviewed' : 'edited', $request->user(), ServiceAgreement::STAGES[$stage]);
        });

        return $this->back($application, $action === 'continue' ? min(6, $stage + 1) : $stage)
            ->with('success', $action === 'send' ? 'Agreement sent for signature.' : 'Agreement draft saved.');
    }

    private function requiresGuardian(Application $record): bool
    {
        return $record->client?->dob && $record->client->dob->diffInYears(today('Australia/Sydney')) < 18;
    }

    private function sendForSignature(Application $record, ServiceAgreement $agreement, ServiceAgreementBuilder $builder, array $draft, Request $request): void
    {
        $signing = app(ServiceAgreementSigning::class);
        $signer = $signing->signer($record, $draft);
        if (empty($signer['name']) || ! filter_var($signer['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['signer' => 'Check the signer in Stage 1 before sending. A minor client needs a parent or legal guardian.']);
        }
        $agent = MigrationAgent::findOrFail($draft['agent_id']);
        $fees = $builder->fees($record, $draft['costs']);
        $preview = [
            'agent' => $agent,
            'agents' => MigrationAgent::findMany($draft['other_agents'])->keyBy('id'),
            'signature' => $this->signature($agent),
            'subtype' => $builder->subtype($record),
            'address' => $builder->address($record),
            'fees' => $fees,
        ];
        try {
            $id = $signing->send($record, $agreement, $draft, $preview);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['delivery' => 'DocuSign did not respond. Retry this draft to recover or send its envelope.']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['delivery' => $exception->getMessage()]);
        }

        $agreement->update([
            'status' => 'Sent', 'envelope_id' => $id, 'draft' => $draft, 'stage' => 6,
            'revision' => $agreement->revision + 1,
            'delivery' => ['signer' => $signer, 'fees' => $fees, 'sent_at' => now()->toISOString(), 'sent_by' => $request->user()->id],
        ]);
        $agreement->log('sent', $request->user());
    }

    public function manage(Request $request, int $application, ServiceAgreementSigning $signing): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['sync', 'remind', 'void', 'copy'])],
            'reason' => ['required_if:action,void', 'nullable', Rule::in([
                'Fee or scope changed', 'Client details corrected', 'Payment schedule changed', 'Sent in error',
            ])],
        ]);
        try {
            $stage = DB::transaction(function () use ($request, $application, $signing, $data): int {
                $record = $this->application($request, $application, lock: true);
                $agreement = ServiceAgreement::where('application_id', $record->id)->latest('version')->firstOrFail();
                abort_unless((int) $agreement->client_id === (int) $record->client_id, 409);

                if ($data['action'] === 'copy') {
                    abort_unless(in_array($agreement->status, ['Declined', 'Expired', 'Voided'], true), 409);
                    return $this->copyDraft($agreement, $request);
                }

                abort_unless($agreement->status === 'Sent' && $agreement->envelope_id, 409);
                $signing->sync($agreement, $request->user());
                if ($agreement->status !== 'Sent') {
                    return 6;
                }
                if ($data['action'] === 'remind') {
                    $signing->remind($agreement);
                    $agreement->log('reminded', $request->user());
                }
                if ($data['action'] === 'void') {
                    $signing->void($agreement, $data['reason']);
                    $agreement->update(['status' => 'Voided']);
                    $agreement->log('voided', $request->user(), $data['reason']);

                    return $this->copyDraft($agreement, $request);
                }
                return 6;
            });
        } catch (ConnectionException) {
            return $this->back($application, 6)->withErrors(['delivery' => 'DocuSign did not respond. Try refreshing the envelope status.']);
        } catch (RuntimeException $exception) {
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $exception;
            }

            return $this->back($application, 6)->withErrors(['delivery' => $exception->getMessage()]);
        }

        return $this->back($application, $stage);
    }

    public function download(Request $request, int $application, int $agreement, string $file, ServiceAgreementSigning $signing): Response
    {
        $record = $this->application($request, $application);
        $version = ServiceAgreement::where('application_id', $record->id)
            ->where('client_id', $record->client_id)->where('status', 'Signed')->findOrFail($agreement);

        return Storage::disk('local')->download($signing->filePath($version, $file), $file.'.pdf');
    }

    private function copyDraft(ServiceAgreement $agreement, Request $request): int
    {
        $copy = $agreement->replicate(['envelope_id', 'delivery']);
        $copy->fill(['status' => 'Draft', 'version' => $agreement->version + 1, 'stage' => 1, 'revision' => 1])->save();
        $copy->log('created', $request->user(), 'Copied from version '.$agreement->version);

        return 1;
    }

    private function validateReview(Application $record, ServiceAgreementBuilder $builder, array $draft): void
    {
        $agent = MigrationAgent::find($draft['agent_id'] ?? null);
        $configuration = ServiceAgreementSetting::findOrFail(1);
        $checks = $builder->reviewChecks($record, $draft, $builder->fees($record, $draft['costs']),
            $builder->agentIsReady($agent) && $this->signature($agent) !== null, $this->guideAvailable($configuration));
        $missing = array_keys(array_filter($checks, fn ($value) => ! $value));
        if ($missing !== []) {
            throw ValidationException::withMessages(['review' => array_map(fn ($item) => 'Review required: '.$item, $missing)]);
        }
    }

    private function guideAvailable(ServiceAgreementSetting $configuration): bool
    {
        return $configuration->guide_path
            ? Storage::disk('local')->exists($configuration->guide_path)
            : is_file($configuration->bundledGuide());
    }

    private function parties(Request $request, ServiceAgreementBuilder $builder, Application $record): array
    {
        $data = $request->validate([
            'agent_id' => ['required', 'integer'],
            'other_agents' => ['nullable', 'array', 'max:10'],
            'other_agents.*' => ['integer', 'distinct', 'different:agent_id'],
            'dependants' => ['nullable', 'array', 'max:30'],
            'dependants.*' => ['array:name,dob,minor'],
            'dependants.*.name' => ['nullable', 'required_with:dependants.*.dob,dependants.*.minor', 'string', 'max:150'],
            'dependants.*.dob' => ['nullable', 'required_with:dependants.*.name,dependants.*.minor', 'date_format:Y-m-d',
                'before_or_equal:'.today('Australia/Sydney')->format('Y-m-d')],
            'dependants.*.minor' => ['sometimes', 'in:1'],
        ]);
        foreach ([$data['agent_id'], ...($data['other_agents'] ?? [])] as $index => $id) {
            if (! $builder->agentIsReady(MigrationAgent::find($id))) {
                throw ValidationException::withMessages([$index === 0 ? 'agent_id' : 'other_agents' => 'Select registered agents with signatures.']);
            }
        }

        $guardian = $this->requiresGuardian($record)
            ? $request->validate([
                'guardian.name' => ['required', 'string', 'max:150'],
                'guardian.email' => ['required', 'email:rfc', 'max:254'],
                'guardian.capacity' => ['required', Rule::in(['Parent', 'Legal Guardian'])],
            ])['guardian']
            : null;

        return [
            'guardian' => $guardian,
            'agent_id' => (int) $data['agent_id'], 'other_agents' => array_map('intval', $data['other_agents'] ?? []),
            'dependants' => array_values(array_filter($data['dependants'] ?? [], fn ($row) => filled($row['name'] ?? null))),
        ];
    }

    private function scope(Request $request): array
    {
        $data = $request->validate([
            'scope' => ['required', 'array', 'max:50'],
            'scope.*' => ['array:text,included'],
            'scope.*.text' => ['required', 'string', 'max:500'],
            'scope.*.included' => ['sometimes', 'boolean'],
            'exclusions' => ['nullable', 'string', 'max:10000'],
        ]);
        $scope = array_values(array_map(fn ($row) => [
            'text' => $row['text'], 'included' => (bool) ($row['included'] ?? false),
        ], $data['scope']));
        if (! in_array(true, array_column($scope, 'included'), true)) {
            throw ValidationException::withMessages(['scope' => 'Select at least one included service.']);
        }

        return ['scope' => $scope, 'exclusions' => $data['exclusions'] ?? ''];
    }

    private function costs(Request $request, ServiceAgreementBuilder $builder, Application $record, array $items): array
    {
        $data = $request->validate(['included' => ['sometimes', 'array'], 'included.*' => ['integer', Rule::in(array_keys($items))]]);
        $included = array_map('intval', $data['included'] ?? []);
        foreach ($items as $key => &$item) {
            $item['included'] = in_array($key, $included, true);
        }
        $missing = $builder->fees($record, $items)['missing'];
        if ($missing) {
            throw ValidationException::withMessages(['fees' => 'Add matching lines in Services for '.implode(', ', $missing).'.']);
        }

        return ['costs' => $items];
    }

    private function instalments(Request $request, ServiceAgreementBuilder $builder, Application $record, array $draft): array
    {
        $money = ['required', 'numeric', 'decimal:0,2', 'between:0,999999999.99'];
        $data = $request->validate([
            'instalments' => ['required', 'array', 'max:30'],
            'instalments.*' => ['array:milestone,due_date,description,professional,disbursement'],
            'instalments.*.milestone' => ['required', Rule::in(array_keys(ServiceAgreementBuilder::MILESTONES))],
            'instalments.*.due_date' => ['exclude_unless:instalments.*.milestone,date', 'required', 'date_format:Y-m-d'],
            'instalments.*.description' => ['exclude_unless:instalments.*.milestone,other', 'required', 'string', 'max:250'],
            'instalments.*.professional' => ['exclude_if:instalments.*.milestone,unused', ...$money],
            'instalments.*.disbursement' => ['exclude_if:instalments.*.milestone,unused', ...$money],
        ]);
        $instalments = [];
        foreach ($data['instalments'] as $row) {
            if ($row['milestone'] !== 'unused') {
                $instalments[] = [
                    'milestone' => $row['milestone'], 'due_date' => $row['due_date'] ?? null,
                    'description' => $row['description'] ?? null,
                    'professional_cents' => (int) round((float) $row['professional'] * 100),
                    'disbursement_cents' => (int) round((float) $row['disbursement'] * 100),
                ];
            }
        }
        $this->review($record, $builder, ['instalments' => $instalments] + $draft);

        return ['instalments' => $instalments];
    }

    private function review(Application $record, ServiceAgreementBuilder $builder, array $draft): array
    {
        $fees = $builder->fees($record, $draft['costs']);
        if ($fees['missing'] || ! $builder->allocated($draft['instalments'], $fees)) {
            throw ValidationException::withMessages(['instalments' => 'Resolve missing fee lines and allocate both fee totals before continuing.']);
        }

        return [];
    }

    private function email(Request $request): array
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:250', 'not_regex:/[\r\n]/'],
            'message' => ['required', 'string', 'max:10000'],
            'cc' => ['nullable', 'string', 'max:2000'],
        ]);
        $cc = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['cc'] ?? '')))));
        validator(['cc' => $cc], ['cc' => ['array', 'max:10'], 'cc.*' => ['email:rfc']])->validate();

        return ['email' => ['subject' => $data['subject'], 'message' => $data['message'], 'cc' => $cc]];
    }

    private function signature(MigrationAgent $agent): ?string
    {
        $disk = Storage::disk('local');
        $mime = $disk->mimeType($agent->signature_path);
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($agent->signature_path));
    }

    private function application(Request $request, int $id, bool $lock = false): Application
    {
        if ($lock) {
            abort_unless(app(\App\Support\PSC\CrmAccess::class)->allows($request->user(), 'applications', 'edit'), 403);
        }

        return Application::assignedTo($request->user())->whereIn('category', array_keys(ServiceAgreementTemplate::TYPES))
            ->with(['client', 'workflow', 'migrationAgent.migrationAgentDetails'])
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function active(Application $record): ?ServiceAgreement
    {
        return ServiceAgreement::where('application_id', $record->id)->whereIn('status', ['Draft', 'Sent'])->latest('version')->first();
    }

    private function back(int $application, int $stage): RedirectResponse
    {
        return redirect()->route('applications.agreement.builder.edit', ['application' => $application, 'stage' => $stage]);
    }
}
