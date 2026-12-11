<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentFeeSetting extends Model
{
    public const TYPES = [
        'Visa' => 'Visa', 'Study' => 'Study', 'Nomination' => 'Nomination',
        'SBS' => 'SBS', 'Assessment' => 'Assessment', 'Citizenship' => 'Citizenship',
    ];

    public $timestamps = false;

    protected $fillable = ['fees', 'version'];

    protected function casts(): array
    {
        return ['fees' => 'array', 'version' => 'integer'];
    }

    public static function forApplication(Application $application): array
    {
        if (! isset(self::TYPES[$application->category])) {
            return ['amount' => null, 'variations' => []];
        }

        $fees = self::findOrFail(1)->fees ?? [];
        $type = $fees['types'][$application->category] ?? null;
        $subtype = $fees['subtypes'][$application->application_workflow_id] ?? [];

        return [
            'amount' => $subtype['amount'] ?? $type,
            'variations' => array_map(fn ($row) => [
                'name' => $row['name'],
                'amount' => $row['amount'] ?? $type,
            ], $subtype['variations'] ?? []),
        ];
    }
}
