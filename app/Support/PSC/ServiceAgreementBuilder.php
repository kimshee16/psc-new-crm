<?php

namespace App\Support\PSC;

use App\Models\Application;
use App\Models\MigrationAgent;
use App\Models\ServiceAgreementSetting;
use App\Models\ServiceAgreementTemplate;
use App\Models\ServiceAgreementTemplateVersion;
use Illuminate\Support\Facades\Storage;

class ServiceAgreementBuilder
{
    public const MILESTONES = [
        'signing' => 'On signing', 'before_lodgment' => 'Before lodgment', 'lodgment' => 'On lodgment',
        'date' => 'On a set date', 'other' => 'Other milestone', 'unused' => 'Not used',
    ];

    public function subtype(Application $record): ?string
    {
        return match ($record->category) {
            'Visa' => $record->visa_subclass ?: $record->workflow?->name,
            'Nomination' => $record->nomination_pathway ?: $record->workflow?->name,
            'Assessment' => $record->assessment_body ?: $record->workflow?->name,
            'SBS' => $record->sponsor_type ?: $record->workflow?->name,
            default => $record->workflow?->name,
        };
    }

    public function address(Application $record): ?string
    {
        $client = $record->client;
        $parts = [$client?->street, $client?->suburb, $client?->state, $client?->postcode];

        return collect($parts)->every(fn ($part) => filled($part))
            ? implode(', ', $parts)
            : (filled($client?->overseas_address) ? $client->overseas_address : null);
    }

    public function agentIsReady(?MigrationAgent $agent): bool
    {
        return $agent && filled($agent->registration_number) && filled($agent->signature_path)
            && Storage::disk('local')->exists($agent->signature_path);
    }

    public function problems(Application $record, ?ServiceAgreementTemplate $template): array
    {
        $client = $record->client;
        return array_keys(array_filter([
            'Ask an admin to configure a Service Agreement template for this application type.' => ! $template?->currentVersion,
            'Select a service subtype on the application.' => blank($this->subtype($record)),
            'Client name' => blank($client?->first_name) || blank($client?->surname),
            'Client date of birth' => ! $client?->dob,
            'Client email address' => ! filter_var($client?->email, FILTER_VALIDATE_EMAIL),
            'Client residential address' => ! $this->address($record),
            'Assign a registered migration agent with a MARN and signature.' => ! $this->agentIsReady($record->migrationAgentDetails),
            'Add at least one fee in the Services tab.' => ! $record->services()->exists(),
        ]));
    }

    public function variants(Application $record)
    {
        return ServiceAgreementTemplate::where('category', $record->category)
            ->where(fn ($query) => $query->whereNull('application_workflow_id')
                ->when($record->application_workflow_id, fn ($query, $id) => $query->orWhere('application_workflow_id', $id)))
            ->with('currentVersion')->orderByDesc('is_default')->orderBy('name');
    }

    public function templateDefaults(ServiceAgreementTemplateVersion $version): array
    {
        return [
            'scope' => $version->content['scope'],
            'exclusions' => $version->content['exclusions'] ?? '',
            'costs' => ServiceAgreementSetting::findOrFail(1)->values()['costs'],
        ];
    }

    public function fees(Application $record, array $costs): array
    {
        $services = $record->services()->orderBy('id')->get();
        $groups = $services->groupBy(fn ($service) => $service->categoryLabel());
        $professional = $groups->get('Professional fees', collect())->reject(fn ($service) => $service->type === 'gsr');
        $items = [];
        foreach ($costs as $key => $cost) {
            $lines = $groups->get(($cost['service_category'] ?? '') === 'government' ? 'Government fees' : 'Third-party costs', collect());
            $items[$key] = $cost + [
                'missing' => $cost['type'] === 'linked' && $lines->isEmpty(),
                'cents' => match ($cost['type']) {
                    'linked' => $lines->isEmpty() ? null : $lines->sum('total_cents'),
                    'fixed' => $cost['amount_cents'],
                    default => null,
                },
            ];
        }
        $total = $professional->sum('total_cents');
        $gst = $professional->sum(fn ($service) => $service->gstCents());

        return [
            'lines' => $professional, 'net' => $total - $gst, 'gst' => $gst, 'total' => $total,
            'costs' => $items, 'disbursements' => collect($items)->where('included', true)->sum('cents'),
            'missing' => collect($items)->where('included', true)->where('missing', true)->pluck('name')->all(),
        ];
    }

    public function allocated(array $instalments, array $fees): bool
    {
        return $instalments !== [] && array_sum(array_column($instalments, 'professional_cents')) === $fees['total']
            && array_sum(array_column($instalments, 'disbursement_cents')) === $fees['disbursements'];
    }

    public function reviewChecks(Application $record, array $draft, array $fees, bool $hasSignature, bool $hasGuide): array
    {
        $client = $record->client;
        $agent = MigrationAgent::find($draft['agent_id'] ?? null);

        return [
            'Client name, date of birth, email and residential address' => $client
                && filled($client->first_name) && filled($client->surname) && $client->dob
                && filter_var($client->email, FILTER_VALIDATE_EMAIL) && filled($this->address($record)),
            'Registered agent, MARN and email' => $agent && filled($agent->name)
                && filled($agent->registration_number) && filter_var($agent->email, FILTER_VALIDATE_EMAIL),
            'At least one selected service' => collect($draft['scope'] ?? [])->contains(fn ($line) => !empty($line['included'])),
            'OMARA Consumer Guide available' => $hasGuide,
            'Services and selected cost lines available' => $record->services()->exists() && $fees['missing'] === [],
            'Payment schedule matches current fees' => $this->allocated($draft['instalments'] ?? [], $fees),
            'Agent signature image available' => $hasSignature,
        ];
    }
}
