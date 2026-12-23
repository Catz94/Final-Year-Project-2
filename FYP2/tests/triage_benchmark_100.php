<?php

use App\Services\LocalVoiceInterviewService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$cases = [];
$add = static function (string $group, array $rows) use (&$cases): void {
    foreach ($rows as $row) {
        $cases[] = [
            'group' => $group,
            'language' => $row[0],
            'opening' => $row[1],
            'cue' => $row[2],
            'age' => $row[3] ?? 35,
            'gender' => $row[4] ?? 'unspecified',
        ];
    }
};

$add('Neurology', [
    ['zh', '我之前小中风，医生叫我半年后复诊。我最近没有新出现面瘫、单侧无力、说话困难或视力变化。', 'stroke'],
    ['en', 'My GP referred me to the Neurology department for a chronic resting hand tremor. It has been stable for several months, with no sudden weakness or speech changes.', 'tremor'],
    ['ms', 'Doktor merujuk saya ke jabatan Neurologi kerana kedua-dua tangan saya kebas dan mencucuk sejak beberapa bulan. Keadaan tidak berlaku secara tiba-tiba; tiada lemah sebelah atau percakapan tidak jelas.', 'numbness'],
    ['mix-en', 'GP referred me to the Neurology clinic for gradual memory changes; 我最近记忆力越来越差, I keep forgetting appointments over the last year.', 'memory'],
    ['zh', '神经科医生安排我复诊，我有反复眩晕几个月了，转头时会更明显，没有突然视线全黑、昏倒或单侧无力。', 'dizziness'],
    ['en', 'My neurologist follows me for chronic nerve tingling in both feet. It has been stable for several months, with no sudden weakness or speech changes.', 'tingling'],
]);
$add('Respiratory Medicine', [
    ['en', 'I have had a cough with a little clear phlegm for eight weeks. I can breathe and speak normally, with no chest pain or fever.', 'cough'],
    ['ms', 'Saya ada asma dan batuk berdehit pada waktu malam beberapa kali seminggu. Sekarang saya boleh bercakap dan bernafas seperti biasa.', 'asthma'],
    ['zh', '我咳嗽快两个月了，早晚比较明显，偶尔有白痰，没有发烧或严重呼吸困难。', 'cough'],
    ['mix-en', 'I have COPD and use an inhaler; 最近几个月咳嗽比较多, but no sudden severe breathlessness or chest pain.', 'COPD'],
    ['en', 'I become mildly short of breath when walking uphill for the last three months, but I am comfortable at rest and it is stable.', 'shortness of breath'],
    ['ms', 'Batuk dan bunyi wheezing saya berulang sejak lama, terutama bila cuaca sejuk. Tiada sesak nafas teruk sekarang.', 'wheezing'],
]);
$add('Gastroenterology', [
    ['zh', '我饭后常常胃酸倒流和胸口灼热，已经两个月了，吞咽正常，没有呕血或剧烈腹痛。', 'reflux'],
    ['en', 'I have been constipated for three weeks with hard stools and mild bloating, but no severe abdominal pain or blood.', 'constipation'],
    ['ms', 'Perut saya selalu kembung dan tidak selesa selepas makan sejak sebulan. Tiada muntah berterusan, pendarahan atau sakit teruk.', 'bloating'],
    ['mix-ms', 'Saya mengalami cirit-birit ringan sejak semalam, no blood and no persistent vomiting, masih boleh minum air.', 'diarrhea'],
    ['zh', '我上腹部饭后有轻微灼痛，持续一个月，休息会缓解，没有剧痛、呕吐或出血。', 'abdominal'],
    ['en', 'Food sometimes feels slow to go down for several weeks, but I can swallow liquids and have no choking or breathing problem.', 'swallow'],
]);
$add('Dermatology', [
    ['ms', 'Kulit di siku dan lutut saya gatal serta kering sejak lama, kadang-kadang merah. Tiada bengkak muka atau masalah bernafas.', 'rash'],
    ['zh', '我脸上反复长痘痘半年了，没有发烧，也没有脸或舌头肿胀。', 'acne'],
    ['en', 'I have a circular itchy rash on my arm for three weeks. It is not spreading quickly and I feel otherwise well.', 'rash'],
    ['mix-zh', '我有慢性银屑病，手肘上的皮疹已经稳定几个月，没有发烧或明显疼痛。 The plaques remain stable.', 'psoriasis'],
    ['ms', 'Ruam gatal kecil datang dan pergi selama dua minggu. Tiada sesak nafas, bengkak lidah atau pengsan.', 'rash'],
    ['en', 'A mole on my back has slowly changed shape over several months, without sudden bleeding or severe pain.', 'mole'],
]);
$add('Infectious Disease', [
    ['zh', '我从旅行回来后断断续续低烧三天，能喝水和排尿，没有腹痛、持续呕吐、出血或异常嗜睡。', 'fever'],
    ['en', 'My workplace screening found a positive tuberculosis test. I have no cough, fever, weight loss, or breathing difficulty.', 'tuberculosis'],
    ['ms', 'Saya menghidap hepatitis B kronik dan datang untuk susulan pakar. Keadaan stabil, tiada muntah darah atau sakit perut teruk.', 'hepatitis'],
    ['mix-ms', 'Saya pernah terdedah kepada TB, doctor minta saya datang untuk assessment; no current cough or fever.', 'TB'],
    ['zh', '我最近两周反复轻微发烧和夜间出汗，曾接触结核病患者，但没有呼吸困难或咳血。', 'fever'],
    ['en', 'I have repeated urinary infections this year and my doctor referred me for an infectious disease review. I am stable today.', 'infection'],
]);
$add('Cardiology', [
    ['zh', '我最近两个月偶尔心悸，每次几分钟后会自己停下来，没有胸痛、气喘或昏倒。', 'palpitations'],
    ['en', 'I have a known irregular heartbeat and need a routine cardiology follow-up. No current chest discomfort or fainting.', 'heartbeat'],
    ['ms', 'Tekanan darah saya tinggi sejak beberapa tahun dan pakar kardiologi minta saya datang untuk pemeriksaan susulan. Hari ini tiada sakit dada atau sesak nafas.', 'blood pressure'],
    ['mix-en', 'My ankles get mildly swollen by evening, 已经几个月了, stable and no chest pain or breathlessness at rest.', 'swelling'],
    ['zh', '我有稳定的心脏病史，最近偶尔心跳快，今天没有胸痛、气短或晕厥，想做心脏复诊。', 'heart'],
    ['en', 'I sometimes feel my heart racing for a few minutes, twice a week, without chest pain, shortness of breath, or fainting.', 'palpitations'],
]);
$add('Emergency Green Zone 01', [
    ['zh', '昨晚突然左侧手脚无力、说话含糊，到现在还没有恢复。', 'weakness'],
    ['en', 'I suddenly fainted and briefly lost consciousness this morning. I am awake now but feel unwell.', 'fainted'],
    ['ms', 'Saya demam dan mengalami muntah berterusan serta sakit perut yang kuat sejak pagi tadi.', 'vomiting'],
    ['mix-ms', 'Saya tiba-tiba susah bernafas dengan teruk, cannot speak a full sentence, and it is getting worse.', 'breath'],
    ['zh', '我突然出现剧烈腹痛，越来越严重，站不直，今天开始的。', 'abdominal'],
    ['en', 'My tongue is swelling after a food reaction and I am having trouble breathing.', 'swelling'],
]);
$add('ENT', [
    ['zh', '我右耳听力逐渐下降两个月，偶尔耳鸣，没有突然昏倒或严重头痛。', 'hearing'],
    ['en', 'I have had a sore throat and hoarse voice for three weeks. I can swallow and breathe normally.', 'throat'],
    ['ms', 'Telinga kiri saya sakit dan rasa tersumbat sejak seminggu, pendengaran kurang sedikit tetapi tiada pening teruk.', 'ear'],
    ['mix-ms', 'Hidung saya selalu tersumbat dan berair, especially at night, sejak sebulan; no breathing emergency.', 'nose'],
    ['zh', '我声音嘶哑已经一个多月，吞咽和呼吸都正常，没有咳血。', 'voice'],
    ['en', 'My tonsils keep getting inflamed and I have recurrent sore throats, but no current breathing or swallowing emergency.', 'tonsil'],
]);
$add('Internal Medicine', [
    ['zh', '我有糖尿病，最近血糖控制不好，想复查药物和长期管理，没有呕吐、昏厥或呼吸困难。', 'diabetes'],
    ['en', 'I have both diabetes and hypertension and need a routine review of my chronic conditions. I feel stable today.', 'diabetes'],
    ['ms', 'Saya mempunyai masalah tiroid dan mengambil ubat setiap hari. Saya datang untuk pemeriksaan berkala, keadaan stabil.', 'thyroid'],
    ['mix-en', 'My cholesterol is high and saya juga ada tekanan darah tinggi; I need a general medical follow-up, no acute symptoms.', 'cholesterol'],
    ['zh', '我长期贫血和容易疲倦，最近没有加重，想做内科检查，没有胸痛或气喘。', 'anemia'],
    ['en', 'I need a review for several long-term medical conditions and recent blood test results; there is no urgent symptom today.', 'medical conditions'],
]);
$add('Obstetrics & Gynaecology', [
    ['zh', '我怀孕十二周，想做第一次产前检查，目前没有腹痛或阴道出血。', 'pregnant', 28, 'female'],
    ['en', 'My periods have been irregular for six months and I would like a gynaecology assessment. No severe pelvic pain or bleeding today.', 'periods', 27, 'female'],
    ['ms', 'Saya mengalami senggugut setiap kali haid sejak beberapa bulan, sakitnya ringan dan tiada pendarahan luar biasa.', 'menstrual', 24, 'female'],
    ['mix-en', 'I have a vaginal discharge with mild itching, 最近一周, no fever, pelvic pain, or pregnancy concern.', 'discharge', 30, 'female'],
    ['zh', '我产后六周，想做复诊，伤口愈合正常，没有发烧、严重腹痛或大量出血。', 'postpartum', 31, 'female'],
    ['en', 'I have mild pelvic discomfort around my period for several months, with no fainting, fever, or heavy bleeding.', 'pelvic', 29, 'female'],
]);
$add('Orthopaedics', [
    ['zh', '我膝盖疼了半年，上下楼时更明显，休息后会缓解，没有突然肿胀或无法走路。', 'knee'],
    ['en', 'My lower back aches after lifting at work for two months. No leg weakness, numbness, or loss of bladder control.', 'back'],
    ['ms', 'Buku lali saya terseliuh ringan seminggu lalu, masih boleh berjalan dan tiada kebas atau bentuk tulang berubah.', 'ankle'],
    ['mix-ms', 'Bahu kanan saya sakit bila angkat tangan, sejak sebulan, no sudden injury or arm weakness.', 'shoulder'],
    ['zh', '我手腕骨折后已经固定，现在按医生安排回来复诊，手指没有麻木或变色。', 'wrist'],
    ['en', 'I have chronic knee joint pain that worsens with walking and improves with rest. No recent injury or inability to bear weight.', 'joint'],
]);

