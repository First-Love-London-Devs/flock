<?php

namespace App\Support\Safeguarding;

use Illuminate\Validation\Rule;

/**
 * The safeguarding concern report: its choices, its validation and the shape
 * the PDF prints. The same fields as Poimen's report (First Love's DSL's own
 * form), kept in one place so the rules and the printed report cannot drift
 * apart. Emergency numbers are not written into the choices: Flock churches
 * are in different countries.
 */
class ConcernReportForm
{
    public const SHORT = 255;

    public const LONG = 5000;

    public const MAX_PEOPLE = 20;

    public const PERSON_ROLES = [
        'Person the concern is about (at risk)',
        'Person alleged to have caused harm',
        'Person who raised the concern',
        'Witness',
        'Parent or carer',
        'Other',
    ];

    public const CHILD_OR_ADULT = ['Child (under 18)', 'Adult', 'Adult at risk', 'Not known'];

    public const CONNECTIONS = ['Member', 'Visitor', 'Volunteer', 'Staff or leader', 'Not connected to the church', 'Other'];

    public const AT_RISK = ['A child (under 18)', 'An adult at risk', 'Both', 'Not sure'];

    public const CONCERN_TYPES = [
        'Physical abuse',
        'Emotional or psychological abuse',
        'Sexual abuse or exploitation',
        'Neglect',
        'Domestic abuse',
        'Financial abuse',
        'Online abuse',
        'Bullying or harassment',
        'Spiritual abuse',
        'Self-harm or suicidal thoughts',
        'Exploitation or modern slavery',
        'Radicalisation',
        'Discriminatory abuse',
        'Concern about the conduct of a leader, staff member or volunteer',
        'Other',
    ];

    public const CAME_TO_ATTENTION = [
        'The person told me directly (disclosure)',
        'Someone else told me (third party)',
        'I saw or heard it myself',
        'Parent or carer raised it',
        'Other',
    ];

    public const SHARED_HOW = ['In person', 'Phone call', 'Text or message', 'Email', 'Social media', 'Other'];

    public const YES_NO_NOT_SURE = ['Yes', 'No', 'Not sure'];

    public const SUPPORT_NEEDED = ['Medical attention', 'Emotional or pastoral support', 'A safe place to stay', 'None identified'];

    public const CONTACTED = [
        'Emergency services',
        'Police',
        "Children's social services",
        'Adult social services',
        'Designated Safeguarding Lead',
        'Branch Pastor or leader',
        'Parent or carer (only where safe to do so)',
        'Medical help',
        'No action taken yet',
    ];

    public const TOLD_NEXT_STEPS = ['Yes', 'No', 'Not applicable'];

    public static function rules(): array
    {
        $short = ['nullable', 'string', 'max:'.self::SHORT];
        $long = ['nullable', 'string', 'max:'.self::LONG];

        return [
            'church_branch' => ['required', 'string', 'max:'.self::SHORT],
            'branch_leader' => $short,
            'reported_at' => ['required', 'string', 'max:'.self::SHORT],
            'incident_date' => $short,
            'incident_date_unknown' => ['nullable', 'boolean'],
            'incident_timing' => $short,

            'people' => ['nullable', 'array', 'max:'.self::MAX_PEOPLE],
            'people.*' => ['array'],
            'people.*.full_name' => $short,
            'people.*.role' => ['nullable', Rule::in(self::PERSON_ROLES)],
            'people.*.age_or_dob' => $short,
            'people.*.child_or_adult' => ['nullable', Rule::in(self::CHILD_OR_ADULT)],
            'people.*.connection' => ['nullable', Rule::in(self::CONNECTIONS)],
            'people.*.contact' => ['nullable', 'string', 'max:1000'],
            'people.*.parent_carer' => $short,

            'at_risk' => ['nullable', Rule::in(self::AT_RISK)],
            'concern_types' => ['required', 'array', 'min:1', 'max:'.count(self::CONCERN_TYPES)],
            'concern_types.*' => [Rule::in(self::CONCERN_TYPES)],
            'concern_other' => $long,

            'came_to_attention' => ['nullable', Rule::in(self::CAME_TO_ATTENTION)],
            'shared_by' => $short,
            'shared_how' => ['nullable', Rule::in(self::SHARED_HOW)],
            'received_at' => $short,

            'what_happened' => ['required', 'string', 'max:'.self::LONG],
            'own_words' => $long,
            'where_happened' => $long,
            'others_present' => $long,
            'injuries_signs' => $long,

            'immediate_danger' => ['required', Rule::in(self::YES_NO_NOT_SURE)],
            'current_location_safe' => $long,
            'support_needed' => ['nullable', 'array', 'max:'.count(self::SUPPORT_NEEDED)],
            'support_needed.*' => [Rule::in(self::SUPPORT_NEEDED)],
            'support_details' => $long,

            'contacted' => ['nullable', 'array', 'max:'.count(self::CONTACTED)],
            'contacted.*' => [Rule::in(self::CONTACTED)],
            'action_details' => $long,
            'told_next_steps' => ['nullable', Rule::in(self::TOLD_NEXT_STEPS)],

            'evidence' => ['nullable', Rule::in(self::YES_NO_NOT_SURE)],
            'evidence_description' => $long,
            'evidence_location' => $long,

            'unanswered' => $long,
            'others_at_risk' => ['nullable', Rule::in(self::YES_NO_NOT_SURE)],
            'others_at_risk_details' => $long,

            'next_steps' => $long,
            'review_date' => $short,

            'submitter_name' => ['required', 'string', 'max:'.self::SHORT],
            'submitter_position' => $short,
            'submitter_contact' => $short,
            'submitted_to' => $short,
            'additional_info' => $long,
            'confirmed' => ['accepted'],
        ];
    }

