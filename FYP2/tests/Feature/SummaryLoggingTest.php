<?php

namespace Tests\Feature;

use App\Services\LocalVoiceInterviewService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SummaryLoggingTest extends TestCase
{
    public function test_only_missing_summary_fields_are_retried(): void
    {
        Http::fakeSequence()
            ->push(['message' => ['content' => json_encode([
                'action' => 'finish', 'department' => 'General Outpatient', 'department_reason' => 'Reported fever',
                'report' => ['chief_complaint' => 'Fever for 2 days.', 'history_present_illness' => 'Reported temperature 40°C.', 'preliminary_impression' => ''],
            ])]])
            ->push(['message' => ['content' => '{"preliminary_impression":"Fever of uncertain cause."}']]);

        $result = (new LocalVoiceInterviewService)->respond(
            [['role' => 'patient', 'text' => 'I have fever for 2 days, 40°C.']],
            ['departments' => ['General Outpatient']],
            true
        );
        $this->assertSame('Fever for 2 days.', $result['report']['chief_complaint']);
        $this->assertStringContainsString('40°C', $result['report']['history_present_illness']);
        $this->assertSame('Fever of uncertain cause.', $result['report']['preliminary_impression']);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => isset($request['format']['properties']['preliminary_impression'])
            && count($request['format']['properties']) === 1);
    }

    public function test_model_failure_logs_only_safe_summary_metadata(): void
    {
        Http::fake(['*' => Http::response(['error' => 'private patient content'], 503)]);
        Log::shouldReceive('info')->once()->withArgs(function ($message, $context) {
            return $message === 'Consultation summary completed'
                && $context['fallback_used'] === true
                && $context['reason'] === 'model_http_error'
                && is_int($context['elapsed_ms'])
                && ! str_contains(json_encode($context), 'private patient content')
                && ! str_contains(json_encode($context), 'fever');
        });

        $result = (new LocalVoiceInterviewService)->respond(
            [['role' => 'patient', 'text' => 'I have fever.']],
            ['departments' => ['General Outpatient']],
            true
        );
        $this->assertSame('finish', $result['action']);
    }
}
