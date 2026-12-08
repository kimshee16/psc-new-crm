<?php

namespace App\Support\PSC;

use App\Models\Client;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudyIntakeForm
{
    public function sections(string $template = 'legacy'): array
    {
        if ($template !== 'legacy') {
            return StudyApplicationTemplates::sections($template);
        }
        $education = [
            'institution' => ['Institution name'], 'length' => ['Course length'],
            'year' => ['Year completed', 'year'], 'country' => ['Country'],
        ];
        $employment = [
            'employer' => ['Employer (full name)'], 'country' => ['Country'], 'role' => ['Role'],
            'from' => ['Date from', 'date'], 'current' => ['Current role', 'checkbox'],
            'to' => ['Date to', 'date', 'current', false],
        ];

        return [
            ['Personal details', [
                'first_name' => ['First name'], 'middle_name' => ['Middle name'], 'surname' => ['Family name'],
                'dob' => ['Date of birth', 'date'], 'email' => ['Email', 'email'],
                'marital' => ['Marital status', ['Never married', 'Married', 'De facto relationship', 'Separated', 'Divorced', 'Widowed']],
                'mobile' => ['Mobile number', 'tel'], 'same_mobile' => ['Same as mobile number', 'checkbox'],
                'au_mobile' => ['Australian mobile number (+61)', 'tel', 'same_mobile', false],
                'home_address' => ['Full current address in home country (including postcode)', 'textarea'],
                'au_address' => ['Full current address in Australia (including postcode)', 'textarea'],
            ]],
            ['Emergency contact', [
                'emergency_name' => ['Full name'], 'emergency_relationship' => ['Relationship to you'],
                'emergency_address' => ['Full address (including postcode)', 'textarea'], 'emergency_mobile' => ['Mobile number', 'tel'],
            ]],
            ['Education history', ['au_study' => ['Have you studied in Australia before?', 'yesno']]],
            ['Highest education in Australia', $this->prefix('au_education_', $education), 'au_study'],
            ['Highest education outside Australia', $this->prefix('other_education_', $education)],
            ['Most current employment', $this->prefix('recent_job_', $employment)],
            ['Previous employment', $this->prefix('previous_job_', $employment)],
            ['Visa history', [
                'visa_refused' => ['Have you ever been refused a visa, or had a visa cancelled, in or outside Australia?', 'yesno'],
                'visa_details' => ['Details', 'textarea', 'visa_refused', true],
            ]],
            ['Financial capacity', ['funds' => ['Source of funds', 'funds']]],
            ['Dependants', ['spouse' => ['Bringing a spouse?', 'yesno'], 'children' => ['Bringing child(ren)?', 'yesno']]],
            ['Student visa', ['student_visa' => ['Are you currently on a student visa in Australia?', 'yesno']]],
            ['Current student visa holders', [
                'oshc_provider' => ['OSHC provider name'], 'oshc_expiry' => ['OSHC expiry date', 'date'],
                'usi' => ['USI (Unique Student Identifier)', 'usi'],
            ], 'student_visa'],
            ['Study goals', ['goals' => ['What are your study goals in Australia?', 'textarea']]],
        ];
    }

    private function prefix(string $prefix, array $fields): array
    {
        $result = [];
        foreach ($fields as $key => $field) {
            if (isset($field[2])) {
                $field[2] = $prefix.$field[2];
            }
            $result[$prefix.$key] = $field;
        }

        return $result;
    }

    public function prefill(Client $client, ?Lead $lead = null): array
    {
        $firstName = $client->first_name ?: $lead?->first_name;
        $middleName = $client->middle_name ?: $lead?->middle_name;
        $surname = $client->surname ?: $lead?->surname;
        $mobile = $client->mobile ?: (trim($client->phone_country_code.' '.$client->phone_number) ?: $lead?->mobile);
        return [
            'first_name' => $firstName, 'middle_name' => $middleName, 'surname' => $surname,
            'full_name' => implode(' ', array_filter([$firstName, $middleName, $surname])),
            'dob' => ($client->dob ?? $lead?->dob)?->format('Y-m-d'), 'email' => $client->email,
            'mobile' => $mobile,
            'home_address' => $client->overseas_address,
            'au_address' => implode(', ', array_filter([$client->street, $client->suburb, $client->state, $client->postcode])),
            'au_mobile' => preg_match('/^(?:\+61|04)/', $mobile ?? '') ? $mobile : null,
        ];
    }

    public function validated(Request $request, string $template = 'legacy'): array
    {
        $rules = [];
        foreach ($this->sections($template) as $section) {
            foreach ($section[1] as $key => $field) {
                $type = $field[1] ?? 'text';
                $visible = $this->matches($request, $section[2] ?? null, $section[3] ?? true)
                    && $this->matches($request, $field[2] ?? null, $field[3] ?? true);
                if (! $visible) {
                    continue;
                }
                $rules[$key] = ['sometimes', 'nullable', ...match ($type) {
                    'checkbox', 'yesno' => ['boolean'],
                    'date' => ['date_format:Y-m-d'],
                    'year' => ['integer', 'digits:4'],
                    'email' => ['email', 'max:254'],
                    'usi' => ['regex:/\A[a-zA-Z0-9]{10}\z/'],
                    'textarea' => ['string', 'max:5000'],
                    'funds' => ['array', 'max:2'],
                    'multi' => ['array', 'max:'.count($field[4])],
                    'month' => ['date_format:Y-m'],
                    'count' => ['integer', 'between:0,20'],
                    'signature' => ['string', 'max:240000', function ($attribute, $value, $fail): void {
                        $prefix = 'data:image/png;base64,';
                        $bytes = str_starts_with($value, $prefix) ? base64_decode(substr($value, strlen($prefix)), true) : false;
                        $image = $bytes === false ? false : @getimagesizefromstring($bytes);
                        if (! $image || $image[2] !== IMAGETYPE_PNG || $image[0] > 800 || $image[1] > 300) {
                            $fail('Draw a signature or choose a valid signature image.');
                        }
                    }],
                    default => is_array($type) ? [Rule::in($type)] : ['string', 'max:255'],
                }];
                if ($type === 'multi') {
                    $rules[$key.'.*'] = ['distinct', Rule::in($field[4])];
                }
            }
        }
        $rules['funds.*'] = ['distinct', Rule::in(['Self-funded', 'Family funded'])];
        $answers = $request->validate($rules);
        if ($template === 'legacy' && $request->boolean('same_mobile')) {
            $answers['au_mobile'] = $answers['mobile'] ?? null;
        }

        return $answers;
    }

    private function matches(Request $request, ?string $key, bool|int|string $expected): bool
    {
        return match (true) {
            $key === null => true,
            $expected === 'blank' => blank($request->input($key)),
            is_int($expected) => $request->integer($key) >= $expected
                && ($key !== 'child_count' || $request->boolean('children')),
            is_bool($expected) => $request->boolean($key) === $expected,
            default => $request->input($key) === $expected,
        };
    }
}
