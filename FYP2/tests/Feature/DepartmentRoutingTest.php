<?php

namespace Tests\Feature;

use App\Services\LocalVoiceInterviewService;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

class DepartmentRoutingTest extends TestCase
{
    public function test_unsupported_impression_does_not_discard_valid_history(): void
    {
        Http::fake(fn () => Http::response(['message' => ['content' => json_encode([
            'action' => 'finish', 'question' => null, 'closing_message' => 'Recorded.',
            'urgent_message' => null, 'department' => 'Orthopaedics',
            'department_reason' => 'Knee symptoms.',
            'report' => [
                'chief_complaint' => 'Left knee pain for one week.',
                'history_present_illness' => 'The patient reports left knee pain for one week, worse when climbing stairs.',
                'preliminary_impression' => 'Possible infection with fever.',
                'basis' => 'Patient report.',
            ],
        ])]]));
        $result = (new LocalVoiceInterviewService)->respond(
            [['role' => 'patient', 'text' => 'My left knee has hurt for one week, worse when climbing stairs.']],
            ['departments' => self::DEPARTMENTS],
            true
        );
        $this->assertStringContainsString('worse when climbing stairs', $result['report']['history_present_illness']);
        $this->assertStringNotContainsString('fever', $result['report']['preliminary_impression']);
    }

    public function test_ringing_in_one_ear_routes_to_ent(): void
    {
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment');
        foreach (['My right ear has been ringing', '我右耳耳鸣三周', 'Telinga kanan saya berdengung'] as $text) {
            $this->assertSame('ENT', $method->invoke(new LocalVoiceInterviewService, [['role' => 'patient', 'text' => $text]], self::DEPARTMENTS));
        }
    }

    private const DEPARTMENTS = [
        'General Outpatient', 'Gastroenterology', 'Dermatology', 'Orthopaedics', 'ENT', 'Cardiology', 'Emergency Green Zone 01',
    ];

    public function test_specific_reported_symptoms_keep_their_configured_department(): void
    {
        Http::fake(fn () => Http::response([
            'message' => ['content' => json_encode([
                'action' => 'finish',
                'question' => null,
                'closing_message' => 'Recorded.',
                'urgent_message' => null,
                'department' => 'Internal Medicine',
                'department_reason' => 'Further assessment is needed.',
                'report' => [
                    'chief_complaint' => 'Reported symptoms.',
                    'history_present_illness' => 'The patient reports symptoms requiring clinical review.',
                    'preliminary_impression' => 'Further assessment is needed.',
                    'basis' => 'Patient report.',
                ],
            ])],
        ]));

        $cases = [
            ['I get heartburn and a sour taste in my mouth after meals. It has been happening most days for about a month.', 'Gastroenterology'],
            ['I have an itchy rash on my hands. It comes and goes and has been happening for about three weeks. The skin gets dry and flaky.', 'Dermatology'],
            ['My knee hurts when I go up the stairs. It has been like this for about three weeks. I can still walk.', 'Orthopaedics'],
            ['我左耳痛了三天，听东西有点闷，像塞住一样。', 'ENT'],
        ];

        foreach ($cases as [$complaint, $expected]) {
            $result = (new LocalVoiceInterviewService)->respond(
                [['role' => 'patient', 'text' => $complaint]],
                ['departments' => self::DEPARTMENTS],
                true
            );
            $this->assertSame($expected, $result['department'], $complaint . ' ' . json_encode($result));
        }
    }

    public function test_denied_fever_does_not_trigger_a_fever_interview(): void
    {
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'patientReportsFever');
        $service = new LocalVoiceInterviewService;

        foreach ([
            'My knee hurts. There was no fall or injury, and I have not noticed swelling or fever.',
            "I haven't measured it, but I don't feel feverish.",
            '我膝盖痛，没有发烧，也没肿。',
            'Sakit lutut, tiada demam.',
        ] as $text) {
            $this->assertFalse($method->invoke($service, [['role' => 'patient', 'text' => $text]]), $text);
        }

