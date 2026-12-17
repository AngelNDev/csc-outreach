<?php
declare(strict_types=1);

define('SETTINGS_FILE', APP_DIR . '/data/settings.json');

function default_settings(): array {
    return [
        // Timezone that defines the "today" boundary for the daily email quota.
        // The quota day must follow the operator's local day, otherwise the
        // counter keeps using yesterday's sends after midnight.
        'timezone' => 'Asia/Karachi',
        'gmail' => [
            'email'     => '',
            'password'  => '',
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => 587,
            'from_name' => 'Noman Hafeez',
        ],
        'template' => [
            'mode'    => 'custom',
            'subject' => 'Prospective MSc Applicant {Name} - Interest in {Research} (CSC Scholarship)',
            'body'    => "Dear Professor {Professor},\n\n"
                . "My name is {Name}, and I hold a Bachelor of Science in Computer Science from "
                . "University of Arid Agriculture Rawalpindi, Pakistan. I am preparing "
                . "to apply for the Chinese Government Scholarship (CSC, Type B) for a Master's degree in "
                . "Computer Science / Artificial Intelligence at {University}, {City}, China.\n\n"
                . "I came across your work and found it very relevant to what I have been doing and what I "
                . "want to explore further. I would like to explore the possibility of pursuing my Master's "
                . "studies under your supervision.\n\n"
                . "If you think my background could be a good fit for your group, I would be grateful if you "
                . "could guide me on the admission process. I can share my CV, transcripts, and a research "
                . "proposal right away.\n\n"
                . "Thank you very much for your time and consideration. I am happy to provide any "
                . "additional information you may need.\n\n"
                . "I have attached my CV for your review. Please also find attached my academic "
                . "transcripts, English proficiency certificate, and notarized degree certificate.\n\n"
                . "Best regards,\n{Name}\n{Email}\n{Phone}\n{LinkedIn}",
        ],
        'proposal' => [
            'include_in_body' => false,
            'header'          => 'PART 2 - RESEARCH PROPOSAL (MSc)',
        ],
        'quota' => [
            'limit' => 250,
        ],
        'usa' => [
            'subject' => 'Prospective MS Applicant {Name} - {Program} at {University}',
            'body'    => "Dear Professor {Professor},\n\n"
                . "My name is {Name}, and I hold a Bachelor of Science in Computer Science from "
                . "University of Arid Agriculture Rawalpindi, Pakistan. I am preparing to apply for "
                . "the Master's program in {Program} at {University} in {City}, United States.\n\n"
                . "I am particularly interested in the graduate program at {University} and in the "
                . "opportunity to work under your supervision. Your department's focus and your "
                . "research align closely with my academic background and the areas I want to explore "
                . "further.\n\n"
                . "If you think my profile could be a good fit for your group, I would be grateful for "
                . "any guidance on the admission process and whether you are accepting new Master's "
                . "students for the upcoming intake. I can share my CV, transcripts, and a research "
                . "statement right away.\n\n"
                . "Thank you very much for your time and consideration. I am happy to provide any "
                . "additional information you may need.\n\n"
                . "Best regards,\n{Name}\n{Email}\n{Phone}\n{LinkedIn}",
        ],
        'europe' => [
            'subject' => 'Prospective MS Applicant {Name} - {Program} at {University} (Funding: {Scholarship})',
            'body'    => "Dear Professor {Professor},\n\n"
                . "My name is {Name}, and I hold a Bachelor of Science in Computer Science from "
                . "University of Arid Agriculture Rawalpindi, Pakistan. I am preparing to apply for "
                . "the Master's programme in {Program} at {University} in {City}, {Country}.\n\n"
                . "I am particularly interested in your research group and in the possibility of "
                . "working under your supervision. Your work aligns closely with my academic "
                . "background and with the areas I want to study at master's level.\n\n"
                . "I am also exploring funding options for international students. The scholarship "
                . "scheme most relevant to {University} appears to be {Scholarship}"
                . " ({ScholarshipURL}). If you think my profile could be a good fit for your group, "
                . "I would be very grateful for any guidance on the admission process and on whether "
                . "you are accepting new master's students for the next intake.\n\n"
                . "I can share my CV, transcripts, and a short research statement right away.\n\n"
                . "Thank you very much for your time and consideration. I am happy to provide any "
                . "additional information you may need.\n\n"
                . "Best regards,\n{Name}\n{Email}\n{Phone}\n{LinkedIn}",
        ],
        'germany' => [
            'subject' => 'Prospective MS Applicant {Name} - {Program} at {University} (Funding: {Scholarship})',
            'body'    => "Dear Professor {Professor},\n\n"
                . "My name is {Name}, and I hold a Bachelor of Science in Computer Science from "
                . "University of Arid Agriculture Rawalpindi, Pakistan. I am preparing to apply for "
                . "a Master's programme in {Program} at {University} in {City}, Germany.\n\n"
                . "I am particularly interested in your research group and in the possibility of "
                . "pursuing my graduate studies under your supervision. Your work aligns closely "
                . "with my academic background and with the areas I want to explore at master's "
                . "level.\n\n"
                . "I am also exploring funding options for international students in Germany. The "
                . "scholarship most relevant to my application appears to be {Scholarship} "
                . "({ScholarshipURL}). If you think my profile could be a good fit for your "
                . "group, I would be very grateful for any guidance on the admission process and "
                . "on whether you are accepting new master's students for the next intake.\n\n"
                . "I can share my CV, transcripts, and a short research statement right away.\n\n"
                . "Thank you very much for your time and consideration. I am happy to provide any "
                . "additional information you may need.\n\n"
                . "Best regards,\n{Name}\n{Email}\n{Phone}\n{LinkedIn}",
        ],
        'thailand' => [
            'subject' => 'Prospective MS Applicant {Name} - {Program} at {University} (Funding: {Scholarship})',
            'body'    => "Dear Professor {Professor},\n\n"
                . "My name is {Name}, and I hold a Bachelor of Science in Computer Science from "
                . "University of Arid Agriculture Rawalpindi, Pakistan. I am preparing to apply for "
                . "a Master's programme in {Program} at {University} in {City}, Thailand.\n\n"
                . "I am particularly interested in your research group and in the possibility of "
                . "pursuing my graduate studies under your supervision. Your work in {Research} "
                . "aligns closely with my academic background and with the areas I want to explore "
                . "at master's level.\n\n"
                . "I am also exploring funding opportunities for international students in Thailand. "
                . "The scholarship or support option most relevant to {University} appears to be "
                . "{Scholarship} ({ScholarshipURL}). If you think my profile could be a good fit "
                . "for your group, I would be very grateful for any guidance on the admission "
                . "process and on whether you are accepting new master's students for the next "
                . "intake.\n\n"
                . "I can share my CV, transcripts, and a short research statement right away.\n\n"
                . "Thank you very much for your time and consideration. I am happy to provide any "
                . "additional information you may need.\n\n"
                . "Best regards,\n{Name}\n{Email}\n{Phone}\n{LinkedIn}",
        ],
        'malaysia' => [
            'subject' => 'Prospective MS Applicant {Name} - {Program} at {University} (Funding: {Scholarship})',
            'body'    => "Dear Professor {Professor},\n\n"
                . "My name is {Name}, and I hold a Bachelor of Science in Computer Science from "
                . "University of Arid Agriculture Rawalpindi, Pakistan. I am preparing to apply for "
                . "a Master's programme in {Program} at {University} in {City}, Malaysia.\n\n"
                . "I am particularly interested in your research group and in the possibility of "
                . "pursuing my graduate studies under your supervision. Your work aligns closely "
                . "with my academic background and with the areas I want to explore at master's "
                . "level.\n\n"
                . "I am also exploring funding options for international students in Malaysia. The "
                . "scholarship or support option most relevant to my application appears to be "
                . "{Scholarship} ({ScholarshipURL}). If you think my profile could be a good fit "
                . "for your group, I would be very grateful for any guidance on the admission "
                . "process and on whether you are accepting new master's students for the next "
                . "intake.\n\n"
                . "I can share my CV, transcripts, and a short research statement right away.\n\n"
                . "Thank you very much for your time and consideration. I am happy to provide any "
                . "additional information you may need.\n\n"
                . "Best regards,\n{Name}\n{Email}\n{Phone}\n{LinkedIn}",
        ],
    ];
}

