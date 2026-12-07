<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceAgreementTemplate extends Model
{
    public const TYPES = [
        'Visa' => 'Visa Application', 'Assessment' => 'Assessment', 'Nomination' => 'Nomination',
        'SBS' => 'SBS', 'Citizenship' => 'Citizenship Application',
    ];

    public const DEFAULT_SCOPE = [
        'Visa eligibility and strategy advice.',
        'Advice on visa requirements and supporting documents.',
        'Preparation and/or review of the application and supporting material.',
        'Lodgment of the visa application and supporting material.',
        'Liaison with the Department of Home Affairs until a decision is made.',
    ];

    protected $fillable = ['name', 'category', 'application_workflow_id', 'is_default', 'version'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'version' => 'integer'];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApplicationWorkflow::class, 'application_workflow_id');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(ServiceAgreementTemplateVersion::class)->ofMany('version', 'max');
    }

    public static function defaultFor(string $category, ?int $workflowId): ?self
    {
        return self::query()->where('category', $category)->where('is_default', true)
            ->where(fn ($query) => $query->whereNull('application_workflow_id')
                ->when($workflowId !== null, fn ($query) => $query->orWhere('application_workflow_id', $workflowId)))
            ->orderByRaw('CASE WHEN application_workflow_id IS NULL THEN 1 ELSE 0 END')
            ->with('currentVersion')->first();
    }
}
