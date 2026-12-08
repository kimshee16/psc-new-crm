<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyIntakeVersion extends Model
{
    public $timestamps = false;

    protected $fillable = ['study_intake_id', 'version', 'answers', 'source', 'created_at'];
    protected $hidden = ['answers'];

    protected function casts(): array
    {
        return ['answers' => 'encrypted:array', 'created_at' => 'datetime'];
    }
}