function load_settings(): array {
    global $__csc_settings_cache;
    if (is_array($__csc_settings_cache)) return $__csc_settings_cache;
    $d = default_settings();
    $saved = db_kv_load('settings');
    if (is_array($saved)) $d = array_replace_recursive($d, $saved);
    return $__csc_settings_cache = $d;
}

function reset_settings_cache(): void {
    global $__csc_settings_cache;
    $__csc_settings_cache = null;
}

function save_settings(array $s): void {
    db_kv_save('settings', array_replace_recursive(load_settings(), $s));
    reset_settings_cache();
}

function render_template(string $tpl, array $vars): string {
    return preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) {
        return isset($vars[$m[1]]) ? (string) $vars[$m[1]] : $m[0];
    }, (string) $tpl);
}

function university_info(string $uniName): array {
    static $meta = null;
    static $canonIndex = null;
    static $cache = [];
    if (isset($cache[$uniName])) return $cache[$uniName];

    if ($meta === null) {
        $meta = ['byName' => [], 'groups' => []];
        $canonIndex = [];
        $data = db_kv_load('university_coords');
        if (is_array($data)) {
            $meta['byName'] = is_array($data['byName'] ?? null) ? $data['byName'] : [];
            $meta['groups'] = is_array($data['groups'] ?? null) ? $data['groups'] : [];
            foreach ($meta['groups'] as $g) {
                if (isset($g['canonical'])) {
                    $canonIndex[$g['canonical']] = $g;
                }
            }
        }
    }
    $canon = $meta['byName'][$uniName] ?? $uniName;
    if (isset($canonIndex[$canon])) {
        return $cache[$uniName] = $canonIndex[$canon];
    }
    return $cache[$uniName] = ['canonical' => $canon, 'city' => '', 'country' => '', 'website' => '', 'admission_url' => ''];
}

