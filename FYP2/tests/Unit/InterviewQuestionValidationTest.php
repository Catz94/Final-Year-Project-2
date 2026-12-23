<?php

namespace Tests\Unit;

use App\Services\LocalVoiceInterviewService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class InterviewQuestionValidationTest extends TestCase
{
    private function valid(string $question, string $language, array $asked = [], string $complaint = '', array $answered = []): bool
    {
        return (new ReflectionMethod(LocalVoiceInterviewService::class, 'validQuestion'))->invoke(
            new LocalVoiceInterviewService,
            $question,
            $language,
            $asked,
            $complaint,
            $answered
        );
    }

    public function test_rejects_a_question_contaminated_by_json_fragments(): void
    {
        $this->assertFalse($this->valid('How does wheezing change with exercise?”} {“urgent_message”:null', 'en'));
    }

    public function test_does_not_repeat_reported_pain_character_or_other_symptoms(): void
    {
        $service = new LocalVoiceInterviewService;
        $answered = (new ReflectionMethod(LocalVoiceInterviewService::class, 'answeredTopics'))->invoke(
            $service,
            [
                ['role' => 'patient', 'text' => 'I have a dull ache in my upper tummy after meals.'],
                ['role' => 'patient', 'text' => "It's mild, about 3 out of 10. No other symptoms."],
            ]
        );

        $this->assertContains('character', $answered);
        $this->assertContains('severity', $answered);
        $this->assertFalse($this->valid(
            'Can you describe the pain further – does it feel like gas, pressure, or something else?',
            'en',
            [],
            'I have a dull ache in my upper tummy after meals.',
            $answered
        ));
        $this->assertFalse($this->valid(
            'Have you noticed any other physical symptoms with this problem?',
            'en',
            [],
            'No other symptoms.',
            $answered
        ));
    }

    public function test_rejects_a_paraphrase_of_the_same_question(): void
    {
        $previous = 'When you say wheezing, can you describe how it changes with exercise: does it get worse, stay the same, or improve?';
        $this->assertFalse($this->valid(
            'Could you describe how your wheezing changes during exercise: does it get worse, stay about the same, or improve?',
            'en',
            [$previous],
            'I have wheezing.'
        ));
    }

    public function test_does_not_repeat_exercise_effect_or_dry_cough_already_reported(): void
    {
        $this->assertFalse($this->valid(
            'How does your wheezing change with exercise?',
            'en',
            [],
            'I have a dry cough and wheezing, mainly after exercise.',
            ['triggers', 'cough_character']
        ));
        $this->assertFalse($this->valid(
            'When you say cough, is it dry or do you bring up any phlegm?',
            'en',
            [],
            'I have a dry cough and wheezing, mainly after exercise.',
            ['triggers', 'cough_character']
        ));
    }

    public function test_keeps_a_clean_pair_of_related_fever_questions(): void
    {
        $this->assertTrue($this->valid('您从什么时候开始发烧？最高测到多少度？', 'zh', [], '我发烧'));
        $this->assertFalse($this->valid(
            'Baiklah. Bolehkah anda ceritakan sedikit lagi tentang pola haid anda sebelum tiga bulan ini dan setiap perubahan yang anda alami? Adakah terdapat perubahan pada aliran darah, rasa sakit di beberapa tempat, tidur, selera makan atau gejala lain yang anda perhatikan sepanjang tempoh ini?',
            'ms',
            [],
            'Haid saya tidak teratur.'
        ));
    }

    public function test_recurring_itchy_rash_matches_dermatology_and_does_not_repeat_reported_timing(): void
    {
        $service = new LocalVoiceInterviewService;
        $complaint = '我手臂有皮疹，反反复复快两个月了，itchy，也有一点干燥。';
        $department = (new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment'))->invoke(
            $service,
            [['role' => 'patient', 'text' => $complaint]],
            ['General Outpatient', 'Dermatology']
        );
        $answered = (new ReflectionMethod(LocalVoiceInterviewService::class, 'answeredTopics'))->invoke(
            $service,
            [['role' => 'patient', 'text' => $complaint]]
        );

        $this->assertSame('Dermatology', $department);
        $this->assertContains('onset', $answered);
        $this->assertFalse($this->valid(
            '您能回忆一下这些皮疹开始出现的时间吗？是突然出现的，还是逐渐加重的呢？',
            'zh',
            [],
            $complaint,
            $answered
        ));
    }

    public function test_denied_fever_does_not_trigger_fever_questions_in_tb_screening(): void
    {
        $service = new LocalVoiceInterviewService;
        $turns = [[
            'role' => 'patient',
            'text' => 'My TB screening test was positive last week. I do not have a cough or fever. The clinic asked me to come for an infectious disease assessment.',
            'language' => 'auto',
        ]];
        $context = ['departments' => ['General Outpatient', 'Infectious Disease'], 'medical_history' => []];

        $question = $service->respond($turns, $context, false);

        $this->assertSame('ask', $question['action']);
        $this->assertStringContainsString('night sweats', $question['question']);
        $this->assertStringContainsString('sputum test', $question['question']);
        $this->assertStringNotContainsString('temperature', $question['question']);
    }

    public function test_over_the_last_month_counts_as_an_answered_onset(): void
    {
        $service = new LocalVoiceInterviewService;
        $complaint = 'Over the last month I have been unusually thirsty.';
        $answered = (new ReflectionMethod(LocalVoiceInterviewService::class, 'answeredTopics'))->invoke(
            $service,
            [['role' => 'patient', 'text' => $complaint]]
        );

        $this->assertContains('onset', $answered);
        $this->assertFalse($this->valid('When did this problem start?', 'en', [], $complaint, $answered));
    }

    public function test_aching_knee_routes_to_orthopaedics_and_skips_known_pain_details(): void
    {
        $service = new LocalVoiceInterviewService;
        $complaint = 'My right knee has been aching for six weeks since I started running more often. It hurts more on stairs, but I can still walk.';
        $turns = [['role' => 'patient', 'text' => $complaint]];
        $department = (new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment'))->invoke(
            $service,
            $turns,
            ['General Outpatient', 'Orthopaedics']
        );
        $answered = (new ReflectionMethod(LocalVoiceInterviewService::class, 'answeredTopics'))->invoke($service, $turns);

        $this->assertSame('Orthopaedics', $department);
        $this->assertContains('character', $answered);
        $this->assertContains('triggers', $answered);
        $this->assertFalse($this->valid('Can you describe the pain – is it sharp, dull or throbbing?', 'en', [], $complaint, $answered));
        $this->assertFalse($this->valid('What makes the pain worse?', 'en', [], $complaint, $answered));
    }

    public function test_does_not_repeat_denied_severe_abdominal_pain_in_a_malay_safety_question(): void
    {
        $complaint = 'Haid saya tidak teratur selama tiga bulan. Tiada pendarahan banyak atau sakit perut yang teruk.';

        $this->assertFalse($this->valid(
            'Adakah anda mengalami sakit perut yang teruk, muntah berterusan atau pendarahan sekarang?',
            'ms',
            [],
            $complaint
        ));
    }

    public function test_malay_listed_denials_do_not_become_reported_fever(): void
    {
        $service = new LocalVoiceInterviewService;
        $patientTurns = [
            ['role' => 'patient', 'text' => 'Haid saya tidak teratur selama tiga bulan.'],
            ['role' => 'patient', 'text' => 'Tiada gejala lain seperti pening, demam atau pengsan.'],
        ];
        $reportsFever = new ReflectionMethod(LocalVoiceInterviewService::class, 'patientReportsFever');

        $this->assertFalse($reportsFever->invoke($service, $patientTurns));
        $this->assertTrue($reportsFever->invoke($service, [['role' => 'patient', 'text' => 'Tiada batuk tetapi saya demam.']]));
        $this->assertFalse($this->valid(
            'Berapakah suhu paling tinggi yang diukur?',
            'ms',
            [],
            'Haid saya tidak teratur. Tiada gejala lain seperti pening, demam atau pengsan.'
        ));
        $this->assertFalse($this->valid('Adakah anda pernah mengalami keserasian haid sebelum ini?', 'ms'));
    }

    public function test_menstrual_interview_skips_registered_age_and_unrelated_body_pain(): void
    {
        $complaint = 'Haid saya tidak teratur selama tiga bulan. Aliran darah lebih ringan daripada biasa. Tiada pendarahan banyak atau sakit perut yang teruk.';

        $this->assertFalse($this->valid('Berapakah umur anda?', 'ms', [], $complaint));
        $this->assertFalse($this->valid('Adakah anda mengalami sakit di dada, bahu atau lengan?', 'ms', [], $complaint));
        $this->assertFalse($this->valid('Adakah anda pernah mengalami kesakitan di bahagian buku lali atau lutut?', 'ms', [], $complaint));
        $this->assertFalse($this->valid('Adakah anda mengalami kesakitan di kawasan mana-mana pada badan anda?', 'ms', [], $complaint));
        $this->assertFalse($this->valid('Adakah anda mengalami gatal-gatal atau kemerahan pada kulit anda?', 'ms', [], $complaint));
        $this->assertFalse($this->valid('Apakah warna atau jumlah aliran darah anda?', 'ms', [], $complaint));
    }

    public function test_a_denied_chest_symptom_does_not_trigger_cardiac_fallback_questions(): void
    {
        $question = (new ReflectionMethod(LocalVoiceInterviewService::class, 'fallbackQuestion'))->invoke(
            new LocalVoiceInterviewService,
            'zh',
            [],
            ['我这两天流鼻涕、喉咙痛，像普通感冒。没有高烧、呼吸困难或胸痛。'],
            ['onset', 'associated']
        );

        $this->assertFalse(str_contains((string) $question, '心脏病'));
    }

    public function test_closes_a_focused_specialty_interview_after_four_answered_questions(): void
    {
        $service = new LocalVoiceInterviewService;
        $enoughHistory = new ReflectionMethod(LocalVoiceInterviewService::class, 'hasEnoughHistoryToClose');
        $patientTurns = array_fill(0, 5, ['role' => 'patient', 'text' => 'Haid saya tidak teratur selama tiga bulan.']);
        $questions = array_fill(0, 4, 'A relevant question?');

        $this->assertTrue($enoughHistory->invoke($service, $questions, $patientTurns, ['onset'], ['General Outpatient', 'Obstetrics & Gynaecology']));
        $this->assertFalse($enoughHistory->invoke($service, array_slice($questions, 0, 3), $patientTurns, ['onset'], ['General Outpatient', 'Obstetrics & Gynaecology']));
        $this->assertFalse($enoughHistory->invoke($service, $questions, $patientTurns, [], ['General Outpatient', 'Obstetrics & Gynaecology']));
    }

    public function test_does_not_close_an_unclear_general_interview_after_four_questions(): void
    {
        $service = new LocalVoiceInterviewService;
        $enoughHistory = new ReflectionMethod(LocalVoiceInterviewService::class, 'hasEnoughHistoryToClose');
        $patientTurns = array_fill(0, 5, ['role' => 'patient', 'text' => 'Saya rasa tak sedap badan sejak semalam, belum pasti apa masalahnya.']);

        $this->assertFalse($enoughHistory->invoke($service, array_fill(0, 4, 'A question?'), $patientTurns, ['onset'], ['General Outpatient', 'Obstetrics & Gynaecology']));
    }

    public function test_malay_other_symptom_question_is_not_repeated_after_a_clear_answer(): void
    {
        $service = new LocalVoiceInterviewService;
        $previous = 'Adakah keadaan ini disertai gejala fizikal yang lain?';
        $turns = [
            ['role' => 'patient', 'text' => 'Haid saya tidak teratur selama tiga bulan.'],
            ['role' => 'assistant', 'text' => $previous],
            ['role' => 'patient', 'text' => 'Tiada gejala lain seperti pening, demam atau pengsan.'],
        ];
        $answered = (new ReflectionMethod(LocalVoiceInterviewService::class, 'answeredTopics'))->invoke($service, $turns);

        $this->assertContains('associated', $answered);
        $this->assertFalse($this->valid('Bolehkah anda ceritakan lebih lanjut mengenai sebilangan simptom yang anda alami selain daripada haid yang tidak teratur ini?', 'ms', [$previous], 'Haid saya tidak teratur selama tiga bulan.', $answered));
    }

    public function test_plain_language_new_cases_route_to_the_expected_department(): void
    {
        $service = new LocalVoiceInterviewService;
        $route = new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment');
        $departments = ['General Outpatient', 'Neurology', 'Respiratory Medicine', 'Cardiology', 'Internal Medicine', 'Orthopaedics'];
        $cases = [
            ['最近两个脚趾头老是麻麻的，走路像踩棉花，差不多一个月了。两边都有。', 'Neurology'],
            ['I keep making a whistling noise when I breathe at night, and sometimes I have to stop to catch my breath. It has been a few weeks.', 'Respiratory Medicine'],
            ['我的心有时候会突然跳得很快，坐着也会这样。', 'Cardiology'],
            ['Clinic told me my blood pressure was high twice this month.', 'Internal Medicine'],
            ['I twisted my ankle stepping off the bus a few days ago.', 'Orthopaedics'],
        ];
        foreach ($cases as [$text, $expected]) {
            $this->assertSame($expected, $route->invoke($service, [['role' => 'patient', 'text' => $text]], $departments), $text);
        }
    }

    public function test_sudden_unclear_speech_in_plain_english_is_urgent(): void
    {
        $service = new LocalVoiceInterviewService;
        $urgent = new ReflectionMethod(LocalVoiceInterviewService::class, 'detectUrgentConcern');
        $this->assertSame('stroke', $urgent->invoke($service, [['role' => 'patient', 'text' => 'My dad suddenly could not speak clearly just now, about fifteen minutes ago, and one side of his face looks funny.']]));
    }

    public function test_known_mole_location_sleep_and_malay_negation_do_not_repeat(): void
    {
        $this->assertFalse($this->valid('您能告诉我这颗痣的具体位置吗？', 'zh', [], '我背上有粒痣最近好像变大了。'));
        $this->assertFalse($this->valid('Adakah anda mengalami sakit perut yang teruk atau semakin kuat sekarang?', 'ms', [], 'Saya ada keputihan. Tak ada darah, tak sakit perut teruk.'));
        $this->assertFalse($this->valid('Adakah hidung bermycin?', 'ms'));
        $answered = (new ReflectionMethod(LocalVoiceInterviewService::class, 'answeredTopics'))->invoke(new LocalVoiceInterviewService, [['role' => 'patient', 'text' => '昨晚没睡好。']]);
        $this->assertContains('sleep', $answered);
    }

    public function test_plain_language_timing_and_redundant_pain_score_are_skipped(): void
    {
        $service = new LocalVoiceInterviewService;
        $answered = (new ReflectionMethod(LocalVoiceInterviewService::class, 'answeredTopics'))->invoke($service, [['role' => 'patient', 'text' => 'Clinic told me my blood pressure was high twice this month.']]);
        $this->assertContains('onset', $answered);
        $this->assertFalse($this->valid('When did this problem start?', 'en', [], 'Clinic told me my blood pressure was high twice this month.', $answered));
        $this->assertFalse($this->valid('How much does it hurt to walk on, roughly?', 'en', ['How would you rate the pain on a scale of one to ten?'], 'I twisted my ankle.'));
        $this->assertFalse($this->valid('Can you describe the whistling noise – is it high-pitched or low-pitched?', 'en', [], 'I keep making a whistling noise when I breathe at night.'));
    }
}
