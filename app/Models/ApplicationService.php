<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationService extends Model
{
    public const TYPES = [
        'visa' => 'Visa Application fee - 500',
        'oshc' => 'OSHC',
        'translation' => 'Translation',
        'afp' => 'AFP clearance',
        'gsr' => 'Genuine student requirement (GSR)',
        'consultation' => 'Consultation',
        'agent' => 'Agent fee',
        'government' => 'Government charge',
        'other' => 'Other',
    ];

    public const PROVIDERS = ['ahm', 'Allianz Care', 'Bupa', 'Medibank', 'nib'];

    public const COVERS = ['Single', 'Couple', 'Single Parent', 'Family'];

    public const CONFIGURED_TYPES = ['consultation', 'gsr', 'translation'];

    public function selection(): string
    {
        return $this->type === 'cost' ? 'cost-'.$this->details['cost_id'] : $this->type;
    }

    public function serviceName(): string
    {
        return $this->type === 'visa'
            ? self::TYPES['visa'].($this->details['name'] !== '' ? ' · '.$this->details['name'] : '')
            : ($this->details['name'] ?? self::TYPES[$this->type]);
    }

    public function categoryLabel(): string
    {
        $group = $this->details['cost_group'] ?? match ($this->type) {
            'consultation', 'gsr', 'agent' => 'psc',
            'visa', 'government' => 'government',
            'oshc', 'translation', 'afp', 'other' => 'third-party',
            'cost' => ServiceCost::query()->find($this->details['cost_id'])?->group,
            default => null,
        };

        return $group === 'government' ? 'Government fees' : (ServiceCost::GROUPS[$group] ?? 'Uncategorised');
    }

    public function gstCents(): int
    {
        return ($this->details['gst_applies'] ?? false) ? intdiv($this->total_cents + 5, 11) : 0;
    }

    public const VISA_FEES = [
        'primary' => 'Base visa fee',
        'adult' => 'Additional applicant, 18 or over',
        'child' => 'Additional applicant, under 18',
        'stac' => 'Subsequent temporary application charge (STAC)',
        'instalment' => 'Second instalment',
    ];

    protected $fillable = ['type', 'details', 'total_cents', 'screenshot'];

    protected function casts(): array
    {
        return ['details' => 'array', 'total_cents' => 'integer'];
    }

    public static function visaOptions(): array
    {
        $workflow = ApplicationWorkflow::query()->where('category', 'Visa')
            ->where('name', 'like', '500 - %')->first();

        return collect($workflow?->visaChargesAsOf(today()->toDateString()) ?? [])
            ->mapWithKeys(function (array $row): array {
                $name = $row['name'] ?? '';
                $rates = [];
                foreach (self::VISA_FEES as $key => $label) {
                    $rate = (int) round((float) ($row[$key] ?? 0) * 100);
                    if ($rate > 0) {
                        $rates[$key] = $rate;
                    }
                }

                return [hash('sha256', mb_strtolower($name)) => ['name' => $name, 'rates' => $rates]];
            })->all();
    }
}