        $this->assertTrue($method->invoke($service, [['role' => 'patient', 'text' => 'I have a fever since yesterday.']]));
        $this->assertTrue($method->invoke($service, [['role' => 'patient', 'text' => 'No fever yesterday, but I have a fever today.']]));
    }

    public function test_reported_symptom_patterns_match_available_departments(): void
    {
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment');
        $service = new LocalVoiceInterviewService;

        foreach ([
            ['I get heartburn and a sour taste in my mouth after meals. It has been happening most days for about a month.', 'Gastroenterology'],
            ['I have an itchy rash on my hands. It comes and goes and has been happening for about three weeks. The skin gets dry and flaky.', 'Dermatology'],
            ["I've had diarrhoea for about three weeks. I go three or four times a day and the stool is loose.", 'Gastroenterology'],
            ["I've been getting a dull ache in my upper tummy after meals for about two weeks.", 'Gastroenterology'],
            ['我最近两周饭后肚子痛，过一小时就好了。', 'Gastroenterology'],
            ['Saya cirit-birit selama tiga minggu.', 'Gastroenterology'],
        ] as [$complaint, $expected]) {
            $this->assertSame($expected, $method->invoke($service, [['role' => 'patient', 'text' => $complaint]], self::DEPARTMENTS), $complaint);
        }
    }

    public function test_denied_specialty_symptoms_do_not_route_to_a_specialist(): void
    {
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment');
        $service = new LocalVoiceInterviewService;

        foreach ([
            'I have no heartburn or rash.',
            "I don't have a rash or heartburn.",
            '没有反酸或皮疹。',
            'Tiada ruam.',
            'I have no diarrhoea or bloating.',
            '没有腹泻或胃痛。',
            'Tiada cirit-birit.',
        ] as $complaint) {
            $this->assertNull($method->invoke($service, [['role' => 'patient', 'text' => $complaint]], self::DEPARTMENTS), $complaint);
        }

        $this->assertSame('Gastroenterology', $method->invoke(
            $service,
            [['role' => 'patient', 'text' => 'No rash, but I have heartburn after meals.']],
            self::DEPARTMENTS
        ));
    }

    public function test_gastrointestinal_questions_are_focused_and_skip_reported_details(): void
    {
        $service = new LocalVoiceInterviewService;
        $turns = [['role' => 'patient', 'text' => "I've had diarrhoea for three weeks. No blood or fever, and I can drink normally."]];
        $result = $service->respond($turns, ['departments' => self::DEPARTMENTS], false);

        $this->assertSame('ask', $result['action']);
        $this->assertStringContainsString('abdominal pain', $result['question']);
        $this->assertStringNotContainsString('blood', $result['question']);
        $this->assertStringNotContainsString('fever', $result['question']);
        $this->assertStringNotContainsString('drink', $result['question']);

        $turns = [['role' => 'patient', 'text' => 'I keep getting bloating after meals. My stomach feels full and gassy.']];
        $result = $service->respond($turns, ['departments' => self::DEPARTMENTS], false);
        $this->assertSame('ask', $result['action']);
        $this->assertStringContainsString('abdominal pain', $result['question']);
        $this->assertStringContainsString('bowel movements', $result['question']);
        $this->assertStringNotContainsString('loud', $result['question']);
    }

    public function test_gastrointestinal_routing_respects_available_departments_and_urgent_signs(): void
    {
        $service = new LocalVoiceInterviewService;
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment');
        $turns = [['role' => 'patient', 'text' => "I've had diarrhoea for three weeks."]];
        $this->assertNull($method->invoke($service, $turns, ['General Outpatient']));

        $result = $service->respond(
            [['role' => 'patient', 'text' => 'I have sudden severe abdominal pain after eating.']],
            ['departments' => self::DEPARTMENTS],
            false
        );
        $this->assertSame('urgent', $result['action']);
        $this->assertSame('Emergency Green Zone 01', $result['department']);
    }

    public function test_urgent_symptoms_still_take_priority_over_specialty_routing(): void
    {
        $result = (new LocalVoiceInterviewService)->respond(
            [['role' => 'patient', 'text' => 'I have sudden severe abdominal pain.']],
            ['departments' => self::DEPARTMENTS],
            false
        );

        $this->assertSame('urgent', $result['action']);
        $this->assertSame('Emergency Green Zone 01', $result['department']);
    }

    public function test_focused_questions_combine_unanswered_details(): void
    {
        $service = new LocalVoiceInterviewService;
        $departments = array_merge(self::DEPARTMENTS, ['Respiratory Medicine', 'Obstetrics & Gynaecology', 'Internal Medicine']);
        $cases = [
            ['我右耳像塞住了，听东西闷闷的，已经三个星期。没有发烧、耳痛或头晕。', '听力变化', '嗡嗡响'],
            ['我膝盖上楼梯时会酸痛，差不多一个月了。还能走路，没有受伤，也没有明显肿起来。', '卡住', '发红'],
            ['Haid saya tak teratur sejak tiga bulan lepas. Tiada sakit teruk atau pendarahan banyak.', 'hamil', 'pil perancang'],
            ['I have had a wheezy sound when I breathe out for about six weeks. I breathe normally at rest and have no chest pain.', 'cough', 'fever'],
        ];

        foreach ($cases as [$complaint, $first, $second]) {
            $result = $service->respond([['role' => 'patient', 'text' => $complaint]], ['departments' => $departments], false);
            $this->assertSame('ask', $result['action'], $complaint);
            $this->assertStringContainsString($first, $result['question'], $complaint);
            $this->assertStringContainsString($second, $result['question'], $complaint);
        }
    }

    public function test_negative_respiratory_answers_do_not_erase_a_reported_wheeze(): void
    {
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'symptomDepartment');
        $service = new LocalVoiceInterviewService;
        $departments = array_merge(self::DEPARTMENTS, ['Respiratory Medicine']);
        $turns = [
            ['role' => 'patient', 'text' => 'I have had a wheezy sound when I breathe out for six weeks. I breathe normally at rest and have no chest pain.'],
            ['role' => 'patient', 'text' => 'No cough or phlegm and no fever.'],
            ['role' => 'patient', 'text' => 'I have never had asthma and have not used an inhaler.'],
        ];
        $this->assertSame('Respiratory Medicine', $method->invoke($service, $turns, $departments));
    }

    public function test_a_partial_answer_does_not_skip_the_other_focused_question(): void
    {
        $result = (new LocalVoiceInterviewService)->respond([
            ['role' => 'patient', 'text' => 'Kulit kedua-dua tangan saya gatal dan kering, ada ruam yang datang dan pergi sejak sebulan lalu. Tiada demam atau bengkak muka.'],
            ['role' => 'assistant', 'text' => 'Adakah anda baru menukar sabun, detergen atau produk kulit? Adakah ruam itu merebak atau mengeluarkan cecair?'],
            ['role' => 'patient', 'text' => 'Saya tak tukar sabun atau detergen.'],
        ], ['departments' => self::DEPARTMENTS], false);

        $this->assertSame('ask', $result['action']);
        $this->assertStringContainsString('merebak', $result['question']);
        $this->assertStringNotContainsString('sabun', $result['question']);
    }

    public function test_hand_rash_summary_keeps_the_original_complaint(): void
    {
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'groundReport');
        $report = $method->invoke(new LocalVoiceInterviewService, [
            'chief_complaint' => 'Hand rash.',
            'history_present_illness' => 'The patient has not changed soap.',
            'preliminary_impression' => 'Further evaluation is needed.',
            'basis' => '',
        ], [
            ['role' => 'patient', 'text' => 'Kulit kedua-dua tangan saya gatal dan kering, ada ruam yang datang dan pergi sejak sebulan lalu. Tiada demam atau bengkak muka.'],
            ['role' => 'patient', 'text' => 'Saya tak tukar sabun. Ruam tidak merebak dan tiada cecair.'],
        ]);

        $this->assertStringContainsString('itchy, dry skin on both hands', $report['history_present_illness']);
        $this->assertStringContainsString('rash has not spread', $report['history_present_illness']);
    }

    public function test_focused_report_keeps_reported_follow_up_details(): void
    {
        $method = new ReflectionMethod(LocalVoiceInterviewService::class, 'completeFocusedReport');
        $service = new LocalVoiceInterviewService;
        $report = ['chief_complaint' => '', 'history_present_illness' => 'Irregular periods for three months.', 'preliminary_impression' => '', 'basis' => ''];
        $result = $method->invoke($service, $report, 'Haid saya tak teratur sejak tiga bulan lepas. Saya tidak hamil dan tidak mengambil pil perancang atau ubat hormon.');
        $this->assertStringContainsString('denies pregnancy', $result['history_present_illness']);
        $this->assertStringContainsString('no use of contraceptive pills', $result['history_present_illness']);

        $report['history_present_illness'] = 'The patient describes a gradual blocked right ear.';
        $result = $method->invoke($service, $report, '我右耳像塞住了，听东西闷闷的，已经三个星期。没有发烧、耳痛或头晕。');
        $this->assertStringContainsString('three weeks', $result['history_present_illness']);
        $this->assertStringContainsString('denies fever, ear pain and dizziness', $result['history_present_illness']);
    }
}
