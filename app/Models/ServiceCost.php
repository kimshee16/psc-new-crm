<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceCost extends Model
{
    public const GROUPS = ['psc' => 'Professional fees', 'third-party' => 'Third-party costs'];

    protected $fillable = ['name', 'group', 'amount_cents', 'description_required', 'gst_enabled'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'description_required' => 'boolean', 'gst_enabled' => 'boolean'];
    }
}
