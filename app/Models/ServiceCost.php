<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceCost extends Model
{
    public const GROUPS = ['psc' => 'PSC costs', 'third-party' => 'Third-party costs'];

    protected $fillable = ['name', 'group', 'amount_cents', 'description_required'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'description_required' => 'boolean'];
    }
}