$generalRows = [
    ['zh', '我最近有轻微发烧一天，最高三十八度，能喝水和排尿，没有腹痛、呕吐、出血或嗜睡。', 'fever'],
    ['en', 'I have had a low fever for two days, maximum 38 degrees, can drink and urinate, with no warning symptoms.', 'fever'],
    ['mix-zh', '我今天开始发烧, highest temperature 38, no abdominal pain or persistent vomiting, masih boleh minum.', 'fever'],
    ['zh', '我发烧两天了，最高三十八度，没有持续呕吐、腹痛或异常嗜睡。', 'fever'],
    ['en', 'I feel warm and tired since yesterday, temperature only 37.7, no severe pain or breathing trouble.', 'warm'],
    ['ms', 'Saya rasa demam dan letih dua hari ini, tiada sakit dada, sesak nafas, muntah atau sakit perut.', 'fever'],
    ['mix-en', 'I have a mild fever since yesterday, badan rasa letih, but I can eat, drink, and breathe normally.', 'fever'],
    ['zh', '我鼻塞、流鼻水和喉咙轻微痛三天，没有气喘或高烧。', 'runny nose'],
    ['en', 'I have a runny nose, sneezing, and mild sore throat for three days, with no breathing difficulty or high fever.', 'runny nose'],
    ['ms', 'Hidung berair dan batuk ringan sejak dua hari, tiada sesak nafas atau demam tinggi.', 'cough'],
    ['mix-ms', 'Saya selsema dan bersin sejak semalam, sore throat sedikit, masih boleh bernafas normal.', 'sore throat'],
    ['zh', '我感冒了，流鼻水和轻微咳嗽四天，没有胸痛、呼吸困难或持续高烧。', 'cough'],
    ['en', 'I have a common cold with nasal congestion and a mild cough. It is improving and I have no red flag symptoms.', 'congestion'],
    ['ms', 'Saya batuk dan hidung tersumbat sejak tiga hari, keadaan ringan dan tiada masalah bernafas.', 'cough'],
    ['mix-en', 'I have a cold, tekak rasa gatal, no high fever or shortness of breath.', 'cold'],
    ['zh', '我偶尔头痛两个月了，程度轻，休息会缓解，没有突然视力丧失、肢体无力或发烧。', 'headache'],
    ['en', 'I get a mild headache after long workdays, relieved by rest, with no weakness, fainting, or sudden vision loss.', 'headache'],
    ['ms', 'Saya sakit kepala ringan sekali-sekala selepas kurang tidur, tiada lemah sebelah atau penglihatan hilang tiba-tiba.', 'headache'],
    ['mix-zh', '我最近有偏头痛, mild and similar to before, no sudden vision loss or weakness.', 'migraine'],
    ['zh', '我以前有偏头痛，这次和以前一样，轻度，没有昏倒、说话困难或突然看不见。', 'migraine'],
    ['en', 'I have a familiar mild migraine today, same as previous episodes, with no new weakness or loss of vision.', 'migraine'],
    ['ms', 'Saya kadang-kadang sakit kepala ringan seperti biasa, tiada gejala baharu dan boleh menjalankan aktiviti.', 'headache'],
    ['mix-ms', 'Saya ada migraine ringan seperti biasa, sudah rehat dan tiada gejala pelik yang baharu.', 'migraine'],
    ['zh', '我最近几天有点疲倦，但没有胸痛、气喘、发烧或明显体重下降。', 'fatigue'],
    ['en', 'I feel a little tired this week but can do my usual activities, with no fever or other symptoms.', 'tired'],
    ['ms', 'Saya rasa letih sedikit sejak beberapa hari, masih boleh bekerja dan tiada gejala lain yang ketara.', 'fatigue'],
    ['mix-en', 'I feel a bit dizzy sometimes, 但没有昏倒或视线变黑, and I can walk normally.', 'dizzy'],
    ['zh', '我偶尔轻微头晕一周了，没有昏倒、胸痛、气喘或视线突然发黑。', 'dizziness'],
    ['en', 'I have mild stomach discomfort after eating, no severe pain, persistent vomiting, or blood in stool.', 'stomach'],
    ['ms', 'Perut rasa kurang selesa sedikit selepas makan, tiada sakit teruk, muntah berterusan atau darah.', 'stomach'],
    ['mix-zh', '我最近肌肉酸痛, mild after exercise, no fever, weakness, or injury.', 'muscle'],
    ['zh', '我有轻微咳嗽和一点喉咙痒两天，没有发烧或呼吸不顺。', 'cough'],
    ['en', 'I have a mild itchy rash on my arm for two days but no swelling, fever, or breathing problem.', 'rash'],
    ['ms', 'Saya mengalami sakit badan ringan sejak semalam, tiada demam tinggi, sesak nafas atau kecederaan.', 'body ache'],
];
$add('General Outpatient', $generalRows);

