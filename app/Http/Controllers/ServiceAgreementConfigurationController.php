<?php

namespace App\Http\Controllers;

use App\Models\ApplicationWorkflow;
use App\Models\ServiceAgreementSetting;
use App\Models\ServiceAgreementTemplate;
use App\Models\User;
use App\Support\PSC\AgreementClauseHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ServiceAgreementConfigurationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);
        $global = $request->query('section') === 'global';
        $templates = $global ? collect() : ServiceAgreementTemplate::with(['workflow', 'currentVersion'])
            ->orderBy('category')->orderBy('application_workflow_id')->orderByDesc('is_default')->orderBy('name')->get();
        $template = ! $global && $request->filled('template')
            ? $templates->find($request->integer('template')) ?? abort(404)
            : null;
        $settings = $global ? ServiceAgreementSetting::findOrFail(1) : null;

        return response()->view('crm.configuration.service-agreements.index', [
            'title' => 'PSC CRM - Service Agreement Configuration',
            'templates' => $templates,
            'template' => $template,
            'global' => $global,
            'settings' => $settings,
            'types' => ServiceAgreementTemplate::TYPES,
            'workflows' => $global ? collect() : ApplicationWorkflow::whereIn('category', array_keys(ServiceAgreementTemplate::TYPES))
                ->orderBy('name')->get(['id', 'name', 'category']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function saveTemplate(Request $request, ?ServiceAgreementTemplate $template = null): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $category = $request->input('category');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(ServiceAgreementTemplate::TYPES))],
            'application_workflow_id' => ['nullable', 'integer', Rule::exists('application_workflows', 'id')
                ->where('category', is_string($category) ? $category : '')],
            'current_version' => [$template ? 'required' : 'nullable', 'integer'],
            'is_default' => ['sometimes', 'boolean'],
            'subheading' => ['nullable', 'string', 'max:250'],
            'clauses' => ['required', 'string', 'max:60000'],
            'scope' => ['required', 'array', 'min:1', 'max:50'],
            'scope.*' => ['required', 'array:text,included'],
            'scope.*.text' => ['required', 'string', 'max:500'],
            'scope.*.included' => ['sometimes', 'boolean'],
            'exclusions' => ['nullable', 'string', 'max:10000'],
        ]);
        $clauses = AgreementClauseHtml::clean($data['clauses']);
        if (trim(html_entity_decode(strip_tags($clauses))) === '') {
            throw ValidationException::withMessages(['clauses' => 'Enter the approved agreement clauses.']);
        }

        $saved = DB::transaction(function () use ($request, $template, $data, $clauses): ServiceAgreementTemplate {
            // Serialise writes across template groups, including those without any templates yet.
            ServiceAgreementSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $record = $template ? ServiceAgreementTemplate::findOrFail($template->id) : new ServiceAgreementTemplate;
            if ($record->exists && $record->version !== (int) $data['current_version']) {
                throw ValidationException::withMessages(['current_version' => 'This template changed. Reload it before saving.']);
            }
            $workflow = isset($data['application_workflow_id']) ? (int) $data['application_workflow_id'] : null;
            $group = ServiceAgreementTemplate::where('category', $data['category'])->where('application_workflow_id', $workflow)
                ->when($record->exists, fn ($query) => $query->whereKeyNot($record->id));
            if ($workflow === null && (clone $group)->exists()) {
                throw ValidationException::withMessages(['application_workflow_id' => 'This application type already has a default template. Edit that template instead.']);
            }

            $moved = $record->exists && ($record->category !== $data['category'] || $record->application_workflow_id !== $workflow);
            if ($moved && $record->is_default) {
                $replacement = ServiceAgreementTemplate::where('category', $record->category)
                    ->where('application_workflow_id', $record->application_workflow_id)->whereKeyNot($record->id)->oldest('id')->first();
                $replacement?->update(['is_default' => true]);
            }
            $default = $workflow === null || $request->boolean('is_default')
                || ! (clone $group)->where('is_default', true)->exists();
            if ($default) {
                $group->where('is_default', true)->update(['is_default' => false]);
            }
            $record->fill([
                'name' => $data['name'], 'category' => $data['category'],
                'application_workflow_id' => $workflow, 'is_default' => $default, 'version' => ($record->version ?? 0) + 1,
            ])->save();
            $record->currentVersion()->create([
                'version' => $record->version,
                'created_by' => $request->user()->id,
                'content' => [
                    'name' => $record->name, 'category' => $record->category,
                    'application_workflow_id' => $workflow,
                    'subheading' => $data['subheading'] ?? null,
                    'clauses' => $clauses,
                    'scope' => array_values(array_map(fn ($row) => [
                        'text' => $row['text'], 'included' => (bool) ($row['included'] ?? false),
                    ], $data['scope'])),
                    'exclusions' => $data['exclusions'] ?? null,
                ],
            ]);

            return $record;
        });

        return redirect()->route('configuration.service-agreements', ['template' => $saved->id])
            ->with('success', 'Template version '.$saved->version.' saved.');
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'guide' => ['nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
            'costs' => ['sometimes', 'array', 'max:50'],
            'costs.*' => ['required', 'array:name,type,service_category,amount,included'],
            'costs.*.name' => ['required', 'string', 'max:150'],
            'costs.*.type' => ['required', Rule::in(array_keys(ServiceAgreementSetting::COST_TYPES))],
            'costs.*.amount' => ['exclude_unless:costs.*.type,fixed', 'required', 'numeric', 'decimal:0,2', 'between:0,9999999.99'],
            'costs.*.service_category' => ['exclude_unless:costs.*.type,linked', 'required', Rule::in(['government', 'third-party'])],
            'costs.*.included' => ['sometimes', 'boolean'],
            'subject' => ['required', 'string', 'max:250', 'not_regex:/[\r\n]/'],
            'message' => ['required', 'string', 'max:10000'],
            'expiry_days' => ['required', 'integer', 'between:2,365'],
            'reminder_days' => ['required', 'integer', 'min:1', 'lt:expiry_days'],
            'bank_account' => ['nullable', 'array:name,bsb,number'],
            'bank_account.name' => ['nullable', 'required_with:bank_account.bsb,bank_account.number', 'string', 'max:150'],
            'bank_account.bsb' => ['nullable', 'required_with:bank_account.name,bank_account.number', 'regex:/\A\d{3}-?\d{3}\z/'],
            'bank_account.number' => ['nullable', 'required_with:bank_account.name,bank_account.bsb', 'regex:/\A\d{4,12}\z/'],
        ]);
        $guide = $request->file('guide');
        $path = $guide?->store('service-agreement-guides', 'local');
        abort_if($guide && ! $path, 503, 'The Consumer Guide could not be saved.');
        $costs = [];
        foreach ($data['costs'] ?? [] as $row) {
            $item = ['name' => $row['name'], 'type' => $row['type'], 'included' => (bool) ($row['included'] ?? false)];
            if ($row['type'] === 'fixed') {
                $item['amount_cents'] = (int) round((float) $row['amount'] * 100);
            }
            if ($row['type'] === 'linked') {
                $item['service_category'] = $row['service_category'];
            }
            $costs[] = $item;
        }
        try {
            DB::transaction(function () use ($data, $costs, $path, $guide): void {
                $settings = ServiceAgreementSetting::whereKey(1)->lockForUpdate()->firstOrFail();
                $settings->fill([
                    'preferences' => [
                        'costs' => $costs, 'subject' => $data['subject'], 'message' => $data['message'],
                        'expiry_days' => (int) $data['expiry_days'], 'reminder_days' => (int) $data['reminder_days'],
                    ],
                    'bank_account' => filled($data['bank_account']['name'] ?? null) ? $data['bank_account'] : null,
                ]);
                if ($path) {
                    $settings->fill(['guide_path' => $path, 'guide_name' => $guide->getClientOriginalName()]);
                }
                $settings->save();
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return redirect()->route('configuration.service-agreements', ['section' => 'global'])
            ->with('success', 'Global settings saved.');
    }

    public function guide(Request $request): Response
    {
        $this->authorizeAdmin($request);
        $settings = ServiceAgreementSetting::findOrFail(1);
        $headers = ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'];
        if ($settings->guide_path) {
            $disk = Storage::disk('local');
            abort_unless($disk->exists($settings->guide_path), 404);

            return $disk->download($settings->guide_path, 'OMARA-Consumer-Guide.pdf', $headers);
        }

        return response()->download($settings->bundledGuide(), 'OMARA-Consumer-Guide.pdf', $headers);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless(in_array($request->user()->account_type, [User::ACCOUNT_TYPE_ADMIN, 'Super Admin'], true), 403);
    }
}
