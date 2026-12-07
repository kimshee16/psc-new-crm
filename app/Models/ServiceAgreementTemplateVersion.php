<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceAgreementTemplateVersion extends Model
{
    protected $fillable = ['service_agreement_template_id', 'version', 'content', 'created_by'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