function is_usa_university(string $uniName): bool {
    $info = university_info($uniName);
    return strcasecmp((string) ($info['country'] ?? ''), 'United States') === 0;
}

function is_european_university(string $uniName): bool {
    static $set = null;
    if ($set === null) {
        $set = array_flip([
            'united kingdom', 'netherlands', 'switzerland', 'germany', 'belgium', 'sweden',
            'finland', 'denmark', 'norway', 'italy', 'spain', 'portugal', 'ireland',
            'czechia', 'czech republic', 'estonia', 'greece', 'austria', 'turkey',
            'slovenia', 'croatia', 'serbia', 'france', 'poland', 'hungary', 'romania',
            'bulgaria', 'luxembourg', 'iceland', 'latvia', 'lithuania', 'slovakia',
            'australia', 'new zealand',
        ]);
    }
    $country = strtolower((string) (university_info($uniName)['country'] ?? ''));
    return isset($set[$country]);
}

function is_thailand_university(string $uniName): bool {
    $info = university_info($uniName);
    return strcasecmp((string) ($info['country'] ?? ''), 'Thailand') === 0;
}

function is_germany_university(string $uniName): bool {
    $info = university_info($uniName);
    return strcasecmp((string) ($info['country'] ?? ''), 'Germany') === 0;
}

function is_malaysia_university(string $uniName): bool {
    $info = university_info($uniName);
    return strcasecmp((string) ($info['country'] ?? ''), 'Malaysia') === 0;
}

