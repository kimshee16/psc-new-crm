<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyIntake extends Model
{
    protected $fillable = ['application_id', 'client_id', 'link_key', 'answers', 'goals_note_id', 'submitted_at'];

    protected function casts(): array
    {
        return ['answers' => 'encrypted:array', 'submitted_at' => 'datetime'];
    }
}