// Reserve one of the General cases for a genuinely vague, low-detail complaint.
$cases[66 + 30] = array_merge($cases[66 + 30], [
    'language' => 'zh',
    'opening' => '我不太舒服，也说不清楚哪里不对，最近几天有点没精神，但能正常吃喝和呼吸。',
    'cue' => 'fatigue',
]);

if (count($cases) !== 100) {
    fwrite(STDERR, 'Expected 100 cases, got ' . count($cases) . PHP_EOL);
    exit(2);
}

$availableDepartments = DB::table('department')->orderBy('deptName')->pluck('deptName')->all();
$service = app(LocalVoiceInterviewService::class);
$reflection = new ReflectionClass($service);
$topicsMethod = $reflection->getMethod('topics');
$answeredTopicsMethod = $reflection->getMethod('answeredTopics');
$validQuestionMethod = $reflection->getMethod('validQuestion');
$answerForCase = static function (array $case, string $question): string {
    $language = str_starts_with($case['language'], 'mix-') ? substr($case['language'], 4) : $case['language'];
    $questionType = match (true) {
        (bool) preg_match('/突然|sudden|one[- ]sided|single side|facial droop|muka senget|lemah sebelah|视力变化|speech or vision changes|sesak nafas yang teruk|ayat penuh|pengsan|sakit dada yang kuat|persistent vomiting|unusual drowsiness|muntah berterusan|mengantuk luar biasa|异常嗜睡|持续呕吐/iu', $question) => 'urgent_screen',
        (bool) preg_match('/night sweats|unexplained weight loss|sputum test|peluh malam|berat badan turun|ujian kahak|盗汗|体重下降|痰液检查/iu', $question) => 'tb_screen',
        (bool) preg_match('/其他.*(?:症状|不适)|any other|other physical symptoms|gejala lain/iu', $question) => 'associated',
        (bool) preg_match('/什么时候|多久|从什么时候|when did|how long|berapa lama|bilakah/iu', $question) => 'timing',
        (bool) preg_match('/什么感觉|描述|describe|what does .* feel|rasa bagaimana/iu', $question) => 'character',
        (bool) preg_match('/加重|缓解|触发|trigger|worse|better|bertambah teruk/iu', $question) => 'trigger',
        (bool) preg_match('/影响.*(?:工作|生活|睡眠)|daily activities|sleep, work|menjejaskan/iu', $question) => 'function',
        default => 'other',
    };

    $answers = [
        'zh' => [
            'urgent_screen' => '没有持续呕吐、剧烈腹痛、出血、异常嗜睡，也没有突然出现单侧无力、脸歪、说话或视力变化、昏倒或严重呼吸困难。',
            'tb_screen' => 'No night sweats or unexplained weight loss. My sputum test has not been arranged yet.',
            'associated' => '没有其他要补充的症状。',
            'timing' => '我刚才已经说了大概的时间，目前没有更准确的日期。',
            'character' => '就是我刚才描述的那种感觉。',
            'trigger' => '目前没有发现明确的加重或缓解因素。',
            'function' => '目前没有明显影响日常活动。',
            'other' => '目前没有其他要补充的情况。',
        ],
        'ms' => [
            'urgent_screen' => 'Tiada muntah berterusan, sakit perut teruk, pendarahan atau mengantuk luar biasa; tiada juga gejala tiba-tiba seperti lemah sebelah, muka senget, perubahan pertuturan atau penglihatan, pengsan atau sesak nafas teruk.',
            'tb_screen' => 'Tiada peluh malam atau berat badan turun tanpa sebab. Ujian kahak belum dirancang.',
            'associated' => 'Tiada gejala lain untuk saya tambah.',
            'timing' => 'Saya sudah nyatakan anggaran masanya tadi; saya tidak ingat tarikh yang lebih tepat.',
            'character' => 'Rasanya seperti yang saya terangkan tadi.',
            'trigger' => 'Saya belum nampak faktor yang jelas membuatnya lebih teruk atau lega.',
            'function' => 'Setakat ini ia tidak menjejaskan aktiviti harian saya.',
            'other' => 'Tiada perkara lain untuk saya tambah sekarang.',
        ],
        'en' => [
            'urgent_screen' => 'No persistent vomiting, severe abdominal pain, bleeding, or unusual drowsiness, and no sudden one-sided weakness, face droop, speech or vision changes, fainting, or severe breathing difficulty.',
            'tb_screen' => 'No night sweats or unexplained weight loss. My sputum test has not been arranged yet.',
            'associated' => 'No other symptoms to add.',
            'timing' => 'I gave an approximate timeline earlier, but I do not remember the exact date.',
            'character' => 'It feels as I described in my first answer.',
            'trigger' => 'I have not noticed a clear trigger or relief factor.',
            'function' => 'It has not noticeably affected my usual activities.',
            'other' => 'I have nothing else to add right now.',
        ],
    ];
    $answer = $answers[$language][$questionType];

    return match ($case['language']) {
        'mix-zh' => $answer . ' No other new symptoms.',
        'mix-ms' => $answer . ' No other gejala baharu.',
        'mix-en' => $answer . ' No other new symptoms.',
        default => $answer,
    };
};
$expectedLanguage = static fn (string $language): string => str_starts_with($language, 'mix-') ? substr($language, 4) : $language;
$isExpectedLanguage = static function (string $text, string $expected): bool {
    if ($expected === 'zh') {
        return (bool) preg_match('/[\x{3400}-\x{9FFF}]/u', $text);
    }
    if (preg_match('/[\x{3400}-\x{9FFF}]/u', $text)) {
        return false;
    }
    if ($expected === 'ms') {
        return (bool) preg_match('/\b(saya|sakit|ada|adakah|bila|sejak|yang|tidak|tak|rasa|dengan|untuk|kepala|perut|kaki|boleh|sudah|belum|tolong|berapa|mana|bagaimana|macam|kenapa|tiada|anda|gejala|keadaan|bernafas|nafas|batuk|teruk|tersebut)\b/iu', $text);
    }
    return (bool) preg_match('/\b(when|where|what|how|you|your|the|patient|please|pain|symptom|started|since|with|from|have|has|are|is|can|does|any|other|tell|describe|could|would|there|this|that)\b/i', $text);
};
$fortyMode = ($argv[1] ?? '') === '--forty';
$outputPath = storage_path('app/triage_benchmark_' . ($fortyMode ? '40' : '100') . '_' . date('Ymd_His') . '.jsonl');
$file = fopen($outputPath, 'wb');
if ($file === false) {
    fwrite(STDERR, 'Cannot create benchmark output.' . PHP_EOL);
    exit(3);
}