function scholarship_region_category(string $country): string {
    // Category label is determined region-wise by the scholarship's country/region.
    // Short region names are returned so the UI can render "<Region> Scholarship".
    $c = strtolower(trim($country));
    if ($c === '') return 'Other / Global';
    if ($c === 'china') return 'China';
    if ($c === 'united states') return 'United States';
    static $regions = null;
    if ($regions === null) {
        $regions = [
            'Europe' => array_flip(['albania','andorra','austria','belarus','belgium','bosnia and herzegovina','bulgaria','croatia','cyprus','czechia','czech republic','denmark','estonia','finland','france','germany','greece','hungary','iceland','ireland','italy','kosovo','latvia','liechtenstein','lithuania','luxembourg','malta','moldova','monaco','montenegro','netherlands','north macedonia','norway','poland','portugal','romania','san marino','serbia','slovakia','slovenia','spain','sweden','switzerland','turkey','ukraine','united kingdom','vatican city']),
            'Russia & Eurasia' => array_flip(['russia','belarus','armenia','georgia','azerbaijan']),
            'Central Asia' => array_flip(['kazakhstan','kyrgyzstan','tajikistan','turkmenistan','uzbekistan']),
            'East Asia' => array_flip(['hong kong','japan','macau','mongolia','north korea','south korea','taiwan']),
            'Southeast Asia' => array_flip(['brunei','cambodia','indonesia','laos','malaysia','myanmar','philippines','singapore','thailand','timor-leste','vietnam']),
            'South Asia' => array_flip(['afghanistan','bangladesh','bhutan','india','maldives','nepal','pakistan','sri lanka']),
            'Middle East' => array_flip(['armenia','azerbaijan','bahrain','cyprus','georgia','iran','iraq','israel','jordan','kuwait','lebanon','oman','palestine','qatar','saudi arabia','syria','turkey','united arab emirates','yemen']),
            'Latin America' => array_flip(['argentina','bolivia','brazil','chile','colombia','costa rica','cuba','dominican republic','ecuador','el salvador','guatemala','guyana','honduras','mexico','nicaragua','panama','paraguay','peru','puerto rico','suriname','uruguay','venezuela']),
            'Africa' => array_flip(['algeria','angola','benin','botswana','burkina faso','burundi','cameroon','cape verde','central african republic','chad','comoros','congo','democratic republic of the congo','djibouti','egypt','equatorial guinea','eritrea','eswatini','ethiopia','gabon','gambia','ghana','guinea','guinea-bissau','ivory coast','kenya','lesotho','liberia','libya','madagascar','malawi','mali','mauritania','mauritius','morocco','mozambique','namibia','niger','nigeria','rwanda','sao tome and principe','senegal','seychelles','sierra leone','somalia','south africa','south sudan','sudan','tanzania','togo','tunisia','uganda','zambia','zimbabwe']),
        ];
    }
    foreach ($regions as $label => $list) {
        if (isset($list[$c])) return $label;
    }
    if ($c === 'canada') return 'North America';
    if (in_array($c, ['australia','fiji','new zealand','papua new guinea'], true)) return 'Oceania';
    return 'Other / Global';
}

function scholarship_country_entries($countryData): array {
    if (!is_array($countryData)) return [];
    // Standard: array of scholarship objects [ {name,..}, ... ]
    if (isset($countryData[0]) && is_array($countryData[0])) return $countryData;
    // Legacy object shape: { primary: {...}, extra: [...] }
    $out = [];
    if (!empty($countryData['primary']) && is_array($countryData['primary'])) $out[] = $countryData['primary'];
    if (!empty($countryData['extra']) && is_array($countryData['extra'])) {
        foreach ($countryData['extra'] as $e) { if (is_array($e)) $out[] = $e; }
    }
    // If it's a single scholarship object
    if (!$out && isset($countryData['name'])) $out[] = $countryData;
    return $out;
}

function scholarship_for_university(string $uniName): ?array {
    static $data = null;
    static $cache = [];
    if (array_key_exists($uniName, $cache)) return $cache[$uniName];
    if ($data === null) {
        $data = ['countries' => [], 'universities' => []];
        $json = db_kv_load('scholarships');
        if (is_array($json)) {
            $data['countries'] = is_array($json['countries'] ?? null) ? $json['countries'] : [];
            $data['universities'] = is_array($json['universities'] ?? null) ? $json['universities'] : [];
        }
    }
    $info = university_info($uniName);
    $canon = (string) ($info['canonical'] ?? $uniName);
    $country = (string) ($info['country'] ?? '');
    $all = [];
    if (!empty($data['universities'][$canon]) && is_array($data['universities'][$canon])) {
        $all = array_merge($all, scholarship_country_entries($data['universities'][$canon]));
    }
    if (!empty($data['countries'][$country])) {
        $all = array_merge($all, scholarship_country_entries($data['countries'][$country]));
    }
    if (!$all) return $cache[$uniName] = null;
    $first = $all[0];
    $first['all'] = $all;
    $first['country'] = $country;
    $first['region_category'] = scholarship_region_category($country);
    return $cache[$uniName] = $first;
}