    public static function messages(): array
    {
        return [
            'church_branch.required' => 'Enter the church branch.',
            'reported_at.required' => 'Enter when the concern was reported to you.',
            'concern_types.required' => 'Tick at least one type of concern.',
            'concern_types.min' => 'Tick at least one type of concern.',
            'what_happened.required' => 'Describe what happened.',
            'immediate_danger.required' => 'Say whether anyone is in immediate danger.',
            'submitter_name.required' => 'Enter your name.',
            'confirmed.accepted' => 'Tick to confirm the report is accurate and complete.',
            'people.max' => 'A report can list up to '.self::MAX_PEOPLE.' people.',
        ];
    }

    /**
     * The report as the PDF prints it: numbered sections of label/answer rows.
     * Blank answers become null and print as "Not provided".
     *
     * @return list<array{title: string, intro: ?string, rows: list<array{0: string, 1: ?string}>, people?: list<list<array{0: string, 1: ?string}>>}>
     */
    public static function sections(array $d, string $submittedAt, ?string $via = null): array
    {
        $v = fn (string $key) => self::text($d[$key] ?? null);
        $list = fn (string $key) => self::text(implode("\n", array_map('strval', (array) ($d[$key] ?? []))));

        $people = [];
        foreach ((array) ($d['people'] ?? []) as $p) {
            $p = (array) $p;
            $row = [
                ['Full name', self::text($p['full_name'] ?? null)],
                ['Role in this concern', self::text($p['role'] ?? null)],
                ['Age or date of birth', self::text($p['age_or_dob'] ?? null)],
                ['Child or adult', self::text($p['child_or_adult'] ?? null)],
                ['Connection to the church', self::text($p['connection'] ?? null)],
                ['Contact details or address', self::text($p['contact'] ?? null)],
                ['Parent or carer name (if a child)', self::text($p['parent_carer'] ?? null)],
            ];
            // An untouched "Add another person" block is not a person.
            if (array_filter(array_column($row, 1), fn ($x) => $x !== null) !== []) {
                $people[] = $row;
            }
        }

        return [
            ['title' => 'Report details', 'intro' => null, 'rows' => [
                ['Church branch', $v('church_branch')],
                ['Branch leader', $v('branch_leader')],
                ['Date and time the concern was reported to you', $v('reported_at')],
                ['Date of incident', ! empty($d['incident_date_unknown']) ? 'Exact date not known' : $v('incident_date')],
                ['Approximate timing (if the exact date is not known)', $v('incident_timing')],
            ]],
            ['title' => '1. Individuals involved', 'intro' => null, 'rows' => [], 'people' => $people],
            ['title' => '2. Nature of safeguarding concern', 'intro' => null, 'rows' => [
                ['Who is at risk?', $v('at_risk')],
                ['Type of concern', $list('concern_types')],
                ['If other, please describe', $v('concern_other')],
            ]],
            ['title' => '3. Source of information', 'intro' => null, 'rows' => [
                ['How did this concern come to your attention?', $v('came_to_attention')],
                ['Who shared the information?', $v('shared_by')],
                ['How was it shared?', $v('shared_how')],
                ['Date and time you received the information', $v('received_at')],
            ]],
            ['title' => '4. Details of safeguarding concern', 'intro' => null, 'rows' => [
                ['What happened?', $v('what_happened')],
                ["The person's own words", $v('own_words')],
                ['Where did it happen?', $v('where_happened')],
                ['Was anyone else present?', $v('others_present')],
                ['Any injuries, signs or changes in behaviour noticed', $v('injuries_signs')],
            ]],
            ['title' => '5. Immediate safety and welfare', 'intro' => null, 'rows' => [
                ['Is anyone in immediate danger?', $v('immediate_danger')],
                ['Where is the person now, and are they safe?', $v('current_location_safe')],
                ['Immediate support needed', $list('support_needed')],
                ['Details of support needed or given', $v('support_details')],
            ]],
            ['title' => '6. Actions taken so far', 'intro' => null, 'rows' => [
                ['Who has been contacted?', $list('contacted')],
                ['Details of actions taken', $v('action_details')],
                ['Was the person told what will happen next?', $v('told_next_steps')],
            ]],
            ['title' => '7. Supporting evidence', 'intro' => null, 'rows' => [
                ['Is there any supporting evidence?', $v('evidence')],
                ['Describe the evidence', $v('evidence_description')],
                ['Where is it kept, and who holds it?', $v('evidence_location')],
            ]],
            ['title' => '8. Outstanding concerns', 'intro' => null, 'rows' => [
                ['Unanswered questions or ongoing risks', $v('unanswered')],
                ['Could anyone else be at risk?', $v('others_at_risk')],
                ['If yes, who and why?', $v('others_at_risk_details')],
            ]],
            ['title' => '9. Safeguarding action plan', 'intro' => null, 'rows' => [
                ['Next steps (what, who, by when)', $v('next_steps')],
                ['Review date', $v('review_date')],
            ]],
            ['title' => '10. Submission details', 'intro' => null, 'rows' => [
                ['Name', $v('submitter_name')],
                ['Position', $v('submitter_position')],
                ['Phone number or email', $v('submitter_contact')],
                ['Date and time submitted', $submittedAt],
                ...($via !== null ? [['Sent through', $via]] : []),
                ['Submitted to', $v('submitted_to') ?? 'Designated Safeguarding Lead'],
                ['Additional information received', $v('additional_info')],
                ['Confirmation', ! empty($d['confirmed']) ? 'The person submitting confirmed this report is accurate and complete to the best of their knowledge.' : null],
            ]],
        ];
    }

    /** Trimmed text with every kind of line break made "\n", or null when blank. */
    public static function text(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }
        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", (string) $value);
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
