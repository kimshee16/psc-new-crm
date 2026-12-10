<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class ServiceAgreement extends Model
{
    public const STAGES = [1 => 'Parties', 'Scope of services', 'Fees', 'Payment schedule', 'Review', 'Send for signature'];

    protected $fillable = [
        'application_id', 'client_id', 'service_agreement_template_version_id', 'version', 'revision', 'stage', 'status', 'draft', 'envelope_id', 'delivery',
    ];

    protected function casts(): array
    {
        return ['draft' => 'encrypted:array', 'delivery' => 'encrypted:array', 'stage' => 'integer', 'revision' => 'integer', 'version' => 'integer'];
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(ServiceAgreementTemplateVersion::class, 'service_agreement_template_version_id');
    }

    public function log(string $event, ?User $user, ?string $detail = null): void
    {
        DB::table('service_agreement_events')->insert([
            'service_agreement_id' => $this->id, 'user_id' => $user?->id, 'event' => $event,
            'detail' => $detail, 'created_at' => now(),
        ]);
    }
}
