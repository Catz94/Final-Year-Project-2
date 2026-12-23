<?php

namespace Tests\Unit;

use App\Services\LocalVoiceInterviewService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ClinicalReportGroundingTest extends TestCase
{
    public function test_fever_fallback_handles_combined_duration_and_temperature_without_reversing_positivity(): void
    {
        $report = (new LocalVoiceInterviewService)->fallbackReport([
            ['role' => 'patient', 'text' => 'I have fever'],
            ['role' => 'assistant', 'text' => 'When did the fever begin and what was the temperature?'],
            ['role' => 'patient', 'text' => 'Two days ago at 40 degree'],
            ['role' => 'assistant', 'text' => 'Any other symptoms besides fever?'],
            ['role' => 'patient', 'text' => "I don't have"],
        ])['report'];
        $history = $report['history_present_illness'];
        $this->assertSame('Fever for 2 days.', $report['chief_complaint']);
        $this->assertStringContainsString('40°C', $history);
        $this->assertSame(1, substr_count($history, '2 days'));
        $this->assertStringNotContainsString('Two days ago', $history);
        $this->assertStringNotContainsString('presence or absence of fever', $history);
        $this->assertStringNotContainsString("I don't have", $history);
    }

    public function test_mixed_malay_english_fever_fallback_deduplicates_duration(): void
    {
        $report = (new LocalVoiceInterviewService)->fallbackReport([
            ['role' => 'patient', 'text' => 'Kita mempunyai Fever'],
            ['role' => 'assistant', 'text' => 'When did it start and what was the temperature?'],
            ['role' => 'patient', 'text' => '2 hari lalu, 40°C'],
            ['role' => 'assistant', 'text' => 'Any other symptoms?'],
            ['role' => 'patient', 'text' => "I don't have any signal."],
        ])['report'];
        $this->assertSame('Fever for 2 days.', $report['chief_complaint']);
        $this->assertStringContainsString('40°C', $report['history_present_illness']);
        $this->assertSame(1, substr_count($report['history_present_illness'], '2 days'));
        $this->assertStringNotContainsString('hari', $report['history_present_illness']);
        $this->assertStringNotContainsString('presence or absence of fever', $report['history_present_illness']);
    }

    public function test_model_json_with_literal_newline_in_string_is_recovered(): void
    {
        $service = new LocalVoiceInterviewService;
        $decode = new ReflectionMethod($service, 'decodeModelResponse');
        $raw = '{"action":"finish","report":{"history_present_illness":"Fever' . "\n" . 'for two days."}}';
        $decoded = $decode->invoke($service, $raw);
        $this->assertSame("Fever\nfor two days.", $decoded['report']['history_present_illness']);
        $this->assertNull($decode->invoke($service, '{"action": broken}'));
    }

    public function test_fever_fallback_does_not_copy_questions_into_history(): void
    {
        $report = (new LocalVoiceInterviewService)->fallbackReport([
            ['role' => 'patient', 'text' => 'I have fever.'],
            ['role' => 'assistant', 'text' => 'When did it start?'],
            ['role' => 'patient', 'text' => 'two days ago'],
            ['role' => 'assistant', 'text' => 'What is your current temperature?'],
            ['role' => 'patient', 'text' => '40°C'],
            ['role' => 'assistant', 'text' => 'Are you having persistent vomiting, severe abdominal pain, bleeding, or unusual drowsiness now?'],
            ['role' => 'patient', 'text' => "don't have"],
        ])['report'];

        $this->assertStringContainsString('2 days', $report['history_present_illness']);
        $this->assertStringContainsString('40°C', $report['history_present_illness']);
        $this->assertStringContainsString('denied the warning symptoms', $report['history_present_illness']);
        $this->assertStringNotContainsString('Asked:', $report['history_present_illness']);
        $this->assertStringNotContainsString('Patient-reported details', $report['history_present_illness']);
    }

    public function test_separately_answered_fever_duration_and_temperature_are_preserved(): void
    {
        $turns = [
            ['role' => 'patient', 'text' => 'I have fever.'],
            ['role' => 'assistant', 'text' => 'When did it start?'],
            ['role' => 'patient', 'text' => '2 day'],
            ['role' => 'assistant', 'text' => 'What was the highest temperature?'],
            ['role' => 'patient', 'text' => '40degree'],
            ['role' => 'assistant', 'text' => 'Any other symptoms?'],
            ['role' => 'patient', 'text' => "Don't have"],
        ];
        $report = $this->groundWithReport($turns, [
            'chief_complaint' => 'Fever', 'history_present_illness' => 'Fever. No other symptoms reported.',
            'preliminary_impression' => 'Fever', 'basis' => 'Patient report',
        ]);
        $this->assertSame('Fever for 2 days.', $report['chief_complaint']);
        $this->assertStringContainsString('2 days', $report['history_present_illness']);
        $this->assertStringContainsString('40°C', $report['history_present_illness']);
    }

    public function test_fever_fallback_interprets_short_answers_in_question_context(): void
    {
        $report = (new LocalVoiceInterviewService)->fallbackReport([
            ['role' => 'patient', 'text' => 'i have fever'],
            ['role' => 'assistant', 'text' => 'When did the fever begin, and what was the highest temperature measured?'],
            ['role' => 'patient', 'text' => 'two day ago, 40degree'],
            ['role' => 'assistant', 'text' => 'Besides the fever, what other symptoms do you have, such as abdominal pain, persistent vomiting, bleeding, or unusual drowsiness?'],
            ['role' => 'patient', 'text' => 'dont have'],
        ])['report'];

        $this->assertSame('Fever for 2 days.', $report['chief_complaint']);
        $this->assertSame('The patient reports fever for 2 days. Reported temperature: 40°C. No other symptoms were reported.', $report['history_present_illness']);
        $this->assertStringNotContainsString('|', $report['preliminary_impression']);
    }

    public function test_gastrointestinal_history_preserves_explicit_warning_sign_denials(): void
    {
        $report = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'I have upper stomach pain after meals. No vomiting or fever.']],
            ['chief_complaint' => 'Upper stomach pain.', 'history_present_illness' => 'Pain after meals.',
                'preliminary_impression' => 'Uncertain', 'basis' => 'Patient report']
        );

        $this->assertStringContainsString('reports no vomiting', $report['history_present_illness']);
        $this->assertStringContainsString('reports no fever', $report['history_present_illness']);

        $contradictory = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'I have upper stomach pain after meals. No fever yesterday, but I have fever today.']],
            ['chief_complaint' => 'Upper stomach pain.', 'history_present_illness' => 'Fever today.',
                'preliminary_impression' => 'Uncertain', 'basis' => 'Patient report']
        );
        $this->assertStringNotContainsString('reports no fever', $contradictory['history_present_illness']);
    }

    private function ground(array $turns, string $history): array
    {
        return (new ReflectionMethod(LocalVoiceInterviewService::class, 'groundReport'))->invoke(
            new LocalVoiceInterviewService,
            ['chief_complaint' => 'Rectal pain', 'history_present_illness' => $history,
                'preliminary_impression' => 'Further clinical evaluation is needed.', 'basis' => 'Patient report'],
            $turns
        );
    }

    public function test_unknown_findings_survive_a_later_broad_denial(): void
    {
        $turns = [
            ['role' => 'patient', 'text' => '我感觉屁股有痔疮，很痛'],
            ['role' => 'patient', 'text' => '刺痛，通了快一个礼拜了，碰到就疼'],
            ['role' => 'patient', 'text' => '可能坐在马桶时间太久了'],
            ['role' => 'assistant', 'text' => '有没有红肿、出血或瘙痒？'],
            ['role' => 'patient', 'text' => '不清楚，不过很痛'],
            ['role' => 'assistant', 'text' => '有没有其他身体症状？'],
            ['role' => 'patient', 'text' => '没有'],
            ['role' => 'patient', 'text' => '要坐就痛'],
        ];
        $report = $this->ground($turns, 'Rectal pain lasting one week, with no associated symptoms. Minimal bleeding.');
        $this->assertStringNotContainsString('Minimal bleeding', $report['history_present_illness']);
        $this->assertStringNotContainsString('no associated symptoms', $report['history_present_illness']);
        foreach (['sharp', 'Touch', 'Sitting', 'one week', 'bleeding, swelling, itching', 'not established'] as $fact) {
            $this->assertStringContainsString($fact, $report['history_present_illness']);
        }
        $this->assertStringContainsString('unconfirmed?', $report['preliminary_impression']);
        $this->assertSame($report, $this->groundWithReport($turns, $report));
    }

    private function groundWithReport(array $turns, array $report): array
    {
        return (new ReflectionMethod(LocalVoiceInterviewService::class, 'groundReport'))->invoke(
            new LocalVoiceInterviewService, $report, $turns
        );
    }

    public function test_a_later_explicit_answer_resolves_the_unknown_finding(): void
    {
        $turns = [
            ['role' => 'assistant', 'text' => 'Any bleeding?'],
            ['role' => 'patient', 'text' => 'Not sure'],
            ['role' => 'patient', 'text' => 'I checked and there is no bleeding.'],
        ];
        $report = $this->ground($turns, 'No bleeding.');
        $this->assertSame('No bleeding.', $report['history_present_illness']);
    }

    public function test_an_unrelated_primary_symptom_is_preserved(): void
    {
        $turns = [
            ['role' => 'patient', 'text' => 'I have abdominal pain.'],
            ['role' => 'assistant', 'text' => 'Have you had bleeding?'],
            ['role' => 'patient', 'text' => 'I do not know'],
        ];
        $report = $this->ground($turns, 'Abdominal pain, with minimal bleeding.');
        $this->assertStringContainsString('Abdominal pain', $report['history_present_illness']);
        $this->assertStringNotContainsString('minimal bleeding', $report['history_present_illness']);
    }

    public function test_malay_two_week_delay_is_not_rewritten_as_two_week_cycles(): void
    {
        $report = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'Haid saya tidak teratur selama tiga bulan. Kadang-kadang lewat dua minggu dan aliran darah lebih ringan.']],
            ['chief_complaint' => 'Irregular menstrual cycles ranging from two weeks apart.',
                'history_present_illness' => 'Periods sometimes occurring two weeks apart with lighter flow.',
                'preliminary_impression' => 'Uncertain', 'basis' => 'Patient report']
        );

        $this->assertStringNotContainsString('two weeks apart', implode(' ', $report));
        $this->assertStringContainsString('delayed by about two weeks', $report['history_present_illness']);
        $this->assertStringContainsString('cause remains undetermined', $report['preliminary_impression']);

        $secondWording = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'Haid saya tidak teratur. Kadang-kadang lewat dua minggu. Tiada pening.']],
            ['chief_complaint' => 'Periods occurring every two weeks.',
                'history_present_illness' => 'Periods occurring every two weeks. The patient denies headaches.',
                'preliminary_impression' => 'Unclear', 'basis' => 'Patient report']
        );
        $this->assertStringContainsString('delayed by about two weeks', $secondWording['chief_complaint']);
        $this->assertStringNotContainsString('every two weeks', implode(' ', $secondWording));
        $this->assertStringContainsString('denies dizziness', $secondWording['history_present_illness']);
    }

    public function test_malay_fainting_denial_is_not_rewritten_as_heat_exhaustion(): void
    {
        $report = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'Tiada gejala lain seperti pening, demam atau pengsan.']],
            ['chief_complaint' => 'Irregular menses.',
                'history_present_illness' => 'The patient denies fever, dizziness, or heat exhaustion.',
                'preliminary_impression' => 'Unclear', 'basis' => 'Patient report']
        );

        $this->assertStringContainsString('fainting', $report['history_present_illness']);
        $this->assertStringNotContainsString('heat exhaustion', $report['history_present_illness']);
    }

    public function test_cardiac_and_gynaecology_reports_do_not_invent_denied_facts(): void
    {
        $heart = $this->groundWithReport(
            [['role' => 'patient', 'text' => '我的心有时候会突然跳得很快，坐着也会这样。没有胸痛。']],
            ['chief_complaint' => 'Rapid heart rate and relief of symptoms upon sitting down.',
                'history_present_illness' => 'Rapid heart rate and relief of symptoms upon sitting down.',
                'preliminary_impression' => 'Assessment for risk of Acute Coronary Syndrome (ACS) is warranted.', 'basis' => 'Patient report']
        );
        $this->assertStringNotContainsString('relief of symptoms', implode(' ', $heart));
        $this->assertStringNotContainsString('Acute Coronary Syndrome', implode(' ', $heart));

        $gyn = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'Saya ada keputihan. Tak ada darah, tak sakit perut teruk.']],
            ['chief_complaint' => 'Vaginal discharge.',
                'history_present_illness' => 'There is no blood loss, severe abdominal pain, or nausea/vomiting.',
                'preliminary_impression' => 'Unclear', 'basis' => 'Patient report']
        );
        $this->assertStringNotContainsString('nausea/vomiting', $gyn['history_present_illness']);
    }

    public function test_plain_language_reports_keep_the_patient_timeline_without_model_artifacts(): void
    {
        $cardiac = $this->groundWithReport(
            [['role' => 'patient', 'text' => '我的心有时候会突然跳得很快，坐着也会这样，最近两个星期发生好几次。每次大概几分钟。没有胸痛，也没有晕倒。']],
            ['chief_complaint' => 'Sitting improves the sensation.', 'history_present_illness' => 'The patient was asked how long it lasts.', 'preliminary_impression' => 'Unclear', 'basis' => 'Patient report']
        );
        $this->assertStringContainsString('even while sitting', $cardiac['history_present_illness']);
        $this->assertStringContainsString('a few minutes', $cardiac['history_present_illness']);
        $this->assertStringNotContainsString('improves', implode(' ', $cardiac));

        $pressure = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'Clinic told me my blood pressure was high twice this month. I forgot the numbers. I am not taking medicine for it yet. No headache, chest pain or trouble breathing.']],
            ['chief_complaint' => 'Patient-reported concern (automated summary unavailable).', 'history_present_illness' => 'Patient-reported details.', 'preliminary_impression' => '? Elevated blood pressure.” , “basis”: ', 'basis' => 'Patient report']
        );
        $this->assertStringContainsString('twice this month', $pressure['history_present_illness']);
        $this->assertStringNotContainsString('basis', $pressure['preliminary_impression']);
    }

    public function test_malay_discharge_report_remains_english_when_model_translation_fails(): void
    {
        $report = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'Saya ada keputihan banyak sikit minggu ini, rasa gatal juga. Baru dalam seminggu. Tak ada darah, tak sakit perut teruk. Bau dia lain sikit, warna putih. Belum makan ubat apa-apa.']],
            ['chief_complaint' => 'Patient described a concern in another language.',
                'history_present_illness' => 'The interview details could not be translated into English.',
                'preliminary_impression' => 'Unable to generate an English preliminary impression?', 'basis' => 'Patient report']
        );
        $this->assertStringContainsString('vaginal discharge with itching', $report['chief_complaint']);
        $this->assertStringContainsString('one week', $report['history_present_illness']);
        $this->assertStringContainsString('denies severe abdominal pain', $report['history_present_illness']);
        $this->assertStringNotContainsString('could not be translated', implode(' ', $report));
    }

    public function test_runny_nose_and_known_diabetes_survive_report_grounding(): void
    {
        $cold = $this->groundWithReport(
            [['role' => 'patient', 'text' => '我这两天流鼻涕、喉咙痛，像感冒。']],
            ['chief_complaint' => 'Nasal congestion and sore throat.',
                'history_present_illness' => 'Nasal congestion for two days.',
                'preliminary_impression' => 'Unable to determine a preliminary impression?', 'basis' => 'Patient report']
        );
        $this->assertStringContainsString('runny nose', $cold['history_present_illness']);
        $this->assertStringNotContainsString('nasal congestion', strtolower(implode(' ', $cold)));

        $diabetes = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'I was diagnosed with type 2 diabetes last year. Over the last month I have been unusually thirsty.']],
            ['chief_complaint' => 'Increased thirst.',
                'history_present_illness' => 'Increased thirst for one month.',
                'preliminary_impression' => 'Unclear', 'basis' => 'Patient report']
        );
        $this->assertStringContainsString('prior diagnosis of type 2 diabetes', $diabetes['history_present_illness']);
        $this->assertStringContainsString('Reported symptoms: Increased thirst', $diabetes['preliminary_impression']);
    }

    public function test_report_cannot_reverse_a_patient_reported_writing_effect(): void
    {
        $report = $this->groundWithReport(
            [['role' => 'patient', 'text' => '拿杯子和写字有点受影响，睡眠正常，仍能上班。']],
            ['chief_complaint' => 'Hand tremor.',
                'history_present_illness' => 'The hand tremors do not significantly impact their ability to write or cause sleep disturbance. They can work.',
                'preliminary_impression' => 'Uncertain', 'basis' => 'Patient report']
        );

        $this->assertStringNotContainsString('do not significantly impact', $report['history_present_illness']);
        $this->assertStringContainsString('Writing is somewhat affected', $report['history_present_illness']);
    }

    public function test_pedih_ulu_hati_is_recorded_as_heartburn_not_unspecified_abdominal_pain(): void
    {
        $report = $this->groundWithReport(
            [['role' => 'patient', 'text' => 'Saya rasa pedih ulu hati selepas makan selama dua bulan.']],
            ['chief_complaint' => 'Persistent upper abdominal pain after eating.',
                'history_present_illness' => 'Upper abdominal pain after meals for two months.',
                'preliminary_impression' => 'Unclear', 'basis' => 'Patient report']
        );

        $this->assertStringContainsString('heartburn', $report['chief_complaint']);
        $this->assertStringNotContainsString('upper abdominal pain', strtolower(implode(' ', $report)));
    }

    public function test_short_denial_supports_only_a_negative_reported_finding(): void
    {
        $turns = [
            ['role' => 'patient', 'text' => 'My knee hurts.'],
            ['role' => 'assistant', 'text' => 'Have you had a fever?'],
            ['role' => 'patient', 'text' => 'No'],
        ];
        $patients = array_values(array_filter($turns, fn ($turn) => $turn['role'] === 'patient'));
        $method = new \ReflectionMethod(LocalVoiceInterviewService::class, 'reportContainsUnsupportedRedFlags');
        $service = new LocalVoiceInterviewService;
        $this->assertFalse($method->invoke($service, ['history_present_illness' => 'The patient denies fever.'], $patients, $turns));
        $this->assertTrue($method->invoke($service, ['history_present_illness' => 'The patient has fever.'], $patients, $turns));
    }

    public function test_knee_fallback_preserves_short_answers(): void
    {
        $report = (new LocalVoiceInterviewService)->fallbackReport([
            ['role' => 'patient', 'text' => 'My knee hurts'],
            ['role' => 'assistant', 'text' => 'Does the knee lock or give way? Is the knee hot or red, or have you had a fever?'],
            ['role' => 'patient', 'text' => 'No to all'],
            ['role' => 'assistant', 'text' => 'How long has your knee been hurting?'],
            ['role' => 'patient', 'text' => 'One week, left knee'],
        ])['report'];
        $this->assertSame('Left knee pain for 1 week.', $report['chief_complaint']);
        $this->assertStringContainsString('denied the knee warning symptoms asked about', $report['history_present_illness']);
    }

    public function test_abdominal_pain_fallback_preserves_duration_and_location(): void
    {
        $report = (new LocalVoiceInterviewService)->fallbackReport([
            ['role' => 'patient', 'text' => 'I have stomach ache'],
            ['role' => 'assistant', 'text' => 'When did it start and where does it hurt?'],
            ['role' => 'patient', 'text' => 'Two days ago, upper stomach'],
            ['role' => 'assistant', 'text' => 'Any vomiting or blood in your stool?'],
            ['role' => 'patient', 'text' => "Don't have"],
        ])['report'];
        $this->assertSame('Abdominal pain for 2 days.', $report['chief_complaint']);
        $this->assertStringContainsString('upper abdomen', $report['history_present_illness']);
        $this->assertStringContainsString('answered no', $report['history_present_illness']);
        $this->assertStringNotContainsString('Patient-reported details', $report['history_present_illness']);
    }

    public function test_urgent_stroke_draft_retains_reported_side_and_onset(): void
    {
        $result = (new LocalVoiceInterviewService)->respond(
            [['role' => 'patient', 'text' => '我今天突然右侧手臂无力，说话也变得不清楚，大约20分钟前开始，现在还这样。', 'language' => 'auto']],
            ['departments' => ['General Outpatient', 'Emergency Green Zone 01']],
            false
        );

        $this->assertSame('urgent', $result['action']);
        $this->assertStringContainsString('right arm', $result['report']['history_present_illness']);
        $this->assertStringContainsString('20 minutes', $result['report']['history_present_illness']);
    }
}