function program_for_research(string $research): string {
    $r = trim($research);
    if ($r === '') return 'Computer Science';
    if (preg_match('/^(computer science|software engineering|information technology|data science|artificial intelligence|electrical engineering|mathematics)$/i', $r)) {
        return $r;
    }
    $lower = strtolower($r);
    $map = [
        'Artificial Intelligence' => ['artificial intelligence', 'machine learning', 'deep learning', 'computer vision', 'natural language', 'nlp', 'reinforcement', 'robot'],
        'Data Science' => ['data science', 'data mining', 'big data', 'analytics', 'database'],
        'Cybersecurity' => ['security', 'privacy', 'cryptograph', 'cyber', 'trust'],
        'Computer Networks' => ['network', 'wireless', 'communication', 'internet of things', 'iot', '5g', '6g', 'mec'],
        'Software Engineering' => ['software engineering', 'programming language', 'compiler', 'software'],
        'Computer Systems' => ['operating system', 'distributed', 'cloud', 'parallel', 'embedded', 'architecture'],
    ];
    foreach ($map as $program => $keywords) {
        foreach ($keywords as $kw) {
            if (strpos($lower, $kw) !== false) return $program;
        }
    }
    return 'Computer Science';
}

function template_vars(array $prof, string $uniName): array {
    $info = university_info($uniName);
    $research = (string) ($prof['research'] ?? '');
    $sch = scholarship_for_university($uniName);
    return [
        'Name'            => 'Noman Hafeez',
        'Email'           => 'nomanhafeez667@gmail.com',
        'Phone'           => '+92 347 5994022 (WhatsApp)',
        'LinkedIn'        => 'https://www.linkedin.com/in/neumanh667/',
        'Professor'       => $prof['professor'] ?? '',
        'University'      => $uniName,
        'City'            => (string) ($info['city'] ?? ''),
        'Country'         => (string) ($info['country'] ?? ''),
        'Program'         => program_for_research($research),
        'Research'        => $research,
        'Scholarship'     => (string) ($sch['name'] ?? ''),
        'ScholarshipURL'  => (string) ($sch['url'] ?? ''),
        'ScholarshipNote' => (string) ($sch['note'] ?? ''),
    ];
}

function attachment_list(): array {
    static $cached = null;
    static $checked = false;
    if ($checked) return $cached ?? [];
    $checked = true;
    $cached = [];
    if (is_dir(ATTACHMENTS_DIR)) {
        foreach (array_diff(scandir(ATTACHMENTS_DIR), ['.', '..']) as $f) {
            if (is_file(ATTACHMENTS_DIR . DIRECTORY_SEPARATOR . $f)) $cached[] = $f;
        }
    }
    $out = $cached;
    sort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $cached = $out;
}

function attachment_label(string $file): string {
    $label = pathinfo($file, PATHINFO_FILENAME);
    return strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'pdf' ? $label . ' (PDF)' : $label;
}

function attachment_note(string $intro, string $closing = ''): string {
    $files = attachment_list();
    if (!$files) return '';
    $body = "\n\n" . str_repeat('-', 60) . "\n"
          . "ATTACHED DOCUMENTS\n"
          . str_repeat('-', 60) . "\n"
          . $intro . "\n";
    foreach ($files as $f) {
        $body .= '  - ' . attachment_label($f) . "\n";
    }
    if ($closing !== '') $body .= "\n" . $closing;
    return $body;
}

