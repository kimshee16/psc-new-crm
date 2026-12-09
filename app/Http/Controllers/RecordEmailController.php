<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Client;
use App\Models\Organisation;
use App\Support\PSC\StudyFormEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordEmailController extends Controller
{
    public function show(Request $request, string $recordId): View|Response
    {
        $context = $this->context($request, $recordId);
        $history = $this->history($context)->where('status', 'sent')->latest('sent_at')->paginate(15);

        $data = $context + [
            'history' => $history,
            'templates' => config('record-email.templates', []),
            'submissionId' => (string) Str::uuid(),
        ];

        return $context['studyForm']
            ? response()->view('crm.email.compose', $data)->header('Cache-Control', 'private, no-store')
                ->header('Referrer-Policy', 'no-referrer')
            : view('crm.email.compose', $data);
    }

    public function submit(Request $request, string $recordId): JsonResponse|RedirectResponse
    {
        $context = $this->context($request, $recordId);
        $data = $request->validate([
            'intent' => ['required', Rule::in(['preview', 'test', 'send'])],
            'submission_id' => ['required', 'uuid'],
            'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:50000'],
            'to' => ['nullable', 'string', 'max:4000'],
            'cc' => ['nullable', 'string', 'max:4000'],
            'bcc' => ['nullable', 'string', 'max:4000'],
            'attachments' => ['sometimes', 'array', 'max:5'],
            'attachments.*' => ['required', 'file', 'max:4096', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,jpg,jpeg,png'],
        ]);
        $subject = strtr($data['subject'], $context['fields']);
        $body = strtr($data['body'], $context['fields']);
        if (mb_strlen($subject) > 255 || preg_match('/[\r\n]/', $subject) || trim($subject) === '') {
            throw ValidationException::withMessages(['subject' => 'The merged subject must be one line and between 1 and 255 characters.']);
        }

        $attachments = $data['attachments'] ?? [];
        if (array_sum(array_map(fn ($file) => $file->getSize(), $attachments)) > 8 * 1024 * 1024) {
            throw ValidationException::withMessages(['attachments' => 'Combined attachments must be 8 MB or less.']);
        }

        if ($data['intent'] === 'preview') {
            return response()->json([
                'subject' => $subject, 'body' => $body,
                'attachments' => array_map(fn ($file) => $file->getClientOriginalName(), $attachments),
            ]);
        }

        $test = $data['intent'] === 'test';
        $studyForm = $context['studyForm'];
        if ($studyForm) {
            if ($test || trim((string) ($data['to'] ?? '')) !== $studyForm['recipient']
                || filled($data['cc'] ?? null) || filled($data['bcc'] ?? null)) {
                throw ValidationException::withMessages(['to' => 'The private form link can only be sent to the linked client.']);
            }
            app(StudyFormEmail::class)->validateLink($studyForm, $body);
        }
        $to = $this->addresses($test ? $request->user()->email : ($data['to'] ?? ''), 'to');
        $cc = $test ? [] : $this->addresses($data['cc'] ?? '', 'cc');
        $bcc = $test ? [] : $this->addresses($data['bcc'] ?? '', 'bcc');
        if ($to === []) {
            throw ValidationException::withMessages(['to' => 'Enter at least one recipient.']);
        }
        if (! $context['deliveryAvailable']) {
            throw ValidationException::withMessages(['send' => 'Email delivery is unavailable until an outbound mail transport is configured.']);
        }
        if (! filter_var($context['sender']['address'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['sender' => 'Configure a valid office sender address before sending.']);
        }

        $attempt = $this->history($context)->where('submission_id', $data['submission_id']);
        if (! $test && ! DB::table('record_emails')->insertOrIgnore([
            'record_type' => $context['module'],
            'record_id' => $context['record']->getKey(),
            'submission_id' => $data['submission_id'],
            'sender_user_id' => $request->user()->id,
            'sender_address' => $context['sender']['address'],
            'recipients' => implode(', ', $to),
            'subject' => $subject,
            'attachment_count' => count($attachments),
            'status' => 'sending',
            'created_at' => now(),
        ])) {
            return redirect($context['composerUrl'])->withErrors(['send' => 'This submission was already processed or is still being sent. Check the sent history before trying again.']);
        }

        try {
            $sent = Mail::mailer($context['mailer'])->raw($body, function (Message $message) use ($context, $subject, $to, $cc, $bcc, $attachments, $test): void {
                $message->from($context['sender']['address'], $context['sender']['name'])
                    ->to($to)->subject($test ? '[TEST] '.$subject : $subject);
                if ($cc !== []) {
                    $message->cc($cc);
                }
                if ($bcc !== []) {
                    $message->bcc($bcc);
                }
                foreach ($attachments as $file) {
                    $message->attach($file->getPathname(), [
                        'as' => $file->getClientOriginalName(), 'mime' => $file->getMimeType(),
                    ]);
                }
            });
        } catch (Throwable $error) {
            report($error);

            if ($test) {
                throw ValidationException::withMessages(['send' => 'Test email delivery could not be confirmed.']);
            }

            return redirect($context['composerUrl'])->withErrors(['send' => 'Mail delivery could not be confirmed. Check with your mail administrator before sending again.']);
        }

        if ($sent === null) {
            if ($test) {
                throw ValidationException::withMessages(['send' => 'The mailer cancelled the test message.']);
            }
            $attempt->update(['status' => 'cancelled']);

            return redirect($context['composerUrl'])->withErrors(['send' => 'The mailer cancelled this message.']);
        }

        if ($test && $request->expectsJson()) {
            return response()->json(['message' => 'Test email sent to your account address.']);
        }

        if (! $test) {
            $attempt->update(['status' => 'sent', 'sent_at' => now()]);
            if ($studyForm) {
                app(StudyFormEmail::class)->recordDelivery($studyForm);

                return redirect($context['recordUrl'])->with('success', 'Study form email sent.');
            }
        }
        return redirect($context['composerUrl'])->with('success', $test ? 'Test email sent to your account address.' : 'Email sent and added to the record history.');
    }

    private function context(Request $request, string $recordId): array
    {
        $user = $request->user();
        $module = explode('.', $request->route()->getName(), 2)[0];
        $record = match ($module) {
            'clients' => app(ClientsController::class)->emailRecord($recordId, $user),
            'organisations' => Organisation::query()->visibleTo($user)->findOrFail($recordId),
            'applications' => Application::query()->assignedTo($user)->findOrFail($recordId),
        };
        $organisation = $record instanceof Organisation ? $record : ($record instanceof Application ? $record->organisation : null);
        $contact = $organisation?->contacts()->whereNotNull('email')->where('email', '<>', '')->oldest('id')->first();
        $client = $record instanceof Client ? $record : ($record instanceof Application ? ($record->client ?? $record->nomineeClient) : null);
        $lead = $record instanceof Application ? $record->sourceLead : null;
        $name = $organisation?->name ?? trim(implode(' ', array_filter([
            $client?->first_name ?? $lead?->first_name, $client?->surname ?? $lead?->surname,
        ])));
        $reference = match ($module) {
            'clients' => (string) $record->client_id,
            'organisations' => $record->reference,
            'applications' => $record->record_reference,
        };
        $recipient = $organisation ? $contact?->email : ($client?->email ?: $lead?->email);
        $sender = $user->officeSenderIdentity();
        $mailer = config('record-email.mailer') ?: config('mail.default');
        $studyForm = $record instanceof Application ? app(StudyFormEmail::class)->context($request, $record) : null;

        return [
            'module' => $module, 'record' => $record, 'name' => $name, 'reference' => $reference,
            'recordUrl' => $studyForm ? route('applications.show', ['application' => $record, 'tab' => 'forms']) : route($module.'.show', [$recordId]),
            'composerUrl' => $studyForm['url'] ?? route($module.'.email', [$recordId]),
            'studyForm' => $studyForm,
            'sender' => $sender, 'recipient' => $recipient,
            'mailer' => $mailer,
            'deliveryAvailable' => is_string($mailer) && $this->supportsDelivery($mailer),
            'canSend' => app(\App\Support\PSC\CrmAccess::class)->allows($user, $module, 'edit'),
            'fields' => [
                '{record_name}' => $name,
                '{record_reference}' => $reference,
                '{recipient_name}' => $organisation ? ($contact?->name ?: $name) : $name,
                '{sender_name}' => $sender['name'],
            ],
        ];
    }

    private function supportsDelivery(string $mailer, array $visited = []): bool
    {
        if (in_array($mailer, $visited, true)) {
            return false;
        }
        $configuration = config('mail.mailers.'.$mailer);
        $transport = $configuration['transport'] ?? null;

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $children = $configuration['mailers'] ?? [];
            return $children !== [] && collect($children)->every(
                fn ($child) => is_string($child) && $this->supportsDelivery($child, [...$visited, $mailer])
            );
        }

        return filled($transport) && $transport !== 'log' && ($transport !== 'array' || app()->environment('testing'));
    }

    private function history(array $context): \Illuminate\Database\Query\Builder
    {
        return DB::table('record_emails')->where('record_type', $context['module'])
            ->where('record_id', $context['record']->getKey());
    }

    private function addresses(string $value, string $field): array
    {
        $addresses = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)))));
        if (count($addresses) > 20 || array_filter($addresses, fn ($address) => ! filter_var($address, FILTER_VALIDATE_EMAIL))) {
            throw ValidationException::withMessages([$field => 'Enter up to 20 valid email addresses separated by commas.']);
        }

        return $addresses;
    }
}
