<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\StudyIntake;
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
use Throwable;

class StudyIntakeController extends Controller
{
    public function send(Request $request, int $application)
    {
        $intake = DB::transaction(function () use ($request, $application) {
            $record = $this->staffRecord($request, $application, lock: true);
            $email = $record->client?->email;
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['email' => 'Add a valid email address to the client profile first.']);
            }

            $existing = StudyIntake::where('application_id', $record->id)->first();
            abort_if($existing?->submitted_at, 409, 'The intake has already been submitted.');
            $intake = StudyIntake::updateOrCreate(['application_id' => $record->id], [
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

        return $sent === null
            ? $this->backToForms($application)->withErrors(['email' => 'Email delivery could not be confirmed.'])
            : $this->backToForms($application)->with('success', 'Study intake link emailed to the client.');
    }

    public function show(Request $request, string $key, StudyIntakeForm $form)
    {
        [$record, $intake] = $this->clientRecord($request, $key);

        return response()->view('website.study-intake', [
            'submitted' => (bool) $intake->submitted_at,
            'values' => $intake->submitted_at ? [] : $form->prefill($record->client),
            'sections' => $form->sections(),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function submit(Request $request, string $key, StudyIntakeForm $form)
    {
        DB::transaction(function () use ($request, $key, $form): void {
            [$record, $intake] = $this->clientRecord($request, $key, lock: true);
            if (! $intake->submitted_at) {
                $answers = $form->validated($request);
                $this->saveAnswers($record, $intake, $answers, null);
                $intake->update(['submitted_at' => now()]);
            }
        });

        return redirect()->to($request->fullUrl());
    }

    public function correct(Request $request, int $application, StudyIntakeForm $form)
    {
        DB::transaction(function () use ($request, $application, $form): void {
            $record = $this->staffRecord($request, $application, lock: true);
            $intake = StudyIntake::where('application_id', $record->id)->where('client_id', $record->client_id)
                ->whereNotNull('submitted_at')->firstOrFail();
            $this->saveAnswers($record, $intake, $form->validated($request), $request->user());
        });

        return $this->backToForms($application)->with('success', 'Study intake responses saved.');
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
                    $rows[$index]['edited_by'] = $user->name;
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

    private function staffRecord(Request $request, int $id, bool $lock): Application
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
