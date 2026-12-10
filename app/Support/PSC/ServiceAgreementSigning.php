<?php

namespace App\Support\PSC;

use App\Models\Application;
use App\Models\ServiceAgreement;
use App\Models\ServiceAgreementSetting;
use App\Models\User;
use App\Services\DocuSignSandbox;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ServiceAgreementSigning
{
    public function __construct(private DocuSignSandbox $sandbox) {}

    public function send(Application $record, ServiceAgreement $agreement, array $draft, array $preview): string
    {
        $settings = ServiceAgreementSetting::findOrFail(1);
        $guide = $settings->guide_path
            ? Storage::disk('local')->get($settings->guide_path)
            : file_get_contents($settings->bundledGuide());
        $signer = $this->signer($record, $draft);
        $email = $draft['email'];
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('crm.applications.agreement-builder.pdf', $preview + [
            'record' => $record, 'agreement' => $agreement, 'draft' => $draft,
            'signer' => $signer, 'signingDate' => now('Australia/Sydney')->format('j F Y'),
            'money' => fn ($cents) => 'A$ '.number_format($cents / 100, 2),
        ])->render(), 'UTF-8');
        $pdf->render();

        $recipient = [
            'name' => $signer['name'], 'email' => $signer['email'], 'recipientId' => '1', 'routingOrder' => '1',
            'tabs' => [
                'signHereTabs' => [$this->anchor('Sign here')],
                'dateSignedTabs' => [$this->anchor('Date signed')],
            ],
        ];
        $copies = array_values(array_filter($email['cc'], fn ($address) => strcasecmp($address, $signer['email']) !== 0));
        $recipients = ['signers' => [$recipient], 'carbonCopies' => []];
        foreach ($copies as $index => $address) {
            $recipients['carbonCopies'][] = ['name' => $address, 'email' => $address, 'recipientId' => (string) ($index + 2), 'routingOrder' => '1'];
        }
        $transaction = 'psc-agreement-'.$agreement->id.'-'.substr(hash('sha256', config('app.url')), 0, 12);

        try {
            $result = $this->sandbox->api('POST', '/envelopes', [
                'status' => 'sent', 'transactionId' => $transaction,
                'emailSubject' => $email['subject'], 'emailBlurb' => $email['message'],
                'documents' => [
                    $this->document($pdf->output(), 'Costs and Service Agreement.pdf', '1'),
                    $this->document($guide, 'OMARA Consumer Guide.pdf', '2'),
                ],
                'recipients' => $recipients,
                'notification' => [
                    'useAccountDefaults' => 'false',
                    'reminders' => ['reminderEnabled' => 'true', 'reminderDelay' => (string) $settings->values()['reminder_days'],
                        'reminderFrequency' => (string) $settings->values()['reminder_days']],
                    'expirations' => ['expireEnabled' => 'true', 'expireAfter' => (string) $settings->values()['expiry_days'], 'expireWarn' => '0'],
                ],
            ]);
            $id = $result->json('envelopeId');
        } catch (RuntimeException $exception) {
            if (! str_contains($exception->getMessage(), 'DUPLICATE_TRANSACTION')) {
                throw $exception;
            }
            $id = $this->sandbox->api('GET', '/envelopes', ['transaction_ids' => $transaction])->json('envelopes.0.envelopeId');
        }

        if (! is_string($id) || ! preg_match('/^[a-f0-9-]{36}$/iD', $id)) {
            throw new RuntimeException('DocuSign did not return an envelope ID. Retry this draft to recover its envelope.');
        }

        return $id;
    }

    public function signer(Application $record, array $draft): array
    {
        if ($record->client?->dob && $record->client->dob->diffInYears(today('Australia/Sydney')) < 18) {
            return $draft['guardian'] ?? [];
        }

        return [
            'name' => trim($record->client->first_name.' '.$record->client->middle_name.' '.$record->client->surname),
            'email' => $record->client->email,
        ];
    }

    public function sync(ServiceAgreement $agreement, ?User $actor = null): void
    {
        $remote = $this->sandbox->api('GET', $this->path($agreement))->json();
        $status = $remote['status'] ?? null;
        if ($status === 'completed') {
            $this->fileCompleted($agreement);
            $agreement->update(['status' => 'Signed',
                'delivery' => ['signed_at' => $remote['completedDateTime'] ?? now()->toISOString()] + $agreement->delivery]);
            $agreement->log('signed', $actor);

            return;
        }

        $terminal = match ($status) {
            'declined' => 'Declined',
            'voided' => str_contains(strtolower($remote['voidedReason'] ?? ''), 'expir') ? 'Expired' : 'Voided',
            'expired' => 'Expired',
            default => null,
        };
        if ($terminal) {
            $agreement->update(['status' => $terminal]);
            $agreement->log(strtolower($terminal), $actor);
        } elseif ($status === 'delivered' && empty($agreement->delivery['viewed_at'])) {
            $agreement->update(['delivery' => ['viewed_at' => $remote['deliveredDateTime'] ?? now()->toISOString()] + $agreement->delivery]);
            $agreement->log('viewed', $actor);
        }
    }

    public function remind(ServiceAgreement $agreement): void
    {
        $this->sandbox->api('PUT', $this->path($agreement).'/recipients?resend_envelope=true', [
            'signers' => [[
                'recipientId' => '1', 'name' => $agreement->delivery['signer']['name'], 'email' => $agreement->delivery['signer']['email'],
            ]],
        ]);
    }

    public function void(ServiceAgreement $agreement, string $reason): void
    {
        $this->sandbox->api('PUT', $this->path($agreement), ['status' => 'voided', 'voidedReason' => $reason]);
    }

    private function fileCompleted(ServiceAgreement $agreement): void
    {
        $disk = Storage::disk('local');
        foreach (['1' => 'signed-agreement', 'certificate' => 'completion-certificate'] as $document => $name) {
            $pdf = $this->sandbox->api('GET', $this->path($agreement).'/documents/'.$document)->body();
            if (! str_starts_with($pdf, '%PDF-') || ! $disk->put($this->filePath($agreement, $name), $pdf)) {
                throw new RuntimeException('The signed agreement or completion certificate could not be filed.');
            }
        }
    }

    public function filePath(ServiceAgreement $agreement, string $file): string
    {
        return 'service-agreements/'.$agreement->application_id.'/'.$agreement->id.'/'.$file.'.pdf';
    }

    private function path(ServiceAgreement $agreement): string
    {
        return '/envelopes/'.rawurlencode($agreement->envelope_id);
    }

    private function document(string $bytes, string $name, string $id): array
    {
        return ['documentBase64' => base64_encode($bytes), 'name' => $name, 'fileExtension' => 'pdf', 'documentId' => $id];
    }

    private function anchor(string $label): array
    {
        return ['anchorString' => $label, 'anchorUnits' => 'pixels', 'anchorXOffset' => '5', 'anchorYOffset' => '12',
            'anchorIgnoreIfNotPresent' => 'false'];
    }
}