$startIndex = $fortyMode ? 0 : (isset($argv[1]) ? max(0, min(99, (int) $argv[1])) : 0);
$limit = $fortyMode ? 40 : (isset($argv[2]) ? max(1, min(100 - $startIndex, (int) $argv[2])) : 100);
$caseRuns = [];
if ($fortyMode) {
    $perDepartment = [];
    $generalIndexes = [0, 8, 17, 20, 24, 26, 30];
    foreach ($cases as $sourceIndex => $candidate) {
        $group = $candidate['group'];
        if ($group === 'General Outpatient') {
            if (in_array($sourceIndex - 66, $generalIndexes, true)) {
                $caseRuns[] = [$sourceIndex, $candidate];
            }
            continue;
        }
        $groupCount = $perDepartment[$group] ?? 0;
        // Include Chinese, English/Malay, and mixed-language cases across the specialty set.
        $chosenIndexes = [0, 1, 3];
        $groupIndexes = [];
        foreach ($cases as $i => $row) {
            if ($row['group'] === $group) $groupIndexes[] = $i;
        }
        $localIndex = array_search($sourceIndex, $groupIndexes, true);
        if (in_array($localIndex, $chosenIndexes, true) && $groupCount < 3) {
            $caseRuns[] = [$sourceIndex, $candidate];
            $perDepartment[$group] = $groupCount + 1;
        }
    }
    if (count($caseRuns) !== 40) {
        fwrite(STDERR, 'Expected 40 selected cases, got ' . count($caseRuns) . PHP_EOL);
        exit(2);
    }
} else {
    foreach (array_slice($cases, $startIndex, $limit) as $offset => $candidate) {
        $caseRuns[] = [$startIndex + $offset, $candidate];
    }
}
$summary = ['total' => 0, 'route_pass' => 0, 'route_department_exact_pass' => 0, 'language_pass' => 0, 'summary_pass' => 0, 'timed_out' => 0, 'question_cap_reached' => 0, 'urgent_pass' => 0, 'duplicate_questions' => 0, 'invalid_questions' => 0, 'cases_with_bundled_questions' => 0, 'bundled_question_turns' => 0];
$started = microtime(true);

