<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\StudyIntake;
use App\Models\StudyIntakeVersion;
use App\Models\User;
use App\Support\PSC\RecordNotes;
use App\Support\PSC\StudyIntakeForm;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Throwable;

class StudyIntakeController extends Controller
{
    public function prepare(Request $request, int $application)
    {
        $data = $request->validate(['template' => ['required', Rule::in(array_keys(StudyIntake::TEMPLATES))]]);
        $intake = DB::transaction(function () use ($request, $application, $data): StudyIntake {
            $record = $this->staffRecord($request, $application, lock: true);
            if (! isset(StudyIntake::templatesFor($record)[$data['template']])) {
                throw ValidationException::withMessages(['template' => 'This form is disabled for the application type or subtype.']);
            }
            if (! filter_var($record->client?->email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['email' => 'Add a valid client email address first.']);
            }
            $intake = StudyIntake::firstOrCreate([
                'application_id' => $record->id, 'client_id' => $record->client_id, 'template' => $data['template'],
            ], ['link_key' => Str::random(64)]);

            return $intake;
        });

        return redirect()->route('applications.email', ['recordId' => $application, 'study_form' => $intake->id, 'purpose' => 'send']);
    }

    public function view(Request $request, int $application, int $intake, StudyIntakeForm $form)
    {
        $record = $this->staffRecord($request, $application);
        $intake = StudyIntake::where('application_id', $record->id)->where('client_id', $record->client_id)
            ->whereNotNull('sent_at')->findOrFail($intake);
        $versions = StudyIntakeVersion::where('study_intake_id', $intake->id)->orderByDesc('version');
        $version = $request->filled('version') ? (clone $versions)->where('version', $request->integer('version'))->firstOrFail() : null;
        $values = $version?->answers ?? $intake->draft_answers ?? $intake->answers ?? $form->prefill($record->client, $record->sourceLead);
        $sections = $form->sections($intake->template);
        if ($request->query('export') === 'word') {
            return app(\App\Support\PSC\StudyFormDocument::class)->word($intake->title(), $sections, $values);
        }
        if ($request->query('export') === 'print') {
            return response()->view('crm.applications.study-form-print', [
                'title' => $intake->title(),
                'rows' => app(\App\Support\PSC\StudyFormDocument::class)->rows($sections, $values),
            ])->header('Cache-Control', 'private, no-store');
        }

        return response()->view('crm.applications.study-form-view', [
            'application' => $record, 'intake' => $intake, 'values' => $values, 'sections' => $sections,
            'version' => $version, 'versions' => $versions->get(['version', 'created_at']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request, int $application)
    {
        $intake = DB::transaction(function () use ($request, $application) {
            $record = $this->staffRecord($request, $application, lock: true);
            $email = $record->client?->email;
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['email' => 'Add a valid email address to the client profile first.']);
            }

            $existing = StudyIntake::where('application_id', $record->id)->where('template', 'legacy')->first();
            abort_if($existing?->submitted_at, 409, 'The intake has already been submitted.');
            $intake = StudyIntake::updateOrCreate(['application_id' => $record->id, 'template' => 'legacy'], [
                'client_id' => $record->client_id,
                'link_key' => $existing?->client_id === $record->client_id ? $existing->link_key : Str::random(64),
            ]);

            return [$intake, $email];
        });

        [$form, $email] = $intake;
        $url = URL::temporarySignedRoute('study-intake.show', now()->addDays(14), [
            'key' => $form->link_key, 'recipient' => hash_hmac('sha256', $email, config('app.key')),
        ]);
        try {
            $sent = Mail::raw("Please complete your Study Application Intake Form using the link below. It expires in 14 days.\n\n".$url,
                fn (Message $message) => $message->to($email)->subject('Study Application Intake Form'));
        } catch (Throwable $error) {
            report($error);
            $sent = null;
        }
        if ($sent !== null) {
            $form->update(['sent_at' => now(), 'sent_to' => $email]);
        }

        return $sent === null
            ? $this->backToForms($application)->withErrors(['email' => 'Email delivery could not be confirmed.'])
            : $this->backToForms($application)->with('success', 'Study intake link emailed to the client.');
    }

    public function show(Request $request, string $key, StudyIntakeForm $form)
    {
        [$record, $intake] = $this->clientRecord($request, $key);

        return response()->view('website.study-intake', [
            'submitted' => (bool) $intake->submitted_at,
            'values' => $intake->submitted_at ? [] : ($intake->draft_answers ?? $intake->answers ?? $form->prefill($record->client, $record->sourceLead)),
            'sections' => $form->sections($intake->template),
            'intake' => $intake,
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function submit(Request $request, string $key, StudyIntakeForm $form)
    {
        DB::transaction(function () use ($request, $key, $form): void {
            [$record, $intake] = $this->clientRecord($request, $key, lock: true);
            if (! $intake->submitted_at) {
                $this->checkRevision($request, $intake);
                $answers = $form->validated($request, $intake->template);
                if ($request->input('intent') === 'draft') {
                    $this->version($intake, $answers, 'draft');
                    $intake->update(['draft_answers' => $answers, 'draft_saved_at' => now()]);
                } else {
                    $this->version($intake, $answers, 'client');
                    $this->saveAnswers($record, $intake, $answers, null);
                    $intake->update(['submitted_at' => now(), 'draft_answers' => null, 'draft_saved_at' => null]);
                }
            }
        });

        return redirect()->to($request->fullUrl())->with('success',
            $request->input('intent') === 'draft' ? 'Draft saved. Use the same link to continue.' : null);
    }

    public function correct(Request $request, int $application, StudyIntakeForm $form)
    {
        DB::transaction(function () use ($request, $application, $form): void {
            $record = $this->staffRecord($request, $application, lock: true);
            $query = StudyIntake::where('application_id', $record->id)->where('client_id', $record->client_id);
            $intake = $request->filled('intake') ? $query->whereNotNull('sent_at')->findOrFail($request->integer('intake'))
                : $query->where('template', 'legacy')->whereNotNull('submitted_at')->firstOrFail();
            $this->checkRevision($request, $intake);
            $answers = $form->validated($request, $intake->template);
            $this->version($intake, $answers, 'staff');
            if ($intake->submitted_at) {
                $this->saveAnswers($record, $intake, $answers, $request->user());
            } else {
                $intake->update(['draft_answers' => $answers, 'draft_saved_at' => now()]);
            }
        });

        return $this->backToForms($application)->with('success', 'Study intake responses saved.');
    }

    private function checkRevision(Request $request, StudyIntake $intake): void
    {
        if (($intake->template !== 'legacy' || $request->has('revision'))
            && $request->integer('revision', -1) !== (int) $intake->revision) {
            throw ValidationException::withMessages(['revision' => 'The form changed. Reload it before saving again.']);
        }
    }

    private function version(StudyIntake $intake, array $answers, string $source): void
    {
        if ($intake->revision === 0 && $intake->answers !== null) {
            StudyIntakeVersion::create(['study_intake_id' => $intake->id, 'version' => 1,
                'answers' => $intake->answers, 'source' => 'legacy', 'created_at' => $intake->submitted_at ?? now()]);
            $intake->revision = 1;
        }
        $intake->revision++;
        StudyIntakeVersion::create(['study_intake_id' => $intake->id, 'version' => $intake->revision,
            'answers' => $answers, 'source' => $source, 'created_at' => now()]);
        $intake->save();
    }

    private function saveAnswers(Application $record, StudyIntake $intake, array $answers, ?User $user): void
    {
        if (($answers['goals'] ?? '') !== ($intake->answers['goals'] ?? '')) {
            $notes = app(RecordNotes::class);
            $rows = $notes->all($record->notes);
            $index = array_search($intake->goals_note_id, array_column($rows, 'id'), true);
            $body = trim((string) ($answers['goals'] ?? ''));
            $changes = [
                'author' => $user?->name ?? 'Client (Study intake)',
                'user_id' => $user?->id,
                'datetime' => now()->toIso8601String(),
            ];

            if ($index !== false && $body === '') {
                array_splice($rows, $index, 1);
                $intake->goals_note_id = null;
            } elseif ($body !== '') {
                if ($index === false) {
                    $intake->goals_note_id = (string) Str::uuid();
                    array_unshift($rows, $changes + ['id' => $intake->goals_note_id, 'body' => 'Study goals: '.$body]);
                } else {
                    $rows[$index]['body'] = 'Study goals: '.$body;
                    $rows[$index]['edited_by'] = $user?->name ?? 'Client (Study intake)';
                    $rows[$index]['edited_at'] = now()->toIso8601String();
                }
            }
            $encoded = json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (strlen($encoded) > 60000) {
                throw ValidationException::withMessages(['goals' => 'The application notes do not have enough room for these study goals.']);
            }
            $record->update(['notes' => $encoded]);
        }

        $intake->update(['answers' => $answers]);
    }

    private function staffRecord(Request $request, int $id, bool $lock = false): Application
    {
        return Application::assignedTo($request->user())->where('category', 'Study')
            ->with('client')->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function clientRecord(Request $request, string $key, bool $lock = false): array
    {
        $id = StudyIntake::where('link_key', $key)->firstOrFail()->application_id;
        $record = Application::where('category', 'Study')->with('client')
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
        $intake = StudyIntake::where('application_id', $id)->where('link_key', $key)
            ->where('client_id', $record->client_id)->firstOrFail();
        abort_unless($intake->template === 'legacy' || $intake->sent_at, 404);
        $recipient = $request->query('recipient');
        abort_unless($record->client?->email && is_string($recipient)
            && hash_equals(hash_hmac('sha256', $record->client->email, config('app.key')), $recipient), 404);

        return [$record, $intake];
    }

    private function backToForms(int $id)
    {
        return redirect()->route('applications.show', ['application' => $id, 'tab' => 'forms']);
    }
}