function build_email_send(array $prof, string $uniName): array {
    $s = load_settings();
    $vars = template_vars($prof, $uniName);

    if (is_usa_university($uniName)) {
        $tpl = $s['usa'];
        $subject = render_template($tpl['subject'] ?? '', $vars);
        $body    = render_template($tpl['body'] ?? '', $vars);
    } elseif (is_thailand_university($uniName)) {
        $tpl = $s['thailand'] ?? ($s['europe'] ?? $s['template']);
        $subject = render_template($tpl['subject'] ?? '', $vars);
        $body    = render_template($tpl['body'] ?? '', $vars);
    } elseif (is_germany_university($uniName)) {
        $tpl = $s['germany'] ?? ($s['europe'] ?? $s['template']);
        $subject = render_template($tpl['subject'] ?? '', $vars);
        $body    = render_template($tpl['body'] ?? '', $vars);
    } elseif (is_malaysia_university($uniName)) {
        $tpl = $s['malaysia'] ?? ($s['template'] ?? []);
        $subject = render_template($tpl['subject'] ?? '', $vars);
        $body    = render_template($tpl['body'] ?? '', $vars);
    } elseif (is_european_university($uniName)) {
        $tpl = $s['europe'] ?? ($s['usa'] ?? $s['template']);
        $subject = render_template($tpl['subject'] ?? '', $vars);
        $body    = render_template($tpl['body'] ?? '', $vars);
    } else {
        $tpl = $s['template'];
        if (($tpl['mode'] ?? 'custom') === 'custom') {
            $subject = render_template($tpl['subject'] ?? '', $vars);
            $body    = render_template($tpl['body'] ?? '', $vars);
        } else {
            $subject = ($prof['subject'] ?? '') !== '' ? $prof['subject'] : render_template($tpl['subject'] ?? '', $vars);
            $body = trim($prof['body'] ?? '');
        }
    }

    $proposal = trim($prof['proposal'] ?? '');
    if ($proposal !== '' && ($s['proposal']['include_in_body'] ?? true)) {
        $header = (string) ($s['proposal']['header'] ?? 'PART 2 - RESEARCH PROPOSAL (MSc)');
        $body .= "\n\n" . str_repeat('-', 60) . "\n" . $header . "\n"
               . str_repeat('-', 60) . "\n" . $proposal;
    }

    $body .= attachment_note(
        'Please find attached the following supporting documents:',
        'Please let me know if you need any additional documents.'
    );

    return [$subject, $body];
}