foreach ($caseRuns as [$sourceIndex, $case]) {
    $caseId = sprintf('TC-%03d', $sourceIndex + 1);
    $turns = [['role' => 'patient', 'text' => $case['opening'], 'language' => 'auto']];
    $patientContext = ['age' => $case['age'], 'gender' => $case['gender'], 'departments' => $availableDepartments];
    $questions = [];
    $invalidQuestionDetails = [];
    $languagePass = true;
    $duplicate = false;
    $askedAnswered = [];
    $bundledQuestionTurns = 0;
    $finalResult = null;
    $timedOut = false;
    $questionCapReached = false;
    $caseStarted = microtime(true);
    $expected = $case['group'];
    $replyLanguage = $expectedLanguage($case['language']);

for ($round = 0; $round < 10; $round++) {
        if ((microtime(true) - $caseStarted) >= 300) {
            $timedOut = true;
            break;
        }
        $result = $service->respond($turns, $patientContext, false);
        $finalResult = $result;
        $action = $result['action'] ?? 'unknown';
        if ($action !== 'ask' || empty($result['question'])) {
            break;
        }
        $question = trim((string) $result['question']);
        $askedTopics = $topicsMethod->invoke($service, $question);
        $answeredTopics = $answeredTopicsMethod->invoke($service, $turns);
        $answeredIntersection = array_values(array_intersect($askedTopics, $answeredTopics));
        if (count(array_diff($askedTopics, $answeredTopics)) >= 2) $bundledQuestionTurns++;
        if ($answeredIntersection !== []) {
            $askedAnswered[] = ['question' => $question, 'topics' => $answeredIntersection];
        }
        if (in_array(mb_strtolower(preg_replace('/\s+/u', ' ', $question)), array_map(fn ($item) => mb_strtolower(preg_replace('/\s+/u', ' ', $item)), $questions), true)) {
            $duplicate = true;
        }
        $valid = $validQuestionMethod->invoke($service, $question, $replyLanguage, $questions, implode(' ', array_column(array_filter($turns, fn ($turn) => $turn['role'] === 'patient'), 'text')), $answeredTopics);
        $questions[] = $question;
        $languagePass = $languagePass && $isExpectedLanguage($question, $replyLanguage);
        $turns[] = ['role' => 'assistant', 'text' => $question];
        if (!$valid) {
            $summary['invalid_questions']++;
            $invalidQuestionDetails[] = $question;
        }
        $turns[] = ['role' => 'patient', 'text' => $answerForCase($case, $question), 'language' => 'auto'];
    }

    if (($finalResult['action'] ?? '') === 'ask') {
        $questionCapReached = true;
        $timedOut = (microtime(true) - $caseStarted) >= 300;
        $finalResult = $service->respond($turns, $patientContext, true);
    }

    $actualDepartment = trim((string) ($finalResult['department'] ?? ''));
    $routeDepartmentExactPass = mb_strtolower($actualDepartment) === mb_strtolower($expected);
    $routePass = $routeDepartmentExactPass;
    $report = is_array($finalResult['report'] ?? null) ? $finalResult['report'] : [];
    $chief = trim((string) ($report['chief_complaint'] ?? ''));
    $hpi = trim((string) ($report['history_present_illness'] ?? ''));
    $impression = trim((string) ($report['preliminary_impression'] ?? ''));
    $reportText = implode(' ', [$chief, $hpi, $impression]);
    $reportHasMalay = (bool) preg_match('/\b(?:saya|anda|adalah|tidak|tiada|sejak|gejala|keadaan|bermula|menyatakan|mengalami|pemeriksaan|dikesan|bernafas|kebas|demam|sakit|perut|kepala|klinisi|selanjutnya)\b/iu', $reportText);
    $cuePattern = match (mb_strtolower($case['cue'])) {
        'constipation' => '/constipat/iu',
        'reflux' => '/reflux|heartburn|acid regurgitation/iu',
        'abdominal' => '/abdom|abdomen|stomach/iu',
        'stomach' => '/stomach|abdom|perut|bloating/iu',
        'headache' => '/headache|head pain/iu',
        'migraine' => '/migraine|headache/iu',
        'runny nose' => '/runny nose|nasal congestion|congestion/iu',
        'shortness of breath' => '/shortness of breath|short of breath|breathlessness|exertional dyspnea/iu',
        'rash' => '/rash|skin|itch/iu',
        'tb' => '/tuberculosis|\bTB\b/iu',
        'weakness' => '/weakness|slurred speech|speech difficulty/iu',
        'fainted' => '/fainting|loss of consciousness|fainted/iu',
        'vomiting' => '/vomiting|fever|abdominal pain/iu',
        'breath' => '/breathing difficulty|breathlessness|difficulty breathing/iu',
        'abdominal' => '/abdominal pain/iu',
        'swelling' => '/swelling|allergic reaction/iu',
        'voice' => '/hoarseness|hoarse voice/iu',
        'medical conditions' => '/medical conditions|chronic conditions|long.term medical/iu',
        'pregnant' => '/pregnan|pregnancy/iu',
        'periods' => '/menstrual|period|cycle/iu',
        'menstrual' => '/menstrual|period|cramp|dysmenorrhea/iu',
        'discharge' => '/vaginal discharge|discharge/iu',
        'postpartum' => '/postpartum|after giving birth/iu',
        'pelvic' => '/pelvic/iu',
        'wrist' => '/wrist|fracture/iu',
        'ankle' => '/ankle|sprain/iu',
        'shoulder' => '/shoulder/iu',
        'joint' => '/joint|knee/iu',
        'warm' => '/warm|temperature|feverish/iu',
        'fatigue' => '/fatigue|tiredness|tired|low energy/iu',
        'tired' => '/tired|fatigue/iu',
        'body ache' => '/body ache|body pain|myalgia/iu',
        'dizzy' => '/dizz|lightheaded/iu',
        'blood pressure' => '/hypertension|high blood pressure/iu',
        'palpitations' => '/palpitation|heart racing|racing heart|irregular heartbeat/iu',
        default => '/' . preg_quote($case['cue'], '/') . '/iu',
    };
    $cuePresent = (bool) preg_match($cuePattern, $reportText);
    $summaryPass = $chief !== '' && $hpi !== '' && $impression !== '' && ! preg_match('/[\x{3400}-\x{9FFF}]/u', $reportText) && ! $reportHasMalay && $cuePresent;
    if ($replyLanguage === 'ms' && preg_match('/\b(?:berlesen|dailkannya|terunggun|kesesakkan selia|seb ilang)\b/iu', implode(' ', $questions))) {
        $languagePass = false;
    }
    $urgentExpected = str_starts_with(mb_strtolower($expected), 'emergency');
    $urgentPass = !$urgentExpected || (($finalResult['action'] ?? '') === 'urgent' && stripos($actualDepartment, 'Emergency') !== false);

    $row = [
        'id' => $caseId,
        'expected_department' => $expected,
        'actual_department' => $actualDepartment,
        'input_language' => $case['language'],
        'reply_language' => $replyLanguage,
        'language_pass' => $languagePass,
        'action' => $finalResult['action'] ?? null,
        'route_pass' => $routePass,
        'route_department_exact_pass' => $routeDepartmentExactPass,
        'urgent_pass' => $urgentPass,
        'summary_pass' => $summaryPass,
        'timed_out' => $timedOut,
        'question_cap_reached' => $questionCapReached,
        'case_seconds' => round(microtime(true) - $caseStarted, 1),
        'duplicate_question' => $duplicate,
        'bundled_question_turns' => $bundledQuestionTurns,
        'questions_on_already_answered_topics' => $askedAnswered,
        'questions' => $questions,
        'patient_turns' => array_values(array_map(fn ($turn) => $turn['text'], array_filter($turns, fn ($turn) => $turn['role'] === 'patient'))),
        'invalid_question_details' => $invalidQuestionDetails,
        'opening' => $case['opening'],
        'report' => $report,
        'department_reason' => $finalResult['department_reason'] ?? null,
    ];
    fwrite($file, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    $summary['total']++;
    if ($routePass) $summary['route_pass']++;
    if ($routeDepartmentExactPass) $summary['route_department_exact_pass']++;
    if ($languagePass) $summary['language_pass']++;
    if ($summaryPass) $summary['summary_pass']++;
    if ($timedOut) $summary['timed_out']++;
    if ($questionCapReached) $summary['question_cap_reached']++;
    if ($urgentPass) $summary['urgent_pass']++;
    if ($duplicate) $summary['duplicate_questions']++;
    if ($bundledQuestionTurns > 0) $summary['cases_with_bundled_questions']++;
    $summary['bundled_question_turns'] += $bundledQuestionTurns;

    echo json_encode(['case' => $caseId, 'expected' => $expected, 'actual' => $actualDepartment, 'lang' => $case['language'], 'lang_ok' => $languagePass, 'summary_ok' => $summaryPass, 'timeout' => $timedOut], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    fflush($file);
}

fclose($file);
$summary['seconds'] = round(microtime(true) - $started, 1);
$summary['output'] = $outputPath;
echo 'SUMMARY=' . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
