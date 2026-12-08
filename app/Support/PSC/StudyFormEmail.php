<?php

namespace App\Support\PSC;

use App\Models\Application;
use App\Models\StudyIntake;
use App\Models\StudyIntakeVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class StudyFormEmail
{
    public function context(Request $request, Application $record): ?array
    {
        if (! $request->has('study_form')) {
            return null;
        }
        $intake = StudyIntake::where('application_id', $record->id)->where('client_id', $record->client_id)
            ->findOrFail($request->integer('study_form'));
        $purpose = $request->query('purpose');
        abort_unless($record->category === 'Study' && in_array($purpose, ['send', 'remind', 'more'], true), 404);
        abort_if($purpose === 'remind' && (! $intake->sent_at || $intake->submitted_at), 409);
        abort_if($purpose === 'more' && ! $intake->submitted_at, 409);
        $client = $record->client;
        if (! filter_var($client?->email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['to' => 'Add a valid client email address first.']);
        }

        $link = URL::temporarySignedRoute('study-intake.show', now()->addDays(14), [
            'key' => $intake->link_key, 'recipient' => hash_hmac('sha256', $client->email, config('app.key')),
        ]);
        $sent = $intake->sent_at?->timezone('Australia/Sydney')->format('j F Y') ?? '';
        [$subject, $message] = match ($purpose) {
            'remind' => ['Reminder: Please complete your study application form - Progress Study',
                "I am following up on the application form we sent you on {$sent}. We have not received it yet, and we would like to keep your application moving.\n\nYou can complete it here:\n\n{$link}\n\nIf you have already started, you can pick up where you left off. Please check the details we have filled in and add the rest. If you need help or your plans have changed, please reply to this email."],
            'more' => ['Additional action needed: Your study application form - Progress Study',
                "Thank you for submitting your application form. We have reviewed it and need a few more details before we can move forward.\n\nPlease provide the following:\n\n- [Section or question]\n- [Section or question]\n\nYou can reopen your form here:\n\n{$link}\n\nIf a question does not apply or you need help, please reply to this email."],
            default => ['Your study application form - Progress Study',
                "Thank you for choosing Progress Study to help with your study plans in Australia. To move forward with your application, please complete the form below:\n\n{$link}\n\nCheck your prefilled details and have your passport handy so your names and dates match. Answer each applicable question and skip anything that does not apply.\n\nOnce you submit the form, our team will review it and contact you about the next steps. If you need help, please reply to this email."],
        };

        return [
            'intake' => $intake, 'purpose' => $purpose, 'recipient' => $client->email,
            'subject' => $subject, 'body' => 'Hi '.$client->first_name.",\n\n".$message."\n\nKind regards,\n".$request->user()->name,
            'url' => route('applications.email', ['recordId' => $record->id, 'study_form' => $intake->id, 'purpose' => $purpose]),
        ];
    }

    public function recordDelivery(array $form): void
    {
        DB::transaction(function () use ($form): void {
            $reference = $form['intake'];
            Application::whereKey($reference->application_id)->lockForUpdate()->firstOrFail();
            $intake = StudyIntake::findOrFail($reference->id);
            if ($form['purpose'] !== 'remind' && $intake->submitted_at && $reference->revision === $intake->revision) {
                $revision = $intake->revision + 1;
                StudyIntakeVersion::create(['study_intake_id' => $intake->id, 'version' => $revision,
                    'answers' => $intake->answers ?? [], 'source' => 'reopened', 'created_at' => now()]);
                $intake->fill(['draft_answers' => $intake->answers, 'draft_saved_at' => now(), 'submitted_at' => null,
                    'revision' => $revision]);
            }
            $intake->fill(['sent_at' => now(), 'sent_to' => $form['recipient']])->save();
        });
    }

    public function validateLink(array $form, string $body): void
    {
        $path = route('study-intake.show', ['key' => $form['intake']->link_key]);
        foreach (preg_split('/\s+/', $body) as $part) {
            if (str_starts_with($part, $path.'?')) {
                $link = Request::create($part);
                $recipient = $link->query('recipient');
                if (is_string($recipient) && hash_equals(hash_hmac('sha256', $form['recipient'], config('app.key')), $recipient)
                    && URL::hasValidSignature($link)) {
                    return;
                }
            }
        }
        throw ValidationException::withMessages(['body' => 'Keep the original private form link in the email.']);
    }
}