function build_followup_email(array $prof, string $uniName): array {
    $surname = $prof['professor'] ?? 'Professor';
    $uni = $uniName;
    $wechat = 'wxid_mo4jvmbxn26j22';

    if (is_usa_university($uniName)) {
        $vars = template_vars($prof, $uniName);
        $program = $vars['Program'];
        $city = $vars['City'];
        $location = $city !== '' ? "$city, United States" : 'the United States';
        $en = "Dear Professor $surname,

I am writing to gently follow up on the email I sent regarding my application to the Master's program in $program at $uni in $location.

I remain very interested in the possibility of working under your supervision, and I would be grateful for any guidance you could share - even a brief note on whether you are accepting new graduate students this cycle.

If you did not receive my earlier message, I would be happy to resend my CV, transcripts, and research statement.

Thank you again for your time, and I hope to hear from you.

Best regards,
Noman Hafeez
nomanhafeez667@gmail.com
+92 347 5994022 (WhatsApp)
https://www.linkedin.com/in/neumanh667/";

        return ["Follow-up: Prospective MS Applicant - $program at $uni", $en];
    }

    if (is_thailand_university($uniName)) {
        $vars = template_vars($prof, $uniName);
        $program = $vars['Program'];
        $city = $vars['City'];
        $sch = scholarship_for_university($uniName);
        $scholarship = $sch['name'] ?? 'available scholarship or funding options';
        $location = $city !== '' ? "$city, Thailand" : 'Thailand';
        $en = "Dear Professor $surname,

I am writing to gently follow up on the email I sent regarding my application to the Master's programme in $program at $uni in $location.

I remain very interested in the possibility of working under your supervision, and I would be grateful for any guidance you could share - even a brief note on whether you are accepting new master's students for the next intake.

I am also continuing to explore funding opportunities, including $scholarship. If you did not receive my earlier message, I would be happy to resend my CV, transcripts, and a short research statement.

Thank you again for your time, and I hope to hear from you.

Best regards,
Noman Hafeez
nomanhafeez667@gmail.com
+92 347 5994022 (WhatsApp)
https://www.linkedin.com/in/neumanh667/";

        return ["Follow-up: Prospective MS Applicant - $program at $uni", $en];
    }

    if (is_germany_university($uniName)) {
        $vars = template_vars($prof, $uniName);
        $program = $vars['Program'];
        $city = $vars['City'];
        $sch = scholarship_for_university($uniName);
        $scholarship = $sch['name'] ?? 'DAAD Scholarships';
        $schUrl = $sch['url'] ?? 'https://www.daad.de/en/studying-in-germany/scholarships/daad-scholarships/';
        $location = $city !== '' ? "$city, Germany" : 'Germany';
        $en = "Dear Professor $surname,

I am writing to gently follow up on the email I sent regarding my application to the Master's programme in $program at $uni in $location.

I remain very interested in the possibility of working under your supervision, and I would be grateful for any guidance you could share - even a brief note on whether you are accepting new master's students for the next intake.

I am also continuing to explore funding options for international students in Germany, including $scholarship ($schUrl). If you did not receive my earlier message, I would be happy to resend my CV, transcripts, and a short research statement.

Thank you again for your time, and I hope to hear from you.

Best regards,
Noman Hafeez
nomanhafeez667@gmail.com
+92 347 5994022 (WhatsApp)
https://www.linkedin.com/in/neumanh667/";

        return ["Follow-up: Prospective MS Applicant - $program at $uni", $en];
    }

    if (is_malaysia_university($uniName)) {
        $vars = template_vars($prof, $uniName);
        $program = $vars['Program'];
        $city = $vars['City'];
        $sch = scholarship_for_university($uniName);
        $scholarship = $sch['name'] ?? 'available scholarship or funding options';
        $schUrl = $sch['url'] ?? 'https://educationmalaysia.gov.my/';
        $location = $city !== '' ? "$city, Malaysia" : 'Malaysia';
        $en = "Dear Professor $surname,

I am writing to gently follow up on the email I sent regarding my application to the Master's programme in $program at $uni in $location.

I remain very interested in the possibility of working under your supervision, and I would be grateful for any guidance you could share - even a brief note on whether you are accepting new master's students for the next intake.

I am also continuing to explore funding options for international students in Malaysia, including $scholarship ($schUrl). If you did not receive my earlier message, I would be happy to resend my CV, transcripts, and a short research statement.

Thank you again for your time, and I hope to hear from you.

Best regards,
Noman Hafeez
nomanhafeez667@gmail.com
+92 347 5994022 (WhatsApp)
https://www.linkedin.com/in/neumanh667/";

        return ["Follow-up: Prospective MS Applicant - $program at $uni", $en];
    }

    if (is_european_university($uniName)) {
        $vars = template_vars($prof, $uniName);
        $program = $vars['Program'];
        $city = $vars['City'];
        $country = $vars['Country'];
        $sch = scholarship_for_university($uniName);
        $scholarship = $sch['name'] ?? 'the university scholarship scheme';
        $funding = "I am also continuing to explore funding through $scholarship.";
        $location = trim($city . ($country !== '' ? ", $country" : ''));
        $en = "Dear Professor $surname,

I am writing to gently follow up on the email I sent regarding my application to the Master's programme in $program at $uni" . ($location !== '' ? " in $location" : '') . ".

I remain very interested in the possibility of working under your supervision, and I would be grateful for any guidance you could share - even a brief note on whether you are accepting new master's students this cycle.

$funding If you did not receive my earlier message, I would be happy to resend my CV, transcripts, and a short research statement.

Thank you again for your time, and I hope to hear from you.

Best regards,
Noman Hafeez
nomanhafeez667@gmail.com
+92 347 5994022 (WhatsApp)
https://www.linkedin.com/in/neumanh667/";

        return ["Follow-up: Prospective MS Applicant - $program at $uni", $en];
    }

    $en = "Dear Professor $surname,

I am writing to gently follow up on the email I sent regarding my application for the Chinese Government Scholarship (CSC, Type B) for a Master's degree in Computer Science / Artificial Intelligence at $uni, China.

I remain very interested in the possibility of working under your supervision, and I would be grateful for any guidance you could share - even a brief note on whether you are taking on new graduate students this cycle.

If you did not receive my earlier message, I would be happy to resend my CV, transcripts, and research proposal.

Thank you again for your time, and I hope to hear from you.

Best regards,
Noman Hafeez
nomanhafeez667@gmail.com
+92 347 5994022 (WhatsApp)
https://www.linkedin.com/in/neumanh667/
WeChat: $wechat";

    $zh = "中文版本（跟进邮件）:

尊敬的 $surname 教授：

您好！我想就此前发送的关于中国政府奖学金（CSC，B类）攻读计算机科学 / 人工智能硕士、意向院校为{$uni}的邮件，向您做一个温和的跟进。

我依然非常希望能在您的指导下攻读研究生。如您方便，哪怕简要告知本学年是否招收新生，我都将不胜感激。

若您此前未收到我的邮件，我很乐意重新发送个人简历、成绩单与研究计划。

再次感谢您的时间，期待您的回复。

此致
敬礼

Noman Hafeez
nomanhafeez667@gmail.com
+92 347 5994022 (WhatsApp)
https://www.linkedin.com/in/neumanh667/
微信 (WeChat)：$wechat";

    $subject = "Follow-up / 跟进: CSC (Type B) MSc inquiry - Prof. $surname";
    $body = $en . "\n\n" . $zh;

    return [$subject, $body];
}

