<?php

namespace App\Support\PSC;

class StudyApplicationTemplates
{
    public static function sections(string $template): array
    {
        $contact = [
            'emergency_first' => ['Given name'], 'emergency_last' => ['Family name'],
            'emergency_relationship' => ['Relationship'], 'emergency_mobile' => ['Mobile number', 'tel'],
        ];
        if ($template === 'college') {
            return [
                ['Personal details', [
                    'full_name' => ['Full name'], 'dob' => ['Date of birth', 'date'], 'email' => ['Email address', 'email'],
                    'mobile' => ['Mobile number (overseas)', 'tel'], 'home_address' => ['Full current address overseas (including postcode)', 'textarea'],
                    'au_mobile' => ['Australian mobile number (+61)', 'tel'], 'au_address' => ['Full current address in Australia (including postcode)', 'textarea'],
                ]],
                ['Emergency contact', [
                    'emergency_name' => ['Full name'], 'emergency_relationship' => $contact['emergency_relationship'],
                    'emergency_address' => ['Full address (including postcode)', 'textarea'], 'emergency_mobile' => $contact['emergency_mobile'],
                ]],
                ['Selected course', [
                    'visa_refused' => ['Has your visa ever been cancelled or refused in any country?', 'yesno'],
                    'visa_details' => ['Details', 'textarea', 'visa_refused', true],
                    'college' => ['Preferred college'], 'course' => ['Preferred course'],
                    'timetable' => ['Timetable preference', 'multi', null, null, ['AM', 'PM']],
                ]],
            ];
        }

        $sections = [
            ['Course preferences', [
                'provider' => ['Course provider'], 'intake' => ['Intake (month/year)', 'month'],
                'campus' => ['Campus, city'], 'course' => ['Course name (as listed on the university website)'],
            ]],
            ['Personal details', [
                'first_name' => ['Given name (as per passport)'], 'surname' => ['Family name (as per passport)'],
                'dob' => ['Date of birth', 'date'], 'marital' => ['Marital status', ['Married', 'Never married', 'De facto relationship', 'Separated', 'Divorced', 'Widowed']],
                'dual_citizen' => ['Dual citizen?', 'yesno'], 'email' => ['Email address', 'email'],
                'au_mobile' => ['Australian mobile number (+61)', 'tel'], 'mobile' => ['Overseas mobile number', 'tel'],
                'au_address' => ['Australian address (suburb, state and postcode)', 'textarea'],
                'home_address' => ['Overseas home address (town, region and postcode)', 'textarea'],
            ]],
            ['Passport and visa', [
                'passport' => ['Passport number'], 'passport_expiry' => ['Passport expiry date', 'date'],
                'passport_country' => ['Country of passport'], 'current_visa' => ['Current visa subclass'],
                'visa_expiry' => ['Visa expiry date', 'date'], 'arrival' => ['Date of arrival in Australia', 'date'],
                'visa_country' => ['Which country are you applying for a visa from?', 'text', 'current_visa', 'blank'],
                'spouse' => ['Do you intend to bring your spouse to Australia?', 'yesno'],
                'children' => ['Do you intend to bring your children to Australia?', 'yesno'],
                'child_count' => ['How many children?', 'count', 'children', true],
                'relatives' => ['Do you have relatives in Australia?', 'yesno'],
                'relatives_details' => ['City, state and relationship to you', 'textarea', 'relatives', true],
                'father_education' => ["Father's highest education"], 'mother_education' => ["Mother's highest education"],
            ]],
            ['Emergency contact', ['emergency_title' => ['Title']] + $contact + ['emergency_email' => ['Email address', 'email']]],
            ['Spouse', [
                'spouse_first' => ['Given name (as per passport)'], 'spouse_last' => ['Family name (as per passport)'],
                'spouse_dob' => ['Date of birth', 'date'], 'spouse_email' => ['Email address', 'email'],
                'spouse_mobile' => ['Mobile number', 'tel'], 'spouse_country' => ['Country of residence'],
                'spouse_applications' => ['Any other visa application to any country, including Australia?', 'yesno'],
                'spouse_refusals' => ['Visa refusal from any country, including Australia?', 'yesno'],
            ], 'spouse'],
        ];

        for ($i = 1; $i <= 20; $i++) {
            $key = 'child_'.$i.'_';
            $sections[] = ['Child '.$i, [
                $key.'name' => ['Name'], $key.'dob' => ['Date of birth', 'date'], $key.'country' => ['Country of residence'],
                $key.'applications' => ['Any other visa application to any country, including Australia?', 'yesno'],
                $key.'refusals' => ['Visa refusal from any country, including Australia?', 'yesno'],
            ], 'child_count', $i];
        }

        foreach (['school' => 'High school / Year 12 / equivalent', 'diploma' => 'Diploma', 'bachelor' => 'Bachelor', 'masters' => 'Masters'] as $key => $name) {
            $optional = $key !== 'school';
            if ($optional) {
                $sections[] = [$name.' applicability', [$key.'_applies' => ['Include '.$name.' studies?', 'yesno']]];
            }
            $fields = [
                $key.'_institution' => [$optional ? 'University name' : 'School name'], $key.'_program' => ['Program name'],
                $key.'_country' => ['Country'], $key.'_length' => ['Course length and language of instruction'],
                $key.'_start' => ['Month/year started', 'month'], $key.'_finish' => ['Month/year finished', 'month'],
                $key.'_status' => ['Study status', ['Complete', 'Incomplete', 'Withdrawn']],
                $key.'_expected' => ['Expected completion date', 'month', $key.'_status', 'Incomplete'],
                $key.'_results' => ['Expected results available', 'month', $key.'_status', 'Incomplete'],
            ];
            if ($optional) {
                $fields[$key.'_credit'] = ['Applying for credit transfer?', 'yesno'];
            }
            $sections[] = [$name, $fields, $optional ? $key.'_applies' : null];
        }

        $sections[] = ['Employment history', ['employment_count' => ['Number of relevant jobs', 'count']]];
        for ($i = 1; $i <= 20; $i++) {
            $key = 'job_'.$i.'_';
            $sections[] = ['Relevant job '.$i, [
                $key.'employer' => ['Full name of employer'], $key.'country' => ['Country'], $key.'position' => ['Position'],
                $key.'current' => ['Still employed here?', 'checkbox'], $key.'from' => ['Date from', 'date'],
                $key.'to' => ['Date to', 'date', $key.'current', false],
            ], 'employment_count', $i];
        }

        return [...$sections,
            ['Financial capacity', [
                'funding' => ['Sources of funding for tuition fees and living costs', 'multi', null, null, ['Self-funded', 'Family-funded', 'Loan']],
                'funding_country' => ['Country where the funds are held'],
            ]],
            ['Scholarships', self::details('scholarship', 'Have you been granted or do you hold a scholarship?')
                + self::details('scholarship_pending', 'Are you applying for a scholarship?')],
            ['Medical history', self::details('health', 'Do you have a health issue that may prevent you from getting your visa?')
                + self::details('disability', 'Do you have a disability, impairment or long-term medical condition?')],
            ['Immigration history', self::details('visited', 'Have you previously visited or studied in Australia?', 'Travel dates and type of visa held') + [
                'rejected_au' => ['Have you ever had an Australian visa application rejected?', 'yesno'],
                'rejected_other' => ['Have you ever had a visa rejected for any other country?', 'yesno'],
                'other_application' => ['Any other visa application to any country?', 'yesno'],
                'refused_entry' => ['Have you been refused entry to any country?', 'yesno'],
                'visa_breach' => ['Have you breached the conditions of a visa for any country?', 'yesno'],
                'protection_visa' => ['Have you been issued a Protection visa?', 'yesno'],
            ] + self::details('excluded', 'Have you ever been excluded from an Australian education provider?')],
            ['Student visa', ['student_visa' => ['Are you currently on an Australian student visa?', 'yesno']]],
            ['Current student visa holders', [
                'usi' => ['USI (Unique Student Identifier)', 'usi'], 'oshc_provider' => ['OSHC provider name'],
                'oshc_expiry' => ['OSHC expiry date', 'date'],
            ], 'student_visa'],
            ['Signature', ['signature' => ['Draw or upload your signature', 'signature']]],
        ];
    }

    private static function details(string $key, string $question, string $label = 'Details'): array
    {
        return [$key => [$question, 'yesno'], $key.'_details' => [$label, 'textarea', $key, true]];
    }
}
