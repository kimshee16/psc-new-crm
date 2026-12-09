<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyIntake extends Model
{
    public const TEMPLATES = ['college' => 'College application', 'university' => 'University/VET application'];
    public const LEGACY_TITLE = 'Study Application Intake Form';
    public const TEMPLATE_SETTING = 'study_form_templates';

    public static function templatesFor(Application $application): array
    {
        if ($application->category !== 'Study') {
            return [];
        }

        $enabled = $application->workflow?->defaults[self::TEMPLATE_SETTING]
            ?? ApplicationTypeSetting::where('category', 'Study')->first()?->defaults[self::TEMPLATE_SETTING]
            ?? array_keys(self::TEMPLATES);

        return array_intersect_key(self::TEMPLATES, array_fill_keys($enabled, true));
    }

    protected $fillable = ['application_id', 'client_id', 'link_key', 'answers', 'goals_note_id', 'submitted_at',
        'template', 'sent_at', 'sent_to', 'draft_saved_at', 'draft_answers', 'revision'];

    protected $hidden = ['link_key', 'answers', 'draft_answers'];

    protected function casts(): array
    {
        return [
            'answers' => 'encrypted:array', 'draft_answers' => 'encrypted:array',
            'submitted_at' => 'datetime', 'sent_at' => 'datetime', 'draft_saved_at' => 'datetime',
        ];
    }

    public function title(): string
    {
        return self::TEMPLATES[$this->template] ?? self::LEGACY_TITLE;
    }

    public function status(): string
    {
        return $this->submitted_at ? 'Completed' : ($this->draft_saved_at ? 'In progress' : 'Sent');
    }
}