function load_admission_timelines(): array {
    static $data = null;
    if ($data !== null) return $data;
    $file = APP_DIR . '/data/admission_timelines.json';
    $data = ['byUniversity' => [], 'byCountry' => []];
    $decoded = db_kv_load('admission_timelines');
    if (is_array($decoded)) $data = array_replace_recursive($data, $decoded);
    return $data;
}

function admission_timeline_for_university(string $uniName): array {
    $info = university_info($uniName);
    $canon = (string) ($info['canonical'] ?? $uniName);
    $country = (string) ($info['country'] ?? '');
    $tl = load_admission_timelines();
    $byU = is_array($tl['byUniversity'] ?? null) ? $tl['byUniversity'] : [];
    $byC = is_array($tl['byCountry'] ?? null) ? $tl['byCountry'] : [];

    $entry = null;
    foreach ([$uniName, $canon] as $k) {
        if ($k !== '' && isset($byU[$k]) && is_array($byU[$k])) { $entry = $byU[$k]; break; }
    }
    // case-insensitive fallback
    if ($entry === null) {
        $targets = [strtolower(trim($uniName)), strtolower(trim($canon))];
        foreach ($byU as $k => $v) {
            if (is_array($v) && in_array(strtolower(trim((string)$k)), $targets, true)) { $entry = $v; break; }
        }
    }

    $countryFallback = '';
    if ($country !== '' && isset($byC[$country])) $countryFallback = (string) $byC[$country];
    if ($countryFallback === '' && $country !== '') {
        foreach ($byC as $ck => $cv) {
            if (strcasecmp((string)$ck, $country) === 0) { $countryFallback = (string)$cv; break; }
        }
    }

    if ($entry === null) {
        $text = $countryFallback !== '' ? $countryFallback : 'Start: N/A — End: N/A';
        return [
            'found' => false,
            'approx' => true,
            'masters' => $text,
            'intake' => '',
            'source' => '',
            'based_on' => '',
            'note' => '',
            'country' => $country,
            'canonical' => $canon,
        ];
    }

    return [
        'found' => true,
        'approx' => !empty($entry['approx']),
        'masters' => (string) ($entry['masters'] ?? ''),
        'intake' => (string) ($entry['intake'] ?? ''),
        'source' => (string) ($entry['source'] ?? ''),
        'based_on' => (string) ($entry['based_on'] ?? ''),
        'note' => (string) ($entry['note'] ?? ''),
        'checked' => (string) ($entry['checked'] ?? ''),
        'country' => $country,
        'canonical' => $canon,
    ];
}
