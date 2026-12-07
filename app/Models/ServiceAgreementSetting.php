<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceAgreementSetting extends Model
{
    public const COST_TYPES = [
        'linked' => 'Linked to Services tab',
        'fixed' => 'Fixed estimate',
        'at_cost' => 'At cost',
        'if_required' => 'At cost, if required',
    ];

    public const DEFAULTS = [
        'subject' => 'Your Service Agreement - {subclass} - Progress Study Consultancy',
        'message' => "Hi {client_name},\n\nPlease review and sign your Service Agreement through the DocuSign link. We have attached the OMARA Consumer Guide for you to keep. Once the agreement is signed, we will send your invoice.",
        'expiry_days' => 14,
        'reminder_days' => 3,
        'costs' => [
            ['name' => 'Visa application charge', 'type' => 'linked', 'service_category' => 'government', 'included' => true],
            ['name' => 'Health examination', 'type' => 'at_cost', 'included' => true],
            ['name' => 'Overseas police certificates', 'type' => 'at_cost', 'included' => true],
            ['name' => 'Australian police certificates', 'type' => 'fixed', 'amount_cents' => 5700, 'included' => true],
            ['name' => 'Translations / other costs', 'type' => 'if_required', 'included' => true],
            ['name' => 'Skills assessment', 'type' => 'at_cost', 'included' => false],
        ],
    ];

    protected $fillable = ['preferences', 'bank_account', 'guide_path', 'guide_name'];

    protected $hidden = ['bank_account', 'guide_path'];

    protected function casts(): array
    {
        return ['preferences' => 'array', 'bank_account' => 'encrypted:array'];
    }

    public function values(): array
    {
        return ($this->preferences ?? []) + self::DEFAULTS;
    }

    public function bundledGuide(): string
    {
        return resource_path('service-agreements/OMARA-Consumer-Guide.pdf');
    }
}
