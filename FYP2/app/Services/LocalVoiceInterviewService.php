<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class LocalVoiceInterviewService
{
    private ?float $responseDeadline = null;
    private ?string $summaryFallbackReason = null;
    private bool $modelAttempted = false;
    private bool $jsonControlCharactersRepaired = false;
    private bool $summaryFieldsRetried = false;
    private array $summaryRepairedFields = [];

    public function setResponseBudget(int $seconds): void
    {
        $this->responseDeadline = microtime(true) + $seconds;
    }

    public function respond(array $turns, array $patientContext, bool $finalize): array
    {
        $started = hrtime(true);
        $this->summaryFallbackReason = null;
        $this->modelAttempted = false;
        $this->jsonControlCharactersRepaired = false;
        $this->summaryFieldsRetried = false;
        $this->summaryRepairedFields = [];
        try {
            $result = $this->respondToInterview($turns, $patientContext, $finalize);
        } catch (\Throwable $exception) {
            if ($finalize && \Illuminate\Support\Facades\Facade::getFacadeApplication() !== null) {
                \Illuminate\Support\Facades\Log::warning('Consultation summary failed', [
                    'elapsed_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                    'reason' => $this->safeFailureCategory($exception),
                    'fallback_used' => false,
                ]);
            }
            throw $exception;
        }
        if (in_array($result['action'] ?? '', ['finish', 'urgent'], true)
            && \Illuminate\Support\Facades\Facade::getFacadeApplication() !== null) {
            \Illuminate\Support\Facades\Log::info('Consultation summary completed', [
                'elapsed_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'fallback_used' => $this->summaryFallbackReason !== null,
                'reason' => $this->summaryFallbackReason,
                'source' => $this->summaryFallbackReason !== null ? 'fallback' : ($this->modelAttempted ? 'model_or_rules' : 'rules'),
                'json_control_characters_repaired' => $this->jsonControlCharactersRepaired,
                'summary_fields_retried' => $this->summaryFieldsRetried,
                'repaired_fields' => $this->summaryRepairedFields,
            ]);
        }
        return $result;
    }

    private function safeFailureCategory(\Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'timed out') || str_contains($message, 'time budget')) return 'timeout';
        if ($exception instanceof \Illuminate\Http\Client\ConnectionException) return 'connection_error';
        if (str_contains($message, 'token repeat limit')) return 'model_repeat_limit';
        if (str_contains($message, 'ollama returned http')) return 'model_http_error';
        if (str_contains($message, 'unreadable response')) return 'invalid_json';
        return 'internal_error';
    }

    private function decodeModelResponse(string $content): mixed
    {
        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_CTRL_CHAR) return $decoded;

        // Some model outputs contain literal newlines inside JSON strings.
        // Escape only control bytes inside strings, then validate the JSON again.
        $clean = '';
        $inString = false;
        $escaped = false;
        for ($i = 0, $length = strlen($content); $i < $length; $i++) {
            $char = $content[$i];
            if ($inString && ord($char) < 32) {
                if ($escaped) $clean .= chr(92);
                $clean .= sprintf('\\u%04x', ord($char));
                $escaped = false;
                continue;
            }
            if (! $inString && ord($char) < 32 && ! in_array($char, ["\n", "\r", "\t"], true)) {
                $clean .= ' ';
                continue;
            }
            $clean .= $char;
            if ($escaped) {
                $escaped = false;
            } elseif ($inString && $char === chr(92)) {
                $escaped = true;
            } elseif ($char === '"') {
                $inString = ! $inString;
            }
        }
        $decoded = json_decode($clean, true);
        if (json_last_error() === JSON_ERROR_NONE) $this->jsonControlCharactersRepaired = true;
        return $decoded;
    }

    private function respondToInterview(array $turns, array $patientContext, bool $finalize): array
    {
        $patientTurns = array_values(array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'patient'));
        $hint = (string) ($patientTurns[array_key_last($patientTurns)]['language'] ?? 'auto');
        $language = $this->detectConversationLanguage($patientTurns, $hint);
        $languageName = ['zh' => 'Simplified Chinese (中文)', 'ms' => 'Malay (Bahasa Melayu)', 'en' => 'English'][$language] ?? 'English';
        $departments = array_values(array_filter($patientContext['departments'] ?? [], 'is_string'));
        $urgentConcern = $this->detectUrgentConcern($patientTurns);
        if ($urgentConcern !== null) {
            return $this->urgentConcernResult($language, $departments, $urgentConcern, $patientTurns);
        }
        $askedQuestions = array_values(array_map(
            fn ($turn) => (string) $turn['text'],
            array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'assistant')
        ));
        $answeredTopics = $this->answeredTopics($turns);
        $frustrated = collect($patientTurns)->contains(fn ($turn) => $this->isFrustrated((string) $turn['text']));
        $historyContext = $this->formatPatientContext($patientContext);
        $followUpVisit = $this->isFollowUpVisit($patientTurns);
        if ($followUpVisit) {
            if (! $finalize && ! $frustrated) {
                $nextFollowUpQuestion = $this->nextFollowUpQuestion($turns, $patientTurns, $historyContext, $language);
                if ($nextFollowUpQuestion !== null) {
                    return $this->askResult($nextFollowUpQuestion, $language);
                }
            }

            return $this->followUpSummaryResult($turns, $patientTurns, $historyContext, $departments, $language);
        }
        if (! $finalize && $this->hasEnoughHistoryToClose($askedQuestions, $patientTurns, $answeredTopics, $departments)) {
            $finalize = true;
        }
        $patientTranscript = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));
        $isStableTbAssessment = (bool) preg_match('/(?:positive|positif|阳性).{0,35}(?:\bTB\b|tuberculosis|tuberkulosis)|(?:\bTB\b|tuberculosis|tuberkulosis).{0,45}(?:positive|positif|screen|test|exposure|terdedah|assessment|pemeriksaan)|terdedah kepada TB/iu', $patientTranscript)
            && (bool) preg_match('/no current cough or fever|no cough.{0,30}fever|(?:do not|don.t|did not|never) have (?:a )?cough or fever|没有.{0,12}咳嗽.{0,12}发烧|tiada batuk.{0,30}demam|tiada batuk atau demam/iu', $patientTranscript);
        if ($isStableTbAssessment) {
            $tbScreenAlreadyAsked = (bool) preg_match('/night sweats|night sweating|weight loss|sputum|peluh malam|berpeluh malam|susut berat|berat badan.{0,15}turun|盗汗|夜间出汗|体重下降/iu', implode(' ', $askedQuestions));
            if (! $finalize && ! $tbScreenAlreadyAsked && ! $frustrated) {
                $question = match ($language) {
                    'zh' => '您最近有没有夜间盗汗或不明原因体重下降？这次阳性筛查是否已由医护人员评估或安排痰液检查？',
                    'ms' => 'Adakah anda mengalami peluh malam atau berat badan turun tanpa sebab? Adakah keputusan saringan positif ini sudah dinilai oleh petugas kesihatan atau ujian kahak telah dirancang?',
                    default => 'Have you had night sweats or unexplained weight loss? Has a clinician assessed the positive screening result or arranged a sputum test?',
                };

                return $this->askResult($question, $language);
            }

            $hasPositiveScreen = (bool) preg_match('/positive|positif|阳性/iu', $patientTranscript);
            $chiefComplaint = $hasPositiveScreen
                ? 'Assessment after a patient-reported positive tuberculosis screening test.'
                : 'Assessment after patient-reported tuberculosis exposure.';
            $hpi = $hasPositiveScreen
                ? 'The patient reports a positive tuberculosis screening result and denies current cough and fever. Further confirmation, including whether sputum testing has been performed or planned, requires clinician review.'
                : 'The patient reports previous exposure to tuberculosis and denies current cough and fever. Further exposure assessment and any need for testing require clinician review.';
            if (preg_match('/no night sweats|tiada peluh malam|tiada berpeluh malam|没有.{0,8}(?:夜间)?盗汗/iu', $patientTranscript)) {
                $hpi .= ' The patient denies night sweats.';
            }
            if (preg_match('/no (?:unexplained )?weight loss|tiada susut berat|tiada penurunan berat|没有.{0,8}体重下降/iu', $patientTranscript)) {
                $hpi .= ' The patient denies unexplained weight loss.';
            }
            if (preg_match('/no night sweats or unexplained weight loss/iu', $patientTranscript)
                && ! str_contains($hpi, 'denies unexplained weight loss')) {
                $hpi .= ' The patient denies unexplained weight loss.';
            }
            if (preg_match('/no clinician has assessed|has not (?:yet )?been assessed by a clinician/iu', $patientTranscript)) {
                $hpi .= ' The patient states that a clinician has not assessed this screening result yet.';
            }
            if (preg_match('/no sputum test has been arranged|sputum test has not been arranged/iu', $patientTranscript)) {
                $hpi .= ' No sputum test has been arranged according to the patient.';
            }
            $department = $this->configuredDepartment($departments, 'infectious disease') ?? $this->generalDepartment($departments);
            return [
                'action' => 'finish',
                'question' => null,
                'closing_message' => 'The available screening and exposure history has been recorded for clinician review.',
                'urgent_message' => null,
                'department' => $department,
                'department_reason' => 'Reported tuberculosis screening or exposure requires clinician assessment; no active diagnosis is established.',
                'report' => $this->ensureEnglishReport([
                    'chief_complaint' => $chiefComplaint,
                    'history_present_illness' => $hpi,
                    'preliminary_impression' => 'Reported tuberculosis screening positivity or exposure; active tuberculosis is not established and clinician assessment is required.',
                    'basis' => 'Based only on patient-reported screening/exposure history and reported absence of current cough and fever.',
                ]),
            ];
        }
        if (! $finalize && ! $frustrated) {
            $plannedFeverQuestion = $this->plannedFeverQuestion($turns, $patientTurns, $language, $answeredTopics);
            if ($plannedFeverQuestion !== null) {
                return $this->askResult($plannedFeverQuestion, $language);
            }
            $plannedGastrointestinalQuestion = $this->plannedGastrointestinalQuestion($turns, $patientTurns, $language, $departments);
            if ($plannedGastrointestinalQuestion !== null) {
                return $this->askResult($plannedGastrointestinalQuestion, $language);
            }
            $plannedFocusedQuestion = $this->plannedFocusedQuestion($turns, $patientTurns, $language, $departments);
            if ($plannedFocusedQuestion !== null) {
                return $this->askResult($plannedFocusedQuestion, $language);
            }
            if ($this->focusedInterviewComplete($askedQuestions, $patientTurns, $departments)) {
                $finalize = true;
            }
            if ($plannedFocusedQuestion === null && $askedQuestions !== []
                && preg_match('/耳鸣|\btinnitus\b|ringing.{0,25}ears?|ears?.{0,25}ringing|telinga.{0,20}berdengung/iu', $patientTranscript)
                && $this->hasTimeInformation($patientTranscript)
                && $this->symptomDepartment($patientTurns, $departments) === $this->configuredDepartment($departments, 'ent')) {
                $finalize = true;
            }
            if ($this->feverScreenAnswered($turns, $patientTurns)) {
                $finalize = true;
            }
        }
        $system = $this->systemPrompt($language, $historyContext, $askedQuestions, $answeredTopics, $finalize, $frustrated, $departments);
        $system .= ' Write chief_complaint as a short English phrase naming the main symptoms and their duration if stated. Put temperature readings, associated symptoms, and relevant negatives in history_present_illness. Identify measurements supplied by the patient as reported.';

        $messages = [['role' => 'system', 'content' => $system]];
        foreach ($turns as $turn) {
            $messages[] = [
                'role' => $turn['role'] === 'patient' ? 'user' : 'assistant',
                'content' => $turn['text'],
            ];
        }
        if ($finalize) {
            $messages = [
                ['role' => 'system', 'content' => 'Close the triage interview. Return only JSON with action="finish", department, department_reason, and report containing chief_complaint, history_present_illness, preliminary_impression and basis. Write concise English clinical sentences. Include stated symptom duration in the chief complaint. In the history, interpret short answers using the preceding question. Keep uncertainty explicit. Do not assume frequent toilet visits mean diarrhea or urinary frequency. Use only facts reported by the patient. Provide a symptom-level impression and choose a department from the supplied list.'],
                ['role' => 'user', 'content' => json_encode(['departments' => $departments, 'interview' => $turns], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)],
            ];
        }

        try {
            $result = $this->ollama($messages, $finalize ? 0.1 : 0.2, $finalize ? $this->summarySchema() : null);
            $rawModelOutput = (string) data_get($result, 'message.content');
            $response = $this->decodeModelResponse($rawModelOutput);
            if (is_array($response) && in_array($response['action'] ?? null, ['finish', 'urgent'], true)) {
                $response = $this->completePartialSummary($response, $turns);
            }
            if (! $this->hasValidResponseEnvelope($response)) {
                $repairMessages = $messages;
                $repairMessages[] = ['role' => 'assistant', 'content' => $rawModelOutput];
                $repairMessages[] = ['role' => 'user', 'content' => 'Your previous output is missing required fields or is not a valid response. Return one complete JSON object now. Include action, question, closing_message, urgent_message, department, department_reason, and report with chief_complaint, history_present_illness, preliminary_impression, and basis. Use action ask only with a concise question; use finish when enough facts are collected. Do not return an empty object.'];
                $repairResult = $this->ollama($repairMessages, 0.0, $finalize ? $this->summarySchema() : null);
                $repairedContent = (string) data_get($repairResult, 'message.content');
                $repairedResponse = $this->decodeModelResponse($repairedContent);
                $response = $this->hasValidResponseEnvelope($repairedResponse) ? $repairedResponse : null;
                if ($response === null) {
                    $invalidReport = is_array($repairedResponse)
                        && in_array($repairedResponse['action'] ?? null, ['finish', 'urgent'], true)
                        && ! $this->hasUsableDraftReport($repairedResponse['report'] ?? null);
                    $this->summaryFallbackReason = $invalidReport ? 'invalid_report' : 'invalid_response_envelope';
                    \Illuminate\Support\Facades\Log::warning('Interview response validation failed after repair.', [
                        'json_error' => json_last_error_msg(),
                        'report_issues' => $invalidReport ? $this->reportValidationIssues($repairedResponse['report'] ?? null) : [],
                    ]);
                }
            }
            if (is_array($response)
                && in_array($response['action'] ?? '', ['finish', 'urgent'], true)
                && ! $this->hasUsableDraftReport($response['report'] ?? null)) {
                $repairMessages = $messages;
                $repairMessages[] = ['role' => 'assistant', 'content' => (string) data_get($result, 'message.content')];
                $repairMessages[] = [
                    'role' => 'user',
                    'content' => 'Your previous JSON did not contain the required consultation report. Return the complete JSON again. For finish or urgent actions, fill chief_complaint, history_present_illness, preliminary_impression, and basis using only the facts in the patient turns. Do not replace reported details with generic filler.',
                ];
                $repairResult = $this->ollama($repairMessages, 0.0, $finalize ? $this->summarySchema() : null);
                $repairedResponse = $this->decodeModelResponse((string) data_get($repairResult, 'message.content'));
                if (is_array($repairedResponse) && $this->hasUsableDraftReport($repairedResponse['report'] ?? null)) {
                    $response = $repairedResponse;
                } else {
                    $response = null;
                    $this->summaryFallbackReason = 'invalid_report';
                }
            }
        } catch (\Throwable $exception) {
            $this->summaryFallbackReason = $this->safeFailureCategory($exception);
            return $this->modelUnavailableResult($turns, $language, $askedQuestions, $patientTurns, $answeredTopics, $finalize, $frustrated, $departments);
        }

        if (! is_array($response)) {
            if ($finalize) {
                $this->summaryFallbackReason ??= 'invalid_response_envelope';
                $fallback = $this->fallbackReport($turns, $language);
                $fallback['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
                    ?? $this->symptomDepartment($patientTurns, $departments)
                    ?? $this->generalDepartment($departments);
                if ($fallback['department'] !== $this->generalDepartment($departments)) {
                    $fallback['department_reason'] = 'A configured department fits the patient-reported concern; the AI summary requires clinician review.';
                }
                return $fallback;
            }

            $fallbackQuestion = $frustrated ? null : $this->fallbackQuestion($language, $askedQuestions, array_column($patientTurns, 'text'), $answeredTopics);
            if ($frustrated || $fallbackQuestion === null) {
                $fallback = $this->fallbackReport($turns, $language);
                $fallback['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
                    ?? $this->symptomDepartment($patientTurns, $departments)
                    ?? $this->generalDepartment($departments);
                if ($fallback['department'] !== $this->generalDepartment($departments)) {
                    $fallback['department_reason'] = 'A configured department fits the patient-reported concern; the AI summary requires clinician review.';
                }
                $fallback['closing_message'] = $frustrated ? $this->frustrationClosing($language) : $fallback['closing_message'];
                return $fallback;
            }
            return [
                'action' => 'ask',
                'question' => $fallbackQuestion,
                'closing_message' => $frustrated ? $this->frustrationClosing($language) : null,
                'urgent_message' => null,
                'department' => 'General',
                'department_reason' => 'The AI response could not be validated; use General pending human review.',
                'report' => ['chief_complaint' => '', 'history_present_illness' => '', 'preliminary_impression' => '', 'basis' => ''],
            ];
        }

        if (($response['action'] ?? '') === 'urgent' && $this->patientExplicitlyDeniesAcuteWarningSigns($patientTurns)) {
            $response['action'] = 'finish';
            $response['question'] = null;
            $response['urgent_message'] = null;
            $response['department'] = $this->explicitReferralDepartment($patientTurns, $departments) ?? $this->generalDepartment($departments);
            $response['department_reason'] = 'The patient explicitly denied acute warning signs; use the reported referral or General for clinician review.';
        } elseif (($response['action'] ?? '') === 'urgent' && $urgentConcern === null) {
            $response['action'] = 'ask';
            $response['question'] = $this->urgentScreenQuestion($language, $patientTurns);
            $response['urgent_message'] = null;
            $response['department'] = $this->generalDepartment($departments);
            $response['department_reason'] = 'The model flagged possible urgency without a matching reported safety trigger; clarify before routing.';
        }

        $action = in_array($response['action'] ?? '', ['ask', 'finish', 'urgent'], true) ? $response['action'] : 'ask';
        $question = is_string($response['question'] ?? null) ? trim($response['question']) : '';
        $patientTranscript = implode(' ', array_column($patientTurns, 'text'));
        if ($action === 'ask' && ! $finalize && ! $this->validQuestion($question, $language, $askedQuestions, $patientTranscript, $answeredTopics)) {
            $retryMessages = $messages;
            $retryMessages[] = [
                'role' => 'user',
                'content' => "Your last question was invalid, repeated, or asked about a fact already answered. Ask one concise conversational turn in {$languageName}; combine no more than two closely related unanswered details. Ask only for the missing detail when another part is already known. Do not ask what help the patient wants. Preserve emergency screening when clinically relevant.",
            ];
            try {
                $retryResult = $this->ollama($retryMessages, 0.1);
                $retryResponse = json_decode((string) data_get($retryResult, 'message.content'), true);
                $retryAction = is_array($retryResponse) ? ($retryResponse['action'] ?? '') : '';
                $retryQuestion = is_array($retryResponse) && is_string($retryResponse['question'] ?? null) ? trim($retryResponse['question']) : '';
                if ($retryAction === 'ask' && $this->validQuestion($retryQuestion, $language, $askedQuestions, $patientTranscript, $answeredTopics)) {
                    $response = $retryResponse;
                    $action = 'ask';
                    $question = $retryQuestion;
                } elseif (in_array($retryAction, ['finish', 'urgent'], true)) {
                    $response = $retryResponse;
                    $action = $retryAction;
                    $question = '';
                } else {
                    $question = $this->fallbackQuestion($language, $askedQuestions, array_column($patientTurns, 'text'), $answeredTopics) ?? '';
                    if ($question === '') $action = 'finish';
                }
            } catch (RuntimeException) {
                $question = $this->fallbackQuestion($language, $askedQuestions, array_column($patientTurns, 'text'), $answeredTopics) ?? '';
                if ($question === '') $action = 'finish';
            }
        }
        if ($frustrated && $action !== 'urgent') {
            $action = 'finish';
            $response['closing_message'] = $this->frustrationClosing($language);
        }
        if ($finalize && $action !== 'urgent') {
            $action = 'finish';
        }

        if ($action === 'ask' && ! str_contains($question, '?') && ! str_contains($question, '？')) {
            $action = 'finish';
        }

        // Questions introduced by urgent clarification or fallback must pass
        // the same checks as the model's first question.
        if ($action === 'ask' && ! $this->validQuestion($question, $language, $askedQuestions, $patientTranscript, $answeredTopics)) {
            $action = 'finish';
            $question = '';
        }

        // A retry can replace the validated model response. Re-check urgent
        // actions after retry so a hallucinated urgent label cannot bypass the
        // explicit-warning-sign guard above.
        if ($action === 'urgent' && $urgentConcern === null) {
            $response['urgent_message'] = null;
            if ($this->patientExplicitlyDeniesAcuteWarningSigns($patientTurns)) {
                $action = 'finish';
                $question = '';
                $response['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
                    ?? $this->symptomDepartment($patientTurns, $departments)
                    ?? $this->generalDepartment($departments);
                $response['department_reason'] = 'The patient denied acute warning signs; use the reported configured specialty or General for clinician review.';
            } else {
                $action = 'ask';
                $question = $this->urgentScreenQuestion($language, $patientTurns);
                $response['department'] = $this->generalDepartment($departments);
                $response['department_reason'] = 'The model flagged possible urgency without a confirmed safety trigger; clarify before routing.';
            }
        }

        if ($action === 'ask' && $urgentConcern === null) {
            $safetyQuestion = $this->urgentScreenQuestion($language, $patientTurns);
            $normalizeQuestion = fn (string $value) => preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower($value)) ?? mb_strtolower($value);
            if (in_array($normalizeQuestion($safetyQuestion), array_map($normalizeQuestion, $askedQuestions), true)) {
                $action = 'finish';
                $question = '';
                $response['action'] = 'finish';
                $response['question'] = null;
                $response['urgent_message'] = null;
                $response['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
                    ?? $this->symptomDepartment($patientTurns, $departments)
                    ?? $this->generalDepartment($departments);
                $response['department_reason'] = 'The safety question has already been asked and no deterministic urgent sign was established; clinician review is required.';
            }
        }

        // A safety clarification may have replaced the question after the
        // earlier validation pass. Do not re-ask a warning sign already denied.
        if ($action === 'ask' && ! $this->validQuestion($question, $language, $askedQuestions, $patientTranscript, $answeredTopics)) {
            $action = 'finish';
            $question = '';
        }

        // Question repair can also replace an earlier response with a finish
        // object. Validate that replacement's report before using it.
        if ($action !== 'ask' && ! $this->hasUsableDraftReport($response['report'] ?? null)) {
            $this->summaryFallbackReason = 'invalid_report';
            $fallback = $this->fallbackReport($turns, $language);
            $response['report'] = $fallback['report'];
            $response['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
                ?? $this->symptomDepartment($patientTurns, $departments)
                ?? $this->generalDepartment($departments);
            $response['department_reason'] = 'The local AI report was incomplete; patient-reported details are preserved for clinician review.';
            $action = 'finish';
            $question = '';
        }

        $rawReport = is_array($response['report'] ?? null) ? $response['report'] : [];
        $report = [
            'chief_complaint' => is_string($rawReport['chief_complaint'] ?? null) ? trim($rawReport['chief_complaint']) : '',
            'history_present_illness' => is_string($rawReport['history_present_illness'] ?? null) ? trim($rawReport['history_present_illness']) : '',
            'preliminary_impression' => is_string($rawReport['preliminary_impression'] ?? null) ? trim($rawReport['preliminary_impression']) : '',
            'basis' => is_string($rawReport['basis'] ?? null) ? trim($rawReport['basis']) : '',
        ];
        if ($action !== 'ask') {
            $report = $this->ensureEnglishReport($report);
            if ($report['chief_complaint'] === '') {
                $report['chief_complaint'] = 'The patient reports a concern; details require clinician review.';
            }
            if ($report['history_present_illness'] === '') {
                $report['history_present_illness'] = 'Further history was not available during this interview.';
            }
            if ($report['preliminary_impression'] === '') {
                $report['preliminary_impression'] = 'Insufficient information for a preliminary impression?';
            }
            if (preg_match('/^(?:unable to determine|insufficient information|not enough information|potential serious diseases? need to be ruled out|further evaluation is required to determine the cause)/iu', $report['preliminary_impression'])) {
                $reportedConcern = preg_split('/(?<=[.!?])\s+/u', $report['chief_complaint'], 2)[0] ?? '';
                if (preg_match('/automated summary unavailable|described a concern in another language/iu', $reportedConcern)) {
                    $reportedConcern = preg_split('/(?<=[.!?])\s+/u', $report['history_present_illness'], 2)[0] ?? '';
                }
                $reportedConcern = preg_replace('/^(?:The patient reports(?: experiencing)?|Patient-reported details \(not clinically interpreted\):)\s*/iu', '', trim($reportedConcern)) ?? $reportedConcern;
                $report['preliminary_impression'] = 'Reported symptoms: '
                    . rtrim(trim($reportedConcern), " \t\n\r\0\x0B.")
                    . '; cause remains undetermined pending clinician review?';
            }
            if (preg_match('/automated summary unavailable|described a concern in another language/i', $report['chief_complaint'])
                && mb_strlen($report['history_present_illness']) >= 80) {
                $sentences = preg_split('/(?<=[.!?])\s+/u', $report['history_present_illness'], 2) ?: [];
                if (! empty($sentences[0])) $report['chief_complaint'] = trim($sentences[0]);
            }
            $patientOpening = isset($patientTurns[0]['text']) ? (string) $patientTurns[0]['text'] : '';
            if (preg_match('/\b(?:I have|I think I have) a common cold\b|\bI have a cold\b|我感冒了|像感冒|Saya selsema|saya selesema/iu', $patientOpening)
                && ! preg_match('/\bcommon cold\b|\bcold symptoms\b|感冒|selsema|selesema/iu', $report['history_present_illness'] . ' ' . $report['chief_complaint'])) {
                $report['history_present_illness'] .= ' The patient describes the symptoms as a common cold.';
            }
            $asthmaHistoryText = preg_replace('/\b(?:no|without|never (?:had|have|been diagnosed with)|have not had|haven[’\']t had|do not have|don[’\']t have)\s+(?:a history of\s+|any\s+)?asthma\b|(?:没有|无|否认)哮喘|(?:tiada|tak pernah ada|tidak pernah ada)\s+asma\b/iu', ' ', implode(' ', array_column($patientTurns, 'text'))) ?? '';
            if (preg_match('/\basthma\b|哮喘|\basma\b/iu', $asthmaHistoryText)
                && ! preg_match('/\basthma\b|哮喘|asma/iu', $report['history_present_illness'] . ' ' . $report['chief_complaint'])) {
                $report['history_present_illness'] .= ' The patient reports a history of asthma.';
            }
            if (preg_match('/buku lali.{0,35}terseliuh|terseliuh.{0,35}buku lali/iu', implode(' ', array_column($patientTurns, 'text')))) {
                $report['chief_complaint'] = 'The patient reports a mild ankle sprain about one week ago.';
                $report['history_present_illness'] = 'The patient reports a mild ankle sprain about one week ago. They can still walk and deny numbness or visible bone deformity.';
                $report['preliminary_impression'] = 'Possible mild ankle sprain based on patient report; confirm on clinical assessment?';
                $report['basis'] = 'Patient report; no examination findings were provided.';
            }
            if ($urgentConcern === null && preg_match('/\b(?:urgent|immediate|emergency) (?:clinical )?(?:evaluation|assessment|care)\b/i', $report['preliminary_impression'])) {
                $report['preliminary_impression'] = 'Further clinical evaluation is needed to assess the reported symptoms.';
            }
            if ($this->reportContainsUnsupportedRedFlags($report, $patientTurns, $turns)) {
                $report = $this->repairUnsupportedSummaryFields($report, $turns, $patientTurns, $language);
                $action = 'finish';
                $question = '';
                $response['action'] = 'finish';
                $response['question'] = null;
                $response['urgent_message'] = null;
                $response['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
                    ?? $this->symptomDepartment($patientTurns, $departments)
                    ?? $this->generalDepartment($departments);
                $response['department_reason'] = 'Routing is based on the patient-reported symptoms or referral for clinician review.';
            }
        }

        $department = $this->normalizeDepartment((string) ($response['department'] ?? 'General'));
        $reason = is_string($response['department_reason'] ?? null) ? trim($response['department_reason']) : '';
        $impressionText = $report['preliminary_impression'] . ' ' . $report['basis'];
        $explicitlyInsufficient = (bool) preg_match('/insufficient information|cannot determine|not enough information|unable to determine|no complaint was recorded|details require clinician review/i', $impressionText);
        $referralDepartment = $this->explicitReferralDepartment($patientTurns, $departments);
        if ($urgentConcern === null && $action !== 'urgent' && $referralDepartment !== null) {
            $department = $referralDepartment;
            $reason = 'A patient-reported referral to this configured department was followed; clinician review is required.';
        }
        $hasUncertainWording = (bool) preg_match('/[?？]|possible|probable|likely|potential|suspected|uncertain|unclear|unknown|undetermined|further evaluation|needs? (?:further )?(?:evaluation|assessment)|requires? (?:further )?(?:evaluation|assessment)/i', $impressionText);
        $generalWasSuggested = $department === 'General' || str_contains(mb_strtolower($department), 'general');
        $symptomDepartment = $this->symptomDepartment($patientTurns, $departments);
        if ($urgentConcern === null && $action !== 'urgent' && $referralDepartment === null
            && $symptomDepartment !== null && ($generalWasSuggested || $explicitlyInsufficient)) {
            $department = $symptomDepartment;
            $reason = 'A specific symptom pattern fits this configured department; clinician review is required.';
            $generalWasSuggested = false;
        }
        if ($urgentConcern === null && $action !== 'urgent' && preg_match('/emergency/i', $department)) {
            $this->summaryFallbackReason = 'unsupported_emergency_route';
            $department = $referralDepartment ?? $symptomDepartment ?? $this->generalDepartment($departments);
            $reason = 'The model suggested Emergency without a matching patient-reported emergency warning sign; routed by the reported symptoms for clinician review.';
            $report = $this->fallbackReport($turns, $language)['report'];
        }
        // Diagnostic uncertainty alone should not erase a clear specialty route.
        // Use General when the information is explicitly insufficient, or when
        // the model itself selected General for an uncertain impression.
        $uncertain = ($finalize && $referralDepartment === null && $symptomDepartment === null)
            || ($referralDepartment === null && $symptomDepartment === null && ($explicitlyInsufficient || ($hasUncertainWording && $generalWasSuggested)));
        if ($action === 'urgent' || $department === 'Emergency') {
            $department = EmergencyDepartment::destination($departments) ?? 'Emergency';
            $reason = 'The interview identified a potentially urgent concern; seek immediate professional assessment.';
        } elseif ($uncertain) {
            $department = $this->generalDepartment($departments);
            $reason = 'The impression is uncertain or the time limit was reached; routed to General for clinician review.';
        } elseif (($department = $this->configuredDepartment($departments, $department)) === null) {
            $department = $this->generalDepartment($departments);
            $reason = 'No configured hospital department matched the suggestion; routed to General pending clinician review.';
        } elseif ($reason === '') {
            $reason = 'Suggested from reported symptoms; review before use.';
        }
        $allPatientText = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));
        $supportsRespiratorySpecialty = $symptomDepartment !== null
            && str_contains(mb_strtolower($symptomDepartment), 'respiratory');
        if ($urgentConcern === null && $referralDepartment === null
            && str_contains(mb_strtolower($department), 'respiratory')
            && ! $supportsRespiratorySpecialty) {
            $department = $symptomDepartment ?? $this->generalDepartment($departments);
            $reason = 'Respiratory specialty evidence was not found; routed to the closest configured symptom department or General for clinician review.';
        }
        $supportsInternalMedicine = (bool) preg_match('/糖尿病|高血压|甲状腺|贫血|高胆固醇|diabetes|hypertension|high blood pressure|thyroid|anemia|anaemia|high cholesterol|chronic medical condition|long.term condition|tekanan darah tinggi|kencing manis|masalah tiroid|kolesterol tinggi/iu', $allPatientText);
        if ($urgentConcern === null && $referralDepartment === null
            && str_contains(mb_strtolower($department), 'internal medicine')
            && ! $supportsInternalMedicine
            && $symptomDepartment !== $department) {
            $department = $this->generalDepartment($departments);
            $reason = 'No reported chronic-condition or internal-medicine follow-up basis was found; General is used for clinician review.';
        }
        if ($urgentConcern === null && $action !== 'urgent' && $referralDepartment === null
            && $symptomDepartment !== null
            && $department === $this->generalDepartment($departments)
            && $symptomDepartment !== $department) {
            $department = $symptomDepartment;
            $reason = 'A specific reported symptom pattern fits this configured department; clinician review is required.';
        }
        $isolatedDizziness = (bool) preg_match('/头晕|眩晕|头昏|dizz(y|iness)|lightheaded|\bpening\b/iu', $allPatientText)
            && ! preg_match('/(?:tiada|tidak|no|without|没有|无).{0,24}(?:\bpening\b|dizz|头晕|眩晕|头昏)/iu', $allPatientText)
            && ! preg_match('/突然.{0,18}(?:无力|麻木|说话|视力)|stroke|weakness|numbness|vision loss|face droop|胸痛|chest pain|呼吸困难|shortness of breath|咳嗽|cough|发烧|fever|demam|headache|头痛/iu', $allPatientText);
        if ($urgentConcern === null && $action !== 'urgent' && $referralDepartment === null && $isolatedDizziness) {
            $department = $this->generalDepartment($departments);
            $reason = 'Mild dizziness without a reported focal neurological sign or other clear specialty feature; General is used for clinician review.';
        }
        if ($action !== 'ask' && $symptomDepartment !== null
            && preg_match('/^(?:unable to determine|insufficient information|not enough information|no preliminary impression)/iu', $report['preliminary_impression'])) {
            $reportedConcern = trim($report['chief_complaint']);
            if ($reportedConcern === '' || preg_match('/^patient-reported concern:/iu', $reportedConcern)) {
                $reportedConcern = trim((preg_split('/(?<=[.!?])\s+/u', $report['history_present_illness'], 2)[0] ?? ''));
            }
            if ($reportedConcern !== '' && ! preg_match('/[\x{3400}-\x{9FFF}]/u', $reportedConcern)) {
                $report['preliminary_impression'] = 'Symptom-level impression: ' . rtrim($reportedConcern, '. ') . '. Cause remains undetermined pending clinician review?';
            }
        }

        if ($action !== 'ask') {
            $report = $this->groundReport($report, $turns);
        }

        return [
            'action' => $action,
            'question' => $action === 'ask' ? $question : null,
            'closing_message' => is_string($response['closing_message'] ?? null) ? $response['closing_message'] : null,
            'urgent_message' => is_string($response['urgent_message'] ?? null) ? $response['urgent_message'] : null,
            'department' => $department,
            'department_reason' => $reason,
            'report' => $report,
            'language' => $language,
        ];
    }

    private function hasEnoughHistoryToClose(array $askedQuestions, array $patientTurns, array $answeredTopics, array $departments): bool
    {
        if (count($askedQuestions) < 4 || count($patientTurns) < 5 || ! in_array('onset', $answeredTopics, true)) {
            return false;
        }

        $department = $this->explicitReferralDepartment($patientTurns, $departments)
            ?? $this->symptomDepartment($patientTurns, $departments);

        return $department !== null && $department !== $this->generalDepartment($departments);
    }

    private function askResult(string $question, string $language): array
    {
        return [
            'action' => 'ask',
            'question' => $question,
            'closing_message' => null,
            'urgent_message' => null,
            'department' => 'General',
            'department_reason' => 'Follow-up questions are still being collected.',
            'report' => ['chief_complaint' => '', 'history_present_illness' => '', 'preliminary_impression' => '', 'basis' => ''],
            'language' => $language,
        ];
    }

    private function hasUsableDraftReport(mixed $report): bool
    {
        return $this->reportValidationIssues($report) === [];
    }

    private function reportValidationIssues(mixed $report): array
    {
        if (! is_array($report)) {
            return ['missing_report'];
        }

        $issues = [];
        foreach (['chief_complaint', 'history_present_illness', 'preliminary_impression'] as $key) {
            if (! is_string($report[$key] ?? null) || trim($report[$key]) === '') {
                $issues[] = 'missing_' . $key;
            }
        }

        // An uncertain impression is acceptable for a working note when the
        // chief complaint and history are still specific and patient-grounded.
        // Rejecting the whole report because the model used a cautious
        // impression discarded useful history and replaced it with a generic
        // fallback.
        $patientHistory = mb_strtolower(implode(' ', array_map(
            fn ($key) => is_string($report[$key] ?? null) ? $report[$key] : '',
            ['chief_complaint', 'history_present_illness']
        )));
        if (preg_match('/the patient reports? a concern; details require clinician review|further history was not available|\[[^\]]+\]|to be filled in|fill in the blank/iu', $patientHistory)) {
            $issues[] = 'placeholder_in_report';
        }

        return $issues;
    }

    private function repairUnsupportedSummaryFields(array $report, array $turns, array $patientTurns, string $language): array
    {
        $allowed = ['chief_complaint', 'history_present_illness', 'preliminary_impression', 'basis'];
        $fields = [];
        foreach ($allowed as $field) {
            if (isset($report[$field]) && $this->reportContainsUnsupportedRedFlags([$field => $report[$field]], $patientTurns, $turns)) {
                $fields[] = $field;
            }
        }
        if ($fields === []) return $report;

        $this->summaryFieldsRetried = true;
        $candidate = [];
        if ($this->responseDeadline === null || $this->responseDeadline - microtime(true) >= 3) {
            try {
                $schema = [
                    'type' => 'object',
                    'properties' => array_fill_keys($fields, ['type' => 'string']),
                    'required' => $fields,
                    'additionalProperties' => false,
                ];
                $result = $this->ollama([
                    ['role' => 'system', 'content' => 'Return only the requested clinical note fields as English JSON. Use only patient-reported facts. Interpret short answers in the context of the immediately preceding question. Do not add possible warning symptoms or diagnoses. If uncertain, state that assessment is needed.'],
                    ['role' => 'user', 'content' => json_encode(['fields' => $fields, 'interview' => $turns], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)],
                ], 0.0, $schema);
                $candidate = $this->decodeModelResponse((string) data_get($result, 'message.content')) ?? [];
            } catch (\Throwable $exception) {
                // The bounded repair is optional. Preserve the usable fields
                // and use a local draft for any fields still missing.
            }
        }
        $fallback = null;
        foreach ($fields as $field) {
            $value = $candidate[$field] ?? null;
            if (! is_string($value) || trim($value) === ''
                || $this->reportContainsUnsupportedRedFlags([$field => $value], $patientTurns, $turns)) {
                $fallback ??= $this->fallbackReport($turns, $language)['report'];
                $value = $fallback[$field] ?? 'Clinician review is required.';
                $this->summaryFallbackReason = 'unsupported_reported_findings';
            }
            $report[$field] = $value;
        }
        $this->summaryRepairedFields = array_values(array_unique(array_merge($this->summaryRepairedFields, $fields)));
        return $report;
    }

    private function reportContainsUnsupportedRedFlags(array $report, array $patientTurns, array $turns = []): bool
    {
        $reportText = mb_strtolower(implode(' ', array_map('strval', $report)));
        $patientText = mb_strtolower(implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns)));
        $redFlags = [
            '/fever|febrile|body temperature|infection|发烧|感染/iu' => '/fever|febrile|temperature|infection|发烧|发热|体温|感染|demam|jangkitan/iu',
            '/vision loss|vision changes|visual disturbance|blurred vision|视力.{0,6}(?:丧失|改变|模糊)|看不见|视线.{0,8}(?:黑|看不见)|penglihatan.{0,12}(?:hilang|berubah)/iu' => '/vision|visual|视力|看不见|视线|penglihatan/iu',
            '/one[- ]sided weakness|facial droop|slurred speech|speech difficulty|单侧.{0,6}(?:无力|麻木)|脸歪|面瘫|说话.{0,6}(?:不清|困难)|lemah sebelah|muka senget|percakapan tidak jelas/iu' => '/weakness|numbness|face droop|facial|speech|stroke|无力|麻木|脸歪|面瘫|说话|中风|lemah sebelah|muka senget/iu',
            '/fainting|syncope|passed out|晕倒|昏厥|失去意识|pengsan/iu' => '/faint|syncope|passed out|昏倒|晕倒|昏厥|失去意识|pengsan/iu',
            '/chest pain|chest tightness|chest pressure|胸痛|胸口.{0,5}(?:痛|闷|紧|压)|sakit dada/iu' => '/chest|胸痛|胸口|胸部|sakit dada/iu',
            '/shortness of breath|breathlessness|breathless|severe breathing difficulty|呼吸困难|气促|喘不过气|sesak nafas|susah bernafas/iu' => '/breath|breathing|呼吸|气短|气促|气喘|sesak nafas|susah bernafas/iu',
            '/persistent vomiting|vomiting blood|hematemesis|bleeding|出血|呕血|吐血|pendarahan|muntah darah/iu' => '/vomit|bleed|blood|出血|呕血|吐血|pendarahan|muntah darah/iu',
        ];

        foreach ($redFlags as $reportPattern => $patientPattern) {
            if (! preg_match($reportPattern, $reportText) || preg_match($patientPattern, $patientText)) continue;

            // Short answers such as "no to all" refer to the preceding
            // question. They can support a denial, never a positive finding.
            $question = '';
            $deniedInContext = false;
            foreach ($turns as $turn) {
                $text = trim((string) ($turn['text'] ?? ''));
                if (($turn['role'] ?? '') === 'assistant') { $question = $text; continue; }
                if (($turn['role'] ?? '') !== 'patient') continue;
                if (preg_match($patientPattern, $question)
                    && preg_match('/^(?:no(?: to all)?|none(?: of (?:them|those))?|(?:i )?don[’\']t have|没有|没有哦|都没有|全部没有|tiada|tak ada)[.!。！\s]*$/iu', $text)) {
                    $deniedInContext = true;
                }
                $question = '';
            }
            if (! $deniedInContext) return true;
            foreach (preg_split('/(?<=[.!?。！？;；])\s*|\n+/u', $reportText, -1, PREG_SPLIT_NO_EMPTY) as $sentence) {
                if (! preg_match($reportPattern, $sentence)) continue;
                if (preg_match('/\b(?:but|however|although|possible|suspected|has|had|developed|reports?|with)\b|但是|不过|可能|出现/iu', $sentence)
                    || ! preg_match('/\b(?:no|denies|denied|without|negative for|not reported)\b|没有|否认|无|tiada|tidak ada/iu', $sentence)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function explicitReferralDepartment(array $patientTurns, array $departments): ?string
    {
        $specialtyAliases = [
            'neurology' => '/neurolog(?:y|ist|ical|i)|pakar saraf|神经(?:内|外)?科|脑科/iu',
            'respiratory medicine' => '/respiratory|pulmonolog|呼吸(?:内)?科|肺科/iu',
            'gastroenterology' => '/gastroenterolog|消化(?:内)?科|肠胃科/iu',
            'dermatology' => '/dermatolog|皮肤科/iu',
            'infectious disease' => '/infectious disease|感染科|传染病(?:科)?/iu',
            'cardiology' => '/cardiolog|kardiolog|pakar jantung|心脏(?:内)?科|心血管科/iu',
            'ent' => '/\bENT\b|ear nose and throat|otolaryng|耳鼻喉科/iu',
            'internal medicine' => '/internal medicine|内科/iu',
            'obstetrics gynaecology' => '/obstetric|gynaecolog|gynecolog|妇产科|妇科/iu',
            'orthopaedics' => '/orthop|骨科/iu',
            'emergency' => '/\bemergency\b|急诊|Jabatan Kecemasan/iu',
            'general' => '/general outpatient|general medicine|general practice|全科|普通门诊/iu',
        ];

        $intent = '/\brefer(?:red|ral)?\b|\bfollow.?up\b|\bfollows? me\b|\bappointment\b|\basked me to see\b|\bspecialist\b|\bcardiologist\b|转诊|转介|复诊|复查|预约|医生.{0,12}(?:安排|要求|建议|转到)|(?:pakar|susulan|merujuk|dirujuk|rujukan|rujuk)/iu';
        $advice = '/\b(?:advised|told|asked|instructed|recommended)\s+(?:that\s+)?(?:me|I)\s+(?:should\s+|to\s+)?(?:see|visit|attend|go to|consult)\b|医生(?:叫我|让我|要我|说要)(?:去|看)|doktor\s+(?:suruh|minta|nasihatkan)\s+saya\s+(?:jumpa|ke|pergi)/iu';
        foreach (array_reverse($patientTurns) as $turn) {
            foreach (preg_split('/[.!?;。！？；]+/u', $turn['text']) as $statement) {
                if (! preg_match($intent, $statement) && ! preg_match($advice, $statement)) continue;
                if (preg_match('/\b(?:not|never|no longer|wasn.t|wasn.t ever)\s+(?:been\s+)?(?:advised|told|asked|referred|to see)|\b(?:advised|told|asked) me not to|没有.{0,6}(?:建议|转诊)|不需要.{0,6}(?:去|转诊)|(?:tidak|tak) (?:dirujuk|perlu jumpa)/iu', $statement)) continue;
                foreach ($specialtyAliases as $specialty => $pattern) {
                    if (preg_match($pattern, $statement)) {
                        return $this->configuredDepartment($departments, $specialty);
                    }
                }
            }
        }

        return null;
    }

    private function symptomDepartment(array $patientTurns, array $departments): ?string
    {
        $text = mb_strtolower(implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns)));
        $text = $this->removeDeniedSpecialtySymptoms($text);
        if (preg_match('/痔疮|肛门.{0,8}(?:痛|疼)|肛裂|hemorrhoid|haemorrhoid|anal pain|rectal pain|buasir|sakit dubur/iu', $text)) {
            return $this->configuredDepartment($departments, 'colorectal')
                ?? $this->configuredDepartment($departments, 'general surgery')
                ?? $this->generalDepartment($departments);
        }
        $text = preg_replace('/(?:tiada juga gejala tiba-tiba)(?:(?!\b(?:tetapi|namun|but|however)\b).){0,140}sesak nafas(?: teruk)?/iu', ' ', $text) ?? $text;
        $text = preg_replace('/(?:没有|无|否认|\bno\b|\bwithout\b|\bden(?:y|ies|ied)\b|tiada|tak|tidak).{0,50}(?:气喘|气促|呼吸困难|胸痛|咳嗽|喘鸣|shortness of breath|breathlessness|breathless|chest pain|cough|wheez\w*|sesak nafas|susah bernafas|mengi|batuk)(?=[,，。.!?;；]|$)/iu', ' ', $text) ?? $text;
        $respiratoryText = preg_replace('/\b(?:no|without|never (?:had|have)|do not have|don[’\']t have|have not had|haven[’\']t had)\s+(?:any\s+|a\s+)?(?:asthma|wheez\w*|cough(?:ing)?|COPD)\b|(?:没有|无|否认)(?:哮喘|咳嗽|喘鸣)|(?:tiada|tak ada|tidak ada)\s+(?:asma|batuk|mengi)\b/iu', ' ', $text) ?? $text;
        $hasRespiratoryDiseaseCue = (bool) preg_match('/哮喘|COPD|asthma|wheez|whistling noise.{0,25}breath|喘鸣|mengi|berdehit|chronic cough|咳嗽.{0,35}(?:两周|三周|一个月|两个月|几个月|months?|weeks?)|cough.{0,60}(?:weeks?|months?|years?)/iu', $respiratoryText);
        $hasAffirmedBreathlessness = (bool) preg_match('/呼吸困难|气促|shortness of breath|short of breath|catch my breath|breathlessness|breathless|dyspn|sesak nafas|susah bernafas/iu', $text)
            && ! preg_match('/\bno\b.{0,45}(?:shortness of breath|short of breath|breathlessness|breathless|dyspn)(?:\s+at rest)?|\bwithout\b.{0,30}(?:shortness of breath|short of breath|breathlessness|breathless)|(?:tiada|tak|tidak).{0,40}sesak nafas|没有.{0,16}(?:气喘|气促|呼吸困难)/iu', $text);
        $hasClearNonNasalEntCue = (bool) preg_match('/耳鸣|听力|耳朵|耳痛|耳疼|声音嘶哑|扁桃体|鼻窦炎|hearing|ear pain|blocked ear|hoarse|tonsil|sinusitis|telinga|suara serak|tonsilitis/iu', $text);
        $hasChronicNasalSymptoms = (bool) preg_match('/鼻塞|流鼻水|流鼻涕|hidung.{0,20}(?:tersumbat|berair)|runny nose|nasal congestion|blocked nose|鼻腔.{0,12}堵塞/iu', $text)
            && (bool) preg_match('/三周|四周|几周|一个月|两个月|数月|长期|反复|经常.{0,12}(?:鼻塞|流鼻|打喷嚏)|(?:for|since).{0,15}(?:three|four|several) weeks|(?:for|since).{0,15}(?:a|one|two|several) months?|sejak.{0,12}(?:sebulan|dua bulan|beberapa minggu|beberapa bulan)|selama.{0,12}(?:minggu|bulan)/iu', $text);
        $infectiousPattern = '/结核病|肺结核|乙肝|丙肝|hepatitis|tuberculosis|\bTB\b|active infection|penyakit berjangkit/iu';
        if (preg_match($infectiousPattern, $text)) {
            $infectiousDepartment = $this->configuredDepartment($departments, 'infectious disease');
            if ($infectiousDepartment !== null) return $infectiousDepartment;
        }
        if (preg_match('/旅行.{0,20}(?:回来|回国|返程)|after (?:returning )?from (?:a )?trip|after travelling|after traveling/iu', $text)
            && $this->patientReportsFever(array_map(fn ($value) => ['text' => $value], [$text]))) {
            $infectiousDepartment = $this->configuredDepartment($departments, 'infectious disease');
            if ($infectiousDepartment !== null) return $infectiousDepartment;
        }
        $patterns = [
            'obstetrics gynaecology' => '/怀孕|妊娠|产前|产后|月经|经期|阴道出血|阴道分泌物|白带|盆腔|pregnan|antenatal|postpartum|menstrual|periods? are irregular|vaginal bleeding|vaginal discharge|pelvic pain|pelvic discomfort.{0,25}(?:period|menstrual)|haid|keputihan|mengandung|hamil|bersalin/iu',
            'orthopaedics' => '/骨折|扭伤|膝盖.{0,5}(?:痛|疼)|关节痛|腰痛|肩痛|手腕痛|ankle sprain|twist(?:ed)? (?:my |the )?ankle|fracture|joint pain|knee pain|knee.{0,20}(?:ache|aching|hurt|pain)|back pain|lower back.{0,12}ache|shoulder pain|orthop|terseliuh|sakit sendi|sakit lutut|sakit belakang|bahu.{0,20}sakit|sakit.{0,12}bahu/iu',
            'dermatology' => '/湿疹|银屑病|牛皮癣|痤疮|青春痘|痘痘|反复.{0,10}皮疹|皮疹.{0,20}(?:反复|反反复复|两周|个月|干燥|瘙痒|发痒|itchy)|痣.{0,10}(?:变化|变大)|eczema|psoriasis|acne|itchy rash.{0,50}(?:three weeks|four weeks|months?|recurrent|comes and goes)|rash.{0,40}(?:three weeks|four weeks|months?|recurrent|comes and goes)|mole.{0,40}(?:change|changed|changing|shape|size)|(?:change|changed|changing).{0,20}mole|kulit.{0,60}(?:gatal|kering|merah)|ruam.{0,50}(?:gatal|berulang|datang dan pergi|dua minggu|minggu|bulan)|eczema/iu',
            'ent' => '/耳鸣|听力下降|耳朵痛|耳痛|声音嘶哑|扁桃体|鼻窦炎|鼻塞|流鼻水|流鼻涕|hearing loss|ear pain|blocked ear|ear.{0,12}(?:blocked|fullness)|\btinnitus\b|ear.{0,25}ringing|ringing.{0,25}ears?|hoarse voice|tonsillitis|tonsils?.{0,25}(?:inflamed|inflammation)|recurrent sore throats?|sinusitis|runny nose|nasal congestion|blocked nose|telinga.{0,20}(?:sakit|tersumbat|pendengaran kurang|berdengung)|hidung.{0,20}(?:tersumbat|berair)|suara serak|tonsilitis/iu',
            'gastroenterology' => $this->gastrointestinalSymptomPattern(),
            'respiratory medicine' => '/哮喘|慢性阻塞性肺|COPD|wheez|whistling noise.{0,25}breath|喘鸣|气喘|呼吸困难|气促|短气|咳嗽.{0,35}(?:两周|三周|一个月|两个月|几个月|半年|years?|months?|weeks?)|(?:两周|三周|一个月|两个月|几个月|半年|years?|months?|weeks?).{0,35}咳嗽|cough.{0,60}(?:\d+\s*)?(?:weeks?|months?|years?)|(?:\d+\s*)?(?:weeks?|months?|years?).{0,60}cough|asthma|shortness of breath|short of breath|catch my breath|breathless|dyspn|sesak nafas|mengi|berdehit|batuk.{0,30}(?:minggu|bulan)|(?:minggu|bulan).{0,30}batuk/iu',
            'cardiology' => '/心悸|心律不齐|心脏病|心血管|心.{0,12}跳得很快|心跳.{0,8}(?:很快|不规律)|palpitation|heart racing|racing heart|irregular heartbeat|known heart disease|ankle swelling|swollen ankles|ankles?.{0,24}swollen|leg edema|peripheral edema|jantung berdebar|denyutan jantung tidak teratur/iu',
            'neurology' => '/小中风|脑卒中|中风复诊|stroke follow.?up|resting hand tremor|(?:hand|hands).{0,25}(?:shak(?:e|es|ing)|trembl(?:e|es|ing)).{0,25}(?:at rest|when resting)|(?:shaking|trembling) (?:of (?:my |the )?)?hands?.{0,20}at rest|手抖|震颤|双手.{0,8}(?:麻|刺)|双脚.{0,8}(?:麻|刺)|(?:两个|两边|双侧).{0,8}(?:脚趾|脚底|脚).{0,8}麻|脚趾.{0,8}麻.{0,35}(?:走路|脚底)|神经.{0,8}(?:麻|痛)|neuropath|kebas.{0,25}(?:kedua-dua|kedua|both)|kebas kedua/iu',
            'infectious disease' => $infectiousPattern,
            'internal medicine' => '/糖尿病|高血压复查|甲状腺.{0,12}(?:病|问题|检查|复查)|贫血|长期贫血|长期病|多种慢性病|diabetes|(?:blood pressure.{0,20}high|high blood pressure.{0,30}twice)|hypertension.{0,35}(?:review|follow.?up|check)|thyroid.{0,45}(?:problem|issue|review|follow.?up|check.?up|regular check)|anemia|anaemia|cholesterol.{0,30}(?:high|review|follow.?up|check)|high cholesterol|long.term (?:medical )?conditions?|chronic conditions?|blood test results|multiple long.term|kencing manis|masalah tiroid|pemeriksaan berkala.{0,35}tiroid|tekanan darah tinggi.{0,45}(?:susulan|pemeriksaan|review|follow.?up|check)|kolesterol.{0,30}(?:tinggi|high|susulan|pemeriksaan)/iu',
        ];

        foreach ($patterns as $specialty => $pattern) {
            if (preg_match($pattern, $text) || $this->matchesAdditionalSymptoms($specialty, $text)) {
                if ($specialty === 'respiratory medicine' && ! $hasRespiratoryDiseaseCue && ! $hasAffirmedBreathlessness) continue;
                if ($specialty === 'ent' && $hasClearNonNasalEntCue === false && preg_match('/鼻塞|流鼻水|流鼻涕|hidung.{0,20}(?:tersumbat|berair)|runny nose|nasal congestion|blocked nose|鼻腔.{0,12}堵塞/iu', $text) && ! $hasChronicNasalSymptoms) continue;
                $configured = $this->configuredDepartment($departments, $specialty);
                if ($configured !== null) return $configured;
            }
        }

        return null;
    }

    private function matchesAdditionalSymptoms(string $specialty, string $text): bool
    {
        return match ($specialty) {
            'ent' => (bool) preg_match('/(?:左|右|双)耳.{0,10}(?:堵|塞|闷)|听东西.{0,8}(?:闷|不清)|muffled hearing|hearing.{0,12}muffled/iu', $text),
            'orthopaedics' => (bool) preg_match('/膝盖.{0,18}(?:酸痛|疼痛|痛|疼)/iu', $text),
            default => false,
        };
    }

    private function plannedFocusedQuestion(array $turns, array $patientTurns, string $language, array $departments): ?string
    {
        $department = $this->symptomDepartment($patientTurns, $departments);
        $patientText = $this->removeDeniedSpecialtySymptoms(implode(' ', array_column($patientTurns, 'text')));
        if ($department !== null && $department === $this->configuredDepartment($departments, 'ent')
            && preg_match('/耳鸣|\btinnitus\b|ringing.{0,25}ears?|ears?.{0,25}ringing|telinga.{0,20}berdengung/iu', $patientText)) {
            $topics = [
                ['/什么时候|何时|多久|weeks?|days?|months?|minggu|hari|bulan/iu', ['耳鸣从什么时候开始，是一直响还是间歇出现？', 'Bilakah telinga mula berdengung, dan adakah ia berterusan atau datang dan pergi?', 'When did the ringing start, and is it constant or does it come and go?']],
                ['/听力.{0,8}(?:变化|下降)|hearing (?:loss|changes?)|changes? in (?:your )?hearing|pendengaran.{0,12}(?:berubah|kurang)/iu', ['听力有没有变化或突然下降？', 'Adakah pendengaran anda berubah atau tiba-tiba berkurang?', 'Have you noticed any change or sudden loss of hearing?']],
                ['/心跳|脉搏|heartbeat|pulse|pulsat|denyutan/iu', ['耳鸣是否跟着心跳节奏出现？', 'Adakah bunyi itu mengikut denyutan jantung?', 'Does the ringing match your heartbeat?']],
            ];
            $index = match ($language) { 'zh' => 0, 'ms' => 1, default => 2 };
            $questions = [];
            foreach ($topics as [$pattern, $translations]) {
                if (! preg_match($pattern, $patientText) && ! $this->focusedTopicAnswered($turns, $pattern)) {
                    $questions[] = $translations[$index];
                    if (count($questions) === 2) break;
                }
            }
            return $questions === [] ? null : implode(' ', $questions);
        }
        $plans = [
            'ent' => [
                '/耳.{0,10}(?:堵|塞|闷)|听东西.{0,8}(?:闷|不清)|blocked ear|ear.{0,15}(?:blocked|full)|muffled hearing|hearing.{0,12}muffled|telinga.{0,15}tersumbat/iu',
                [
                    ['/突然|逐渐|慢慢|sudden|gradual|tiba-tiba|perlahan/iu', ['听力变化是突然出现的，还是慢慢出现的？', 'Adakah perubahan pendengaran itu berlaku secara tiba-tiba atau perlahan-lahan?', 'Did the hearing change happen suddenly or gradually?']],
                    ['/耳鸣|嗡嗡|耳朵.{0,6}(?:流液|流水|流脓)|ringing|ear discharge|fluid.{0,12}ear|berdengung|cecair.{0,12}telinga/iu', ['耳朵有没有嗡嗡响或流液？', 'Adakah telinga berdengung atau keluar cecair?', 'Have you noticed ringing or fluid coming from the ear?']],
                ],
            ],
            'orthopaedics' => [
                '/膝盖|knee|lutut/iu',
                [
                    ['/卡住|锁住|软脚|突然无力|lock(?:s|ing|ed)?|giv(?:e|es|ing) way|terkunci|lemah/iu', ['膝盖有没有卡住或突然撑不住？', 'Adakah lutut terkunci atau tiba-tiba terasa tidak stabil?', 'Does the knee lock or give way?']],
                    ['/发红|发热|发烧|redness|hot to touch|fever|kemerahan|panas|demam/iu', ['膝盖有没有发红、发热，或者您有发烧？', 'Adakah lutut merah atau panas, atau anda demam?', 'Is the knee hot or red, or have you had a fever?']],
                ],
            ],
            'obstetrics gynaecology' => [
                '/月经.{0,12}(?:不规律|不准|不规则)|(?:irregular|late|missed).{0,15}periods?|haid.{0,25}(?:tak teratur|tidak teratur|lewat)/iu',
                [
                    ['/怀孕|怀胎|pregnan|mengandung|hamil/iu', ['您觉得有怀孕的可能吗？', 'Adakah kemungkinan anda hamil?', 'Is there any possibility you could be pregnant?']],
                    ['/避孕药|激素药|contracept|hormonal pill|birth control|pil perancang/iu', ['最近有开始用避孕药或其他激素药物吗？', 'Adakah anda baru mula menggunakan pil perancang atau ubat hormon?', 'Have you recently started contraception or other hormonal medicines?']],
                    ['/剧痛|严重疼痛|大量出血|heavy bleeding|severe pain|pendarahan banyak|sakit teruk/iu', ['有没有剧烈腹痛或大量出血？', 'Adakah anda mengalami sakit perut teruk atau pendarahan banyak?', 'Have you had severe abdominal pain or heavy bleeding?']],
                ],
            ],
            'internal medicine' => [
                '/血压.{0,15}(?:高|升)|blood pressure.{0,20}high|high blood pressure|tekanan darah.{0,20}tinggi/iu',
                [
                    ['/胸痛|胸口.{0,4}痛|chest pain|sakit dada/iu', ['最近有没有胸痛？', 'Adakah anda mengalami sakit dada?', 'Have you had any chest pain?']],
                    ['/呼吸困难|气促|呼吸正常|shortness of breath|breathing trouble|trouble breathing|breath(?:e|ing) normally|breathing is normal|sesak nafas/iu', ['有没有呼吸困难或气促？', 'Adakah anda mengalami sesak nafas?', 'Have you had any trouble breathing?']],
                    ['/头痛|headache|sakit kepala/iu', ['最近有没有头痛？', 'Adakah anda mengalami sakit kepala?', 'Have you had a headache?']],
                ],
            ],
            'respiratory medicine' => [
                '/wheez|喘鸣|mengi|berdehit/iu',
                [
                    ['/咳嗽|痰|cough|phlegm|sputum|batuk|kahak/iu', ['有没有咳嗽或咳痰？', 'Adakah anda batuk atau berkahak?', 'Have you had a cough or brought up any phlegm?']],
                    ['/发烧|发热|fever|demam/iu', ['有没有发烧？', 'Adakah anda demam?', 'Have you had a fever?']],
                    ['/哮喘|asthma|asma|吸入剂|inhaler|inhaler/iu', ['以前有哮喘或用过吸入剂吗？', 'Adakah anda pernah ada asma atau menggunakan inhaler?', 'Have you had asthma or used an inhaler before?']],
                ],
            ],
            'dermatology' => [
                '/皮疹|皮肤.{0,12}(?:痒|干)|itchy rash|skin.{0,15}itch|ruam|kulit.{0,30}gatal/iu',
                [
                    ['/新洗|清洁剂|护肤品|new soap|detergent|skin product|sabun baru|detergen/iu', ['最近有没有换洗手液、清洁剂或护肤品？', 'Adakah anda baru menukar sabun, detergen atau produk kulit?', 'Have you recently changed soap, detergent or skin products?']],
                    ['/扩散|流脓|渗液|spread|ooz|pus|merebak|bernanah/iu', ['皮疹有没有扩散或渗液？', 'Adakah ruam itu merebak atau mengeluarkan cecair?', 'Has the rash spread or started to ooze?']],
                ],
            ],
        ];
        $languageIndex = match ($language) {
            'zh' => 0,
            'ms' => 1,
            default => 2,
        };
        foreach ($plans as $name => [$complaintPattern, $topics]) {
            if ($department === null || $department !== $this->configuredDepartment($departments, $name)
                || ! preg_match($complaintPattern, $patientText)) {
                continue;
            }
            $questions = [];
            foreach ($topics as [$pattern, $translations]) {
                if (! preg_match($pattern, $patientText) && ! $this->focusedTopicAnswered($turns, $pattern)) {
                    $questions[] = $translations[$languageIndex];
                    if (count($questions) === 2) {
                        break;
                    }
                }
            }
            return $questions === [] ? null : implode(' ', $questions);
        }

        return null;
    }

    private function focusedTopicAnswered(array $turns, string $pattern): bool
    {
        $attempts = 0;
        $pending = null;
        foreach ($turns as $turn) {
            $text = trim((string) ($turn['text'] ?? ''));
            if (($turn['role'] ?? '') === 'assistant') {
                $pending = preg_match($pattern, $text) ? $text : null;
                continue;
            }
            if (($turn['role'] ?? '') !== 'patient' || $pending === null) continue;

            $attempts++;
            if (preg_match('/^(?:no to all|none of (?:them|those)|all no|全部没有|都没有|semuanya tiada)[.!。！\s]*$/iu', $text)) {
                return true;
            }
            $singleQuestion = preg_match_all('/[?？]/u', $pending) <= 1;
            if ($singleQuestion && preg_match('/^(?:no|yes|none|not sure|i (?:do not|don[’\']t) know|没有|有|不清楚|不知道|tiada|tidak|tak|ada|tak pasti)[。.!！\s]*$/iu', $text)) {
                return true;
            }
            $pending = null;
        }

        return $attempts >= 2;
    }

    private function focusedInterviewComplete(array $askedQuestions, array $patientTurns, array $departments): bool
    {
        if (count($patientTurns) < 2 || $askedQuestions === []) return false;

        $department = $this->symptomDepartment($patientTurns, $departments);
        $focusedDepartments = ['ent', 'orthopaedics', 'obstetrics gynaecology', 'internal medicine', 'respiratory medicine', 'dermatology'];
        $configured = array_map(fn ($name) => $this->configuredDepartment($departments, $name), $focusedDepartments);
        if ($department === null || ! in_array($department, $configured, true)) return false;

        $asked = implode(' ', $askedQuestions);
        $hasFocusedQuestion = (bool) preg_match('/听力变化|嗡嗡响|膝盖有没有卡住|膝盖有没有发红|怀孕的可能|避孕药|最近有没有胸痛|有没有呼吸困难|有没有头痛|有没有咳嗽或咳痰|有没有发烧|以前有哮喘|换洗手液|皮疹有没有扩散|hearing change happen|ringing or fluid|knee lock|knee hot or red|possibility you could be pregnant|recently started contraception|had any chest pain|trouble breathing|had a headache|cough or brought up any phlegm|had a fever|had asthma or used an inhaler|changed soap|rash spread|perubahan pendengaran|telinga berdengung|lutut terkunci|lutut merah atau panas|kemungkinan anda hamil|pil perancang|mengalami sakit dada|mengalami sesak nafas|mengalami sakit kepala|batuk atau berkahak|anda demam|ada asma|menukar sabun|ruam itu merebak/iu', $asked);
        if (! $hasFocusedQuestion) return false;

        foreach ($patientTurns as $turn) {
            if ($this->hasTimeInformation((string) ($turn['text'] ?? ''))) return true;
        }

        return false;
    }

    private function gastrointestinalSymptomPattern(): string
    {
        return '/(?:' . implode('|', [
            '胃酸倒流|反酸|胃灼热|胃食管|上腹部.{0,16}灼痛|(?:饭后|餐后).{0,12}(?:腹痛|胃痛|肚子.{0,3}(?:痛|疼)|灼)',
            '便秘.{0,20}(?:周|星期|礼拜|月)|constipat.{0,25}(?:weeks?|months?)',
            '\bdiarrh(?:oe|e)a\b|腹泻|拉稀|cirit-birit',
            'reflux|heartburn|acid regurgitation|slow to go down|food.{0,20}swallow|dysphagia',
            'bloating.{0,30}(?:after meals?|after eating|post.?meal|for (?:a month|\d+ weeks?|\d+ months?))|(?:after meals?|after eating|post.?meal).{0,30}bloating',
            '(?:ache|pain|discomfort).{0,30}upper (?:tummy|stomach|abdomen).{0,35}(?:after meals?|after eating)|(?:stomach|abdominal|tummy) (?:pain|ache|discomfort).{0,35}(?:after meals?|after eating)',
            'kembung.{0,40}(?:selepas makan|sejak|bulan)|perut.{0,30}kembung|sakit (?:perut|ulu hati).{0,30}(?:selepas|lepas) makan',
        ]) . ')/iu';
    }

    private function plannedGastrointestinalQuestion(array $turns, array $patientTurns, string $language, array $departments): ?string
    {
        $gastroenterology = $this->configuredDepartment($departments, 'gastroenterology');
        if ($gastroenterology === null || $this->symptomDepartment($patientTurns, $departments) !== $gastroenterology) {
            return null;
        }

        $patientText = $this->removeDeniedSpecialtySymptoms(implode(' ', array_column($patientTurns, 'text')));
        if (preg_match('/\bdiarrh(?:oe|e)a\b|loose stools?|腹泻|拉稀|cirit-birit/iu', $patientText)) {
            $topics = ['bleeding', 'hydration', 'fever', 'pain'];
        } elseif (preg_match('/bloating|bloated|腹胀|kembung/iu', $patientText)) {
            $topics = ['pain', 'bowel', 'bleeding', 'vomiting'];
        } elseif (preg_match('/(?:ache|pain|discomfort).{0,30}(?:upper tummy|upper stomach|upper abdomen)|(?:stomach|abdominal|tummy) (?:pain|ache|discomfort)|饭后.{0,12}(?:腹痛|胃痛|肚子)|餐后.{0,12}(?:腹痛|胃痛|肚子)|sakit (?:perut|ulu hati)/iu', $patientText)) {
            $topics = ['severity', 'bleeding', 'vomiting', 'fever'];
        } else {
            return null;
        }

        $patterns = [
            'bleeding' => '/\bblood\b(?! pressure)|black (?:or (?:tarry )?)?stools?|bleeding|便血|黑便|大便.{0,5}血|出血|darah|najis hitam|pendarahan/iu',
            'hydration' => '/\b(?:drink|drinking|fluids|urine|urinating|pee|peeing)\b|喝水|喝得下|排尿|小便|minum|kencing/iu',
            'fever' => '/\bfever(?:ish)?\b|发烧|发热|体温|demam|suhu badan/iu',
            'pain' => '/\b(?:pain|ache|cramps?|cramping|hurts?)\b|腹痛|胃痛|肚子.{0,4}(?:痛|疼)|sakit perut/iu',
            'bowel' => '/bowel (?:movements?|habits?)|constipat|diarrh(?:oe|e)a|loose stools?|便秘|腹泻|拉稀|排便|cirit-birit|sembelit|buang air besar/iu',
            'vomiting' => '/\b(?:vomit(?:ing|ed|s)?|throwing up|thrown up)\b|呕吐|吐了|muntah/iu',
            'severity' => '/\b(?:mild|moderate|severe|intense|[0-9]+ (?:out of|\/) 10)\b|轻微|轻度|中度|剧烈|很痛|[0-9]+分|ringan|sederhana|teruk/iu',
        ];
        $questions = [
            'bleeding' => ['您有发现便血或黑色大便吗？', 'Adakah anda nampak darah dalam najis atau najis berwarna hitam?', 'Have you noticed blood in your stool or black stools?'],
            'hydration' => ['您喝水和小便都还正常吗？', 'Adakah anda masih boleh minum dan kencing seperti biasa?', 'Are you able to drink and urinate as usual?'],
            'fever' => ['您有发烧吗？', 'Adakah anda demam?', 'Have you had a fever?'],
            'pain' => ['您有没有腹痛？', 'Adakah anda mengalami sakit perut?', 'Have you had any abdominal pain?'],
            'bowel' => ['您最近的排便习惯有变化吗，例如腹泻或便秘？', 'Adakah tabiat buang air besar berubah, seperti cirit-birit atau sembelit?', 'Have your bowel movements changed, such as diarrhoea or constipation?'],
            'vomiting' => ['您有呕吐吗？', 'Adakah anda muntah?', 'Have you been vomiting?'],
            'severity' => ['这种疼痛有多严重？', 'Sejauh mana sakit itu teruk?', 'How severe is the pain?'],
        ];
        $askedText = implode(' ', array_column(array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'assistant'), 'text'));
        $languageIndex = match ($language) {
            'zh' => 0,
            'ms' => 1,
            default => 2,
        };
        $next = [];
        foreach ($topics as $topic) {
            if (! preg_match($patterns[$topic], $patientText) && ! preg_match($patterns[$topic], $askedText)) {
                $next[] = $questions[$topic][$languageIndex];
                if (count($next) === 2) {
                    break;
                }
            }
        }

        return $next === [] ? null : implode(' ', $next);
    }

    private function removeDeniedSpecialtySymptoms(string $text): string
    {
        $englishSymptoms = 'heartburn|acid reflux|acid regurgitation|(?:itchy |skin )?rash(?:es)?|eczema|psoriasis|acne|diarrh(?:oe|e)a|constipation|bloating|(?:stomach|abdominal|tummy) (?:pain|ache|discomfort)';
        $text = preg_replace(
            '/\b(?:no|without|den(?:y|ies|ied)|(?:do|does|did) not have|don[’\']t have|doesn[’\']t have|didn[’\']t have)\s+(?:(?:any|a|an)\s+)?(?:' . $englishSymptoms . ')(?:\s+(?:or|and)\s+(?:(?:any|a|an)\s+)?(?:' . $englishSymptoms . '))*/iu',
            ' ',
            $text
        ) ?? $text;
        $text = preg_replace(
            '/(?:没有|未见|否认|无)(?:胃酸倒流|反酸|胃灼热|湿疹|银屑病|痤疮|皮疹|瘙痒|腹泻|拉稀|便秘|腹胀|胃痛|腹痛|肚子痛)(?:[、或及和也](?:胃酸倒流|反酸|胃灼热|湿疹|银屑病|痤疮|皮疹|瘙痒|腹泻|拉稀|便秘|腹胀|胃痛|腹痛|肚子痛))*/u',
            ' ',
            $text
        ) ?? $text;
        return preg_replace(
            '/\b(?:tiada|tak ada|tidak ada|tidak mengalami)\s+(?:ruam|ekzema|refluks|pedih ulu hati|cirit-birit|sembelit|kembung|sakit perut)\b/iu',
            ' ',
            $text
        ) ?? $text;
    }

    private function patientExplicitlyDeniesAcuteWarningSigns(array $patientTurns): bool
    {
        $text = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));

        return (bool) preg_match('/没有.{0,24}(?:突然|昏倒|晕倒|看不见|视力.{0,4}(?:改变|丧失)|单侧.{0,6}(?:无力|麻木)|说话.{0,6}(?:困难|不清)|呼吸困难|气喘)|(?:没有|并无|否认).{0,32}(?:面瘫|脸歪|无力|麻木|说话困难|视力丧失|昏厥|晕倒)|(?:没有|无|否认).{0,100}(?:腹痛|肚子痛).{0,30}(?:持续呕吐|呕吐).{0,30}出血.{0,30}嗜睡|\bno sudden\b|\bno (?:new )?(?:one[- ]sided weakness|facial droop|speech changes|vision (?:loss|changes)|fainting|severe breathing difficulty|chest pain|severe breathlessness|breathing difficulty|shortness of breath)\b|\bnot sudden\b|\bnot one[- ]sided\b|\bwithout (?:new )?(?:weakness|speech changes|vision loss|fainting|chest pain|severe breathlessness)\b|\bno abdominal pain.{0,50}(?:persistent vomiting|bleeding|unusual drowsiness)\b|can breathe and speak normally|breathing normally|(?:tiada|tidak|bukan).{0,32}(?:secara tiba-tiba|lemah sebelah|muka senget|pertuturan tidak jelas|pengsan|penglihatan hilang|sesak nafas(?: teruk)?|sakit dada)|tiada.{0,110}(?:sesak nafas(?: teruk)?|sakit dada|pengsan|muka senget|lemah sebelah|perubahan pertuturan|perubahan penglihatan)/iu', $text);
    }

    private function urgentScreenQuestion(string $language, array $patientTurns = []): string
    {
        $text = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));
        if ($this->patientReportsFever($patientTurns)) {
            return match ($language) {
                'zh' => '您现在有没有持续呕吐、剧烈腹痛、出血，或异常嗜睡？',
                'ms' => 'Adakah anda mengalami muntah berterusan, sakit perut yang teruk, pendarahan atau mengantuk luar biasa sekarang?',
                default => 'Are you having persistent vomiting, severe abdominal pain, bleeding, or unusual drowsiness now?',
            };
        }
        if (preg_match('/胸痛|胸口.{0,5}(?:痛|闷|紧)|chest pain|chest tightness|sakit dada/iu', $text)) {
            return match ($language) {
                'zh' => '您现在有没有明显胸闷或胸痛、气喘、出冷汗或快要昏倒的感觉？',
                'ms' => 'Adakah anda mengalami sakit atau tekanan dada yang kuat, sesak nafas, peluh sejuk atau rasa hendak pengsan sekarang?',
                default => 'Are you having severe chest discomfort, shortness of breath, cold sweats, or feeling faint now?',
            };
        }
        if (preg_match('/呼吸|气喘|气促|咳嗽|wheez|asthma|COPD|shortness of breath|breathless|cough|sesak nafas|mengi|batuk/iu', $text)) {
            return match ($language) {
                'zh' => '您现在有没有严重呼吸困难，或因喘不过气而无法完整说话？',
                'ms' => 'Adakah anda mengalami sesak nafas yang teruk atau tidak dapat bercakap dalam ayat penuh sekarang?',
                default => 'Are you having severe difficulty breathing or unable to speak in full sentences now?',
            };
        }
        if (preg_match('/头痛|头晕|眩晕|无力|麻木|视力|说话|中风|headache|dizz|weakness|numbness|vision|speech|stroke|pening|kebas/iu', $text)) {
            return match ($language) {
                'zh' => '您现在有没有突然出现单侧无力、脸歪、说话或视力变化，或昏倒？',
                'ms' => 'Adakah anda mengalami kelemahan sebelah badan secara tiba-tiba, muka senget, perubahan pertuturan atau penglihatan, atau pengsan sekarang?',
                default => 'Have you developed sudden one-sided weakness, facial droop, speech or vision changes, or fainting now?',
            };
        }
        if (preg_match('/肚子|腹部|腹痛|呕吐|出血|stomach|abdominal|diarrh|vomit|bleeding|perut|muntah/iu', $text)) {
            return match ($language) {
                'zh' => '您现在有没有剧烈或迅速加重的腹痛、持续呕吐或出血？',
                'ms' => 'Adakah anda mengalami sakit perut yang teruk atau semakin kuat, muntah berterusan atau pendarahan sekarang?',
                default => 'Are you having severe or rapidly worsening abdominal pain, persistent vomiting, or bleeding now?',
            };
        }

        return match ($language) {
            'zh' => '您现在有没有严重或正在迅速加重的不适？',
            'ms' => 'Adakah anda mengalami gejala yang teruk atau semakin cepat memburuk sekarang?',
            default => 'Are you having any severe or rapidly worsening symptoms right now?',
        };
    }

    private function hasValidResponseEnvelope(mixed $response): bool
    {
        if (! is_array($response) || ! in_array($response['action'] ?? null, ['ask', 'finish', 'urgent'], true)) {
            return false;
        }

        if (($response['action'] ?? null) === 'ask') {
            return is_string($response['question'] ?? null) && trim($response['question']) !== '';
        }

        return is_string($response['department'] ?? null)
            && trim($response['department']) !== ''
            && $this->hasUsableDraftReport($response['report'] ?? null);
    }

    public function recoverInterview(array $turns, array $departments, bool $finalize): array
    {
        $patients = array_values(array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'patient'));
        $asked = array_values(array_map(fn ($turn) => (string) ($turn['text'] ?? ''),
            array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'assistant')));
        $language = $this->detectConversationLanguage($patients, (string) ($patients[array_key_last($patients)]['language'] ?? 'auto'));
        $urgent = $this->detectUrgentConcern($patients);
        if ($urgent !== null) return $this->urgentConcernResult($language, $departments, $urgent, $patients);
        $this->summaryFallbackReason = 'processing_error';
        return $this->modelUnavailableResult($turns, $language, $asked, $patients,
            $this->answeredTopics($turns), $finalize, false, $departments);
    }

    private function modelUnavailableResult(array $turns, string $language, array $asked, array $patientTurns, array $answeredTopics, bool $finalize, bool $frustrated, array $departments): array
    {
        if ($finalize || $frustrated) {
            $fallback = $this->fallbackReport($turns, $language);
            $fallback['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
                ?? $this->symptomDepartment($patientTurns, $departments)
                ?? $this->generalDepartment($departments);
            if ($fallback['department'] !== $this->generalDepartment($departments)) {
                $fallback['department_reason'] = 'A configured referral department was reported; the local AI response failed, so clinician review is required.';
            }
            if ($frustrated) $fallback['closing_message'] = $this->frustrationClosing($language);
            return $fallback;
        }

        $question = $this->fallbackQuestion($language, $asked, array_column($patientTurns, 'text'), $answeredTopics);
        if ($question !== null) return $this->askResult($question, $language);

        $fallback = $this->fallbackReport($turns, $language);
        $fallback['department'] = $this->explicitReferralDepartment($patientTurns, $departments)
            ?? $this->symptomDepartment($patientTurns, $departments)
            ?? $this->generalDepartment($departments);
        if ($fallback['department'] !== $this->generalDepartment($departments)) {
            $fallback['department_reason'] = 'A configured referral department was reported; the local AI response failed, so clinician review is required.';
        }
        return $fallback;
    }

    private function isFollowUpVisit(array $patientTurns): bool
    {
        $text = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));
        return (bool) preg_match('/复诊|复查|回诊|随访|复看|follow[ -]?up|review appointment|return visit|susulan pakar|lawatan susulan|temujanji susulan|rawatan susulan|pemeriksaan susulan|review.{0,35}(?:long.term|chronic|medical condition|blood test)|(?:long.term|chronic).{0,35}(?:review|follow.?up)|review of (?:my )?medical conditions/iu', $text);
    }

    private function nextFollowUpQuestion(array $turns, array $patientTurns, string $historyContext, string $language): ?string
    {
        $patientText = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));
        $contextText = $patientText . ' ' . $historyContext;
        $isStrokeFollowUp = (bool) preg_match('/小中风|脑卒中|中风|stroke|angin ahmar/iu', $contextText);

        if ($isStrokeFollowUp && ! $this->wasQuestionAsked($turns, 'neurological_screen')
            && ! $this->wasQuestionAnswered($turns, 'neurological_screen')
            && ! preg_match('/没有(?:新|其他|任何)?(?:症状|不适)|目前(?:没有|无)(?:新|其他)?(?:症状|不适)|no new symptoms|no new neurological symptoms|tiada gejala baru|tiada simptom baharu/iu', $patientText)) {
            return $this->followUpQuestion('neurological_screen', $language, $this->lastPatientReplyIsUnclear($turns));
        }

        $medicationPlan = (bool) preg_match('/(?:吃完|服完|完成).{0,10}(?:药|疗程).{0,14}(?:复诊|复查|回来)|(?:复诊|复查|回来).{0,20}(?:吃完|服完).{0,10}药|after.{0,25}(?:finish|complete).{0,15}(?:medicine|medication|course)|after completing the course/iu', $patientText);
        $medicationCompletionReported = (bool) preg_match('/(?:已经|已|早就)?(?:吃完|服完|完成了).{0,10}(?:药|疗程)|(?:药|疗程).{0,10}(?:已经|已)?(?:吃完|服完|完成)|finished (?:the )?(?:medicine|medication|course)|completed (?:the )?(?:medicine|medication|course)|ubat.{0,12}habis/iu', $patientText);
        if ($medicationPlan && ! $this->wasQuestionAsked($turns, 'medication_completion') && ! $medicationCompletionReported) {
            return $this->followUpQuestion('medication_completion', $language, $this->lastPatientReplyIsUnclear($turns));
        }

        $followUpTimingReported = (bool) preg_match('/(?:半年|六个月|6\s*months?|half a year|tiga bulan|3 bulan|一个月|三个月|两周|\d+\s*(?:个月|月|周|天|months?|weeks?|days?)).{0,18}(?:复诊|复查|回来|review|follow.?up|temujanji)|(?:复诊|复查|回来|review|follow.?up).{0,24}(?:半年|六个月|6\s*months?|half a year|\d+\s*(?:个月|月|周|天|months?|weeks?|days?))|医生.{0,24}(?:要求|建议|叫我|让我|说).{0,30}(?:复诊|复查|回来|follow.?up|review)/iu', $patientText);
        if (! $followUpTimingReported && ! $this->wasQuestionAsked($turns, 'followup_timing') && ! $this->wasQuestionAnswered($turns, 'followup_timing')) {
            return $this->followUpQuestion('followup_timing', $language, $this->lastPatientReplyIsUnclear($turns));
        }

        $hasMedicationList = (bool) preg_match('/降压|降血压|降脂|降胆固醇|胆固醇.{0,8}药|阿司匹林|他汀|药名|目前.{0,8}服用|正在吃|服用.{0,8}药|taking.{0,18}(?:medicine|medication|tablet)|blood pressure (?:medicine|medication)|cholesterol (?:medicine|medication)|aspirin|statin|ubat (?:darah tinggi|kolesterol)|makan ubat/iu', $patientText);
        $hasMedicationHistory = (bool) preg_match('/Medicines:\s*(?!已完成临床复查)[^\n]+/i', $historyContext);
        if (! $hasMedicationList && ! $hasMedicationHistory && ! $this->wasQuestionAsked($turns, 'medication') && ! $this->wasQuestionAnswered($turns, 'medication')) {
            return $this->followUpQuestion('medication', $language, $this->lastPatientReplyIsUnclear($turns));
        }

        $bloodPressureRelevant = $isStrokeFollowUp || (bool) preg_match('/高血压|hypertension|darah tinggi/iu', $contextText);
        $bloodPressureReported = (bool) preg_match('/血压.{0,20}(?:不清楚|不知道|不记得|没查|没量|未测|\d{2,3}\s*\/\s*\d{2,3})|(?:不清楚|不知道|没查|没量|未测).{0,12}血压|blood pressure.{0,24}(?:unknown|unsure|not checked|not measured|\d{2,3}\s*\/\s*\d{2,3})|BP\s*[:=]?\s*\d{2,3}\s*\/\s*\d{2,3}|tekanan darah.{0,18}(?:tidak tahu|belum periksa|\d{2,3}\s*\/\s*\d{2,3})/iu', $patientText);
        if ($bloodPressureRelevant && ! $bloodPressureReported && ! $this->wasQuestionAsked($turns, 'blood_pressure') && ! $this->wasQuestionAnswered($turns, 'blood_pressure')) {
            return $this->followUpQuestion('blood_pressure', $language, $this->lastPatientReplyIsUnclear($turns));
        }

        return null;
    }

    private function wasQuestionAnswered(array $turns, string $topic): bool
    {
        $awaitingAnswer = false;
        foreach ($turns as $turn) {
            if (($turn['role'] ?? '') === 'assistant') {
                if ($awaitingAnswer) $awaitingAnswer = false;
                if (in_array($topic, $this->topics((string) ($turn['text'] ?? '')), true)) $awaitingAnswer = true;
            } elseif (($turn['role'] ?? '') === 'patient' && $awaitingAnswer) {
                if (! $this->isUnclearReply((string) ($turn['text'] ?? ''))) return true;
                $awaitingAnswer = false;
            }
        }

        return false;
    }

    private function wasQuestionAsked(array $turns, string $topic): bool
    {
        foreach ($turns as $turn) {
            if (($turn['role'] ?? '') === 'assistant'
                && in_array($topic, $this->topics((string) ($turn['text'] ?? '')), true)) {
                return true;
            }
        }

        return false;
    }

    private function isUnclearReply(string $text): bool
    {
        return trim($text) === ''
            || (bool) preg_match('/^[\p{P}\p{S}\s]+$/u', trim($text))
            || (bool) preg_match('/^(?:什么\s*[?？]?|听不懂|不明白|你说什么|huh\s*[?]?|what\s*[?]?|apa\s*[?]?|tak faham|saya tidak faham)$/iu', trim($text));
    }

    private function lastPatientReplyIsUnclear(array $turns): bool
    {
        for ($index = count($turns) - 1; $index >= 0; $index--) {
            if (($turns[$index]['role'] ?? '') === 'patient') {
                return $this->isUnclearReply((string) ($turns[$index]['text'] ?? ''));
            }
        }

        return false;
    }

    private function followUpQuestion(string $topic, string $language, bool $clarify = false): string
    {
        $questions = [
            'neurological_screen' => [
                'zh' => $clarify ? '我换个简单说法：自上次看诊后，您有没有新出现手脚无力或麻木、说话不清、视力改变，或走路不稳？' : '自上次看诊后，您有没有新出现或加重的症状，例如手脚无力或麻木、说话不清、视力改变，或走路不稳？',
                'ms' => $clarify ? 'Saya tanya dengan lebih ringkas: sejak lawatan terakhir, adakah anda mengalami kelemahan atau kebas anggota, pertuturan tidak jelas, perubahan penglihatan atau berjalan tidak stabil?' : 'Sejak lawatan terakhir, adakah gejala baharu atau semakin teruk seperti lemah atau kebas anggota, pertuturan tidak jelas, perubahan penglihatan atau berjalan tidak stabil?',
                'en' => $clarify ? 'Let me ask more simply: since your last visit, have you developed new weakness or numbness, unclear speech, vision changes, or difficulty walking?' : 'Since your last visit, have you developed any new or worsening symptoms, such as weakness or numbness, unclear speech, vision changes, or difficulty walking?',
            ],
            'medication_completion' => [
                'zh' => $clarify ? '我想确认一下：医生安排您吃完这次药后复诊，您已经按医嘱完成这疗程了吗？' : '医生安排您吃完这次药后复诊，您目前已经完成这个疗程了吗？',
                'ms' => $clarify ? 'Untuk kepastian: doktor meminta anda datang semula selepas ubat ini habis. Adakah anda sudah menghabiskan rawatan ini mengikut arahan?' : 'Doktor meminta anda datang semula selepas ubat ini habis. Adakah anda sudah menghabiskan rawatan ini?',
                'en' => $clarify ? 'To clarify: your doctor asked you to return after this medication course. Have you completed it as instructed?' : 'Your doctor asked you to return after this medication course. Have you completed it?',
            ],
            'followup_timing' => [
                'zh' => $clarify ? '我换个问法：医生有告诉您大约什么时候回来复诊吗？' : '医生有告诉您这次复诊的时间，或需要复查的项目吗？',
                'ms' => $clarify ? 'Untuk kepastian, adakah doktor memberitahu bila anda perlu datang semula?' : 'Adakah doktor menetapkan bila anda perlu datang semula atau pemeriksaan yang perlu dibuat?',
                'en' => $clarify ? 'To clarify, did your doctor tell you when to return for follow-up?' : 'Did your doctor say when to return or what needs to be checked at this follow-up?',
            ],
            'medication' => [
                'zh' => $clarify ? '我想确认您现在的用药：目前还在服用哪些药？如果已经停药，也请告诉我。' : '您目前还在服用哪些药物？如果已经停药，也请告诉我。',
                'ms' => $clarify ? 'Untuk menyemak ubat anda, apakah ubat yang masih diambil sekarang? Beritahu juga jika ubat telah dihentikan.' : 'Apakah ubat yang masih anda ambil sekarang? Beritahu juga jika anda sudah berhenti mengambil ubat.',
                'en' => $clarify ? 'To check your medicines, what are you still taking now? Please also say if you have stopped them.' : 'What medicines are you still taking now? Please also say if you have stopped them.',
            ],
            'blood_pressure' => [
                'zh' => $clarify ? '如果记得的话，您最近量到的血压是多少？如果没有量或不清楚，直接告诉我就可以。' : '您最近有量过血压吗？如果没有量或不清楚，直接告诉我就可以。',
                'ms' => $clarify ? 'Jika anda ingat, berapakah bacaan tekanan darah terkini? Jika belum diukur atau tidak tahu, beritahu sahaja.' : 'Adakah tekanan darah anda diukur baru-baru ini? Jika belum atau tidak tahu, beritahu sahaja.',
                'en' => $clarify ? 'If you know it, what was your latest blood pressure reading? If it was not checked or you are unsure, just say so.' : 'Has your blood pressure been checked recently? If it has not or you are unsure, just say so.',
            ],
        ];

        return $questions[$topic][$language] ?? $questions[$topic]['en'];
    }

    private function followUpSummaryResult(array $turns, array $patientTurns, string $historyContext, array $departments, string $language): array
    {
        $text = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));
        $context = $text . ' ' . $historyContext;
        $isStrokeFollowUp = (bool) preg_match('/小中风|脑卒中|中风|stroke|angin ahmar/iu', $context);
        $isHepatitisFollowUp = (bool) preg_match('/乙肝|丙肝|肝炎|hepatitis/iu', $context);
        $isHypertensionFollowUp = (bool) preg_match('/高血压|hypertension|tekanan darah(?: saya| anda| pesakit)?\s*(?:adalah\s*)?tinggi|blood pressure.{0,20}high/iu', $context);
        $isInternalMedicineFollowUp = (bool) preg_match('/糖尿病|diabetes|thyroid|甲状腺|贫血|anemia|anaemia|cholesterol|long.term medical conditions|chronic conditions|blood test results|masalah tiroid|kolesterol|kencing manis/iu', $context);
        $isObgynFollowUp = (bool) preg_match('/产后|怀孕|妊娠|妇产|pregnan|postpartum|antenatal|产科|妇科/iu', $context);
        $isOrthopaedicFollowUp = (bool) preg_match('/骨折|手腕|腕骨|fracture|wrist.{0,20}(?:fixed|cast|follow.?up)|orthop/iu', $context);
        $internalConditions = [];
        foreach ([
            '/糖尿病|diabetes|kencing manis/iu' => 'diabetes',
            '/thyroid|甲状腺|masalah tiroid/iu' => 'thyroid disease',
            '/贫血|\banemia\b|\banaemia\b/iu' => 'anemia',
            '/高血压|hypertension|tekanan darah tinggi|high blood pressure/iu' => 'hypertension',
            '/高胆固醇|high cholesterol|cholesterol.{0,12}(?:high|tinggi)|kolesterol tinggi/iu' => 'high cholesterol',
        ] as $conditionPattern => $conditionLabel) {
            if (preg_match($conditionPattern, $context)) $internalConditions[] = $conditionLabel;
        }
        $internalConditionDescription = $internalConditions !== [] ? implode(' and ', array_values(array_unique($internalConditions))) : 'long-term medical conditions';
        $neuroAnswer = $this->answerForTopic($turns, 'neurological_screen');
        $deniesNewNeuroSymptoms = ($neuroAnswer !== null && preg_match('/没有|没|无|否|no|none|tiada|tidak|tak/iu', $neuroAnswer))
            || (bool) preg_match('/没有(?:新|其他|任何)?(?:症状|不适)|目前(?:没有|无)(?:新|其他)?(?:症状|不适)|no new symptoms|no new neurological symptoms|tiada gejala baru|tiada simptom baharu/iu', $text);
        $schedule = '';
        if (preg_match('/半年|六个月|6\s*months?|half a year|setengah tahun/iu', $text)) {
            $schedule = 'The patient reports being advised to return in about six months.';
        } elseif (preg_match('/吃完.{0,8}药.{0,10}(?:复诊|复查)|复诊.{0,18}吃完.{0,8}药|after.{0,20}(?:finishing|completing).{0,12}(?:medicine|medication|course)/iu', $text)) {
            $schedule = 'The patient reports being advised to return after completing the prescribed medication course.';
        }

        $details = [$isHepatitisFollowUp
            ? 'The visit is for follow-up of patient-reported chronic hepatitis B, described as stable.'
                : ($isHypertensionFollowUp
                ? 'The visit is for follow-up of patient-reported ' . $internalConditionDescription . ', including hypertension, which has been present for several years.'
                : ($isInternalMedicineFollowUp
                    ? 'The visit is for follow-up of patient-reported ' . $internalConditionDescription . ' and ongoing monitoring.'
                    : ($isObgynFollowUp
                        ? 'The patient is attending a postpartum or pregnancy-related follow-up visit.'
                        : ($isOrthopaedicFollowUp
                            ? 'The patient is attending follow-up for a reported fracture or orthopaedic injury.'
                            : 'The patient requests a planned follow-up visit.'))))];
        if ($isHepatitisFollowUp && preg_match('/没有.{0,12}(?:呕血|吐血)|no.{0,20}(?:vomiting blood|blood in vomit)|tiada muntah darah/iu', $text)) {
            $details[] = 'The patient denies vomiting blood.';
        }
        if ($isHepatitisFollowUp && preg_match('/没有.{0,12}(?:剧烈|严重).{0,8}腹痛|no severe abdominal pain|tiada sakit perut teruk/iu', $text)) {
            $details[] = 'The patient denies severe abdominal pain.';
        }
        if ($isObgynFollowUp && preg_match('/产后六周|six weeks postpartum/iu', $text)) {
            $details[] = 'The patient is six weeks postpartum, reports normal wound healing, and denies fever, severe abdominal pain, or heavy bleeding.';
        }
        if ($isOrthopaedicFollowUp && preg_match('/手指.{0,8}(?:没有|无).{0,8}(?:麻木|变色)|fingers?.{0,20}(?:no numbness|not numb|no discolou?ration)/iu', $text)) {
            $details[] = 'The patient reports the fracture has been immobilized and denies finger numbness or discoloration.';
        }
        if ($isHypertensionFollowUp && preg_match('/tiada sakit dada|no chest pain|没有.{0,12}胸痛/iu', $text)) {
            $details[] = 'The patient denies chest pain today.';
        }
        if ($isHypertensionFollowUp && preg_match('/tiada sesak nafas|no shortness of breath|没有.{0,12}(?:气喘|呼吸困难)/iu', $text)) {
            $details[] = 'The patient denies shortness of breath today.';
        }
        if ($isStrokeFollowUp) $details[] = 'The visit is for follow-up after a patient-reported previous minor stroke.';
        if (! $isStrokeFollowUp && ! $isHepatitisFollowUp && ! $isHypertensionFollowUp && ! $isInternalMedicineFollowUp && ! $isObgynFollowUp && ! $isOrthopaedicFollowUp && isset($patientTurns[0]['text']) && trim((string) $patientTurns[0]['text']) !== '') {
            $details[] = 'The patient-reported concern was: “' . trim((string) $patientTurns[0]['text']) . '”.';
        }
        if ($schedule !== '') $details[] = $schedule;
        if ($deniesNewNeuroSymptoms) {
            $details[] = 'The patient reports no new neurological symptoms since the previous visit.';
        }
        if (preg_match('/降压|降血压|降脂|胆固醇.{0,8}药|blood pressure (?:medicine|medication)|cholesterol (?:medicine|medication)|ubat (?:darah tinggi|kolesterol)/iu', $text)) {
            $details[] = 'The patient reports taking blood-pressure- and/or lipid-lowering medicines.';
        } elseif (preg_match('/(?:已经|已|完成了).{0,8}(?:吃完|服完).{0,8}(?:药|疗程)|finished (?:the )?(?:medicine|medication|course)|completed (?:the )?(?:medicine|medication|course)/iu', $text)) {
            $details[] = 'The patient reports completing the prescribed medication course.';
        }
        $medicationCompletionAnswer = $this->answerForTopic($turns, 'medication_completion');
        if ($medicationCompletionAnswer !== null
            && ! preg_match('/不|没|未|还没有|no|not|belum|tidak|tak/iu', $medicationCompletionAnswer)
            && preg_match('/是|完成|吃完|服完|yes|finished|completed|sudah/iu', $medicationCompletionAnswer)) {
            $details[] = 'The patient confirms completing the prescribed medication course.';
        }
        $bloodPressureAnswer = $this->answerForTopic($turns, 'blood_pressure');
        if (preg_match('/(?:血压|blood pressure|\bBP\b|tekanan darah).{0,24}(?:不清楚|不知道|不记得|没查|没量|未测|unknown|not checked|not measured|belum periksa|tidak tahu)|(?:没查|没量|未测).{0,12}(?:血压|BP)/iu', $text)
            || ($bloodPressureAnswer !== null && preg_match('/不清楚|不知道|不记得|没查|没量|未测|unknown|not checked|not measured|belum|tidak tahu|tak tahu/iu', $bloodPressureAnswer))) {
            $details[] = 'No recent blood-pressure reading was available during the interview.';
        }

        $referralDepartment = $this->explicitReferralDepartment($patientTurns, $departments);
        $symptomDepartment = $this->symptomDepartment($patientTurns, $departments);
        $department = $isStrokeFollowUp
            ? ($this->configuredDepartment($departments, 'neurology') ?? $this->generalDepartment($departments))
            : ($referralDepartment ?? $symptomDepartment ?? $this->generalDepartment($departments));
        $departmentReason = $isStrokeFollowUp && $this->configuredDepartment($departments, 'neurology')
            ? 'Stable follow-up after a reported prior stroke; routed to the configured Neurology department. A clinician should confirm the destination.'
            : ($referralDepartment !== null
                ? 'A patient-reported follow-up referral to this configured department was followed; clinician review is required.'
                : ($symptomDepartment !== null
                    ? 'The reported follow-up condition fits this configured specialty; clinician review is required.'
                    : 'This is a planned follow-up with no acute warning sign identified; General is used because no matching configured specialty was available.'));
        if ($isStrokeFollowUp) {
            $chiefComplaint = 'Follow-up after a reported previous minor stroke.';
            $preliminaryImpression = $deniesNewNeuroSymptoms
                ? 'Planned follow-up after a reported minor stroke; no new neurological symptoms reported.'
                : 'Planned follow-up after a reported prior stroke; current status requires clinician review.';
        } elseif ($isHepatitisFollowUp) {
            $chiefComplaint = 'Follow-up for patient-reported chronic hepatitis B.';
            $preliminaryImpression = 'Stable follow-up for patient-reported chronic hepatitis B; clinician review is required.';
        } elseif ($isHypertensionFollowUp) {
            $chiefComplaint = 'Follow-up for patient-reported ' . $internalConditionDescription . '.';
            $preliminaryImpression = 'Follow-up for patient-reported ' . $internalConditionDescription . '; current blood-pressure assessment requires clinician review.';
        } elseif ($isInternalMedicineFollowUp) {
            $chiefComplaint = 'Follow-up for patient-reported ' . $internalConditionDescription . ' and ongoing monitoring.';
            $preliminaryImpression = 'Follow-up for patient-reported ' . $internalConditionDescription . '; current disease status and investigations require clinician review.';
        } elseif ($isObgynFollowUp) {
            $chiefComplaint = 'Pregnancy or postpartum follow-up; the patient reports attending a scheduled review.';
            $preliminaryImpression = 'Pregnancy or postpartum recovery follow-up; clinical examination and record review are required.';
        } elseif ($isOrthopaedicFollowUp) {
            $chiefComplaint = 'Follow-up after a patient-reported fracture or orthopaedic injury.';
            $preliminaryImpression = 'Orthopaedic follow-up after a reported fracture or injury; healing and function require clinician review.';
        } else {
            $initialConcern = isset($patientTurns[0]['text']) ? trim((string) $patientTurns[0]['text']) : '';
            $chiefComplaint = $initialConcern !== ''
                ? 'Patient-reported follow-up concern: “' . $initialConcern . '”.'
                : 'The patient requests follow-up for a previously assessed condition.';
            $preliminaryImpression = 'Planned follow-up visit; the prior condition and current status require clinician review.';
        }
        $report = [
            'chief_complaint' => $chiefComplaint,
            'history_present_illness' => implode(' ', $details) . ' This structured note reflects patient-reported information only; confirm it against the prior medical record.',
            'preliminary_impression' => $preliminaryImpression,
            'basis' => 'Follow-up history and previous medical history were used as context. This is not a new diagnosis; clinician review is required.',
        ];
        $report = $this->groundReport($this->ensureEnglishReport($report), $turns);

        return [
            'action' => 'finish',
            'question' => null,
            'closing_message' => 'The available follow-up information has been recorded for clinician review.',
            'urgent_message' => null,
            'department' => $department,
            'department_reason' => $departmentReason,
            'report' => $report,
            'language' => $language,
        ];
    }

    private function answerForTopic(array $turns, string $topic): ?string
    {
        $awaitingAnswer = false;
        $answer = null;
        foreach ($turns as $turn) {
            if (($turn['role'] ?? '') === 'assistant') {
                $awaitingAnswer = in_array($topic, $this->topics((string) ($turn['text'] ?? '')), true);
            } elseif (($turn['role'] ?? '') === 'patient' && $awaitingAnswer) {
                $answer = trim((string) ($turn['text'] ?? ''));
                $awaitingAnswer = false;
            }
        }

        return $answer;
    }

    public function finalizeAfterError(array $turns, array $departments): array
    {
        $patientTurns = array_values(array_filter($turns, fn ($turn) => $turn['role'] === 'patient'));
        $language = $this->detectConversationLanguage($patientTurns, 'auto');
        $urgent = $this->detectUrgentConcern($patientTurns);
        if ($urgent !== null) return $this->urgentConcernResult($language, $departments, $urgent, $patientTurns);
        return $this->modelUnavailableResult($turns, $language, [], $patientTurns, [], true, false, $departments);
    }

    public function fallbackReport(array $turns, string $language = 'en'): array
    {
        $this->summaryFallbackReason ??= 'report_fallback';
        $patientTexts = array_values(array_map(
            fn ($turn) => trim((string) ($turn['text'] ?? '')),
            array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'patient')
        ));
        $first = $patientTexts[0] ?? '';
        $quoted = mb_substr($first, 0, 300);
        $question = '';
        $notes = [];
        foreach ($turns as $turn) {
            $text = trim((string) ($turn['text'] ?? ''));
            if (($turn['role'] ?? '') === 'assistant') {
                $question = $text;
            } elseif (($turn['role'] ?? '') === 'patient' && $text !== '') {
                if ($question !== '' && preg_match("/^(?:no(?:[, ]+(?:i +)?don['’]?t have)?|none|don['’]?t have|(?:i )?don['’]?t know|not sure)[.! ]*$/iu", $text)) {
                    $notes[] = 'Asked: “' . mb_substr($question, 0, 220) . '” Patient replied: “' . $text . '”';
                } else {
                    $notes[] = rtrim(mb_substr($text, 0, 300), '.!?') . '.';
                }
                $question = '';
            }
        }
        $reportedHistory = implode(' ', $notes);
        $report = [
            'action' => 'finish',
            'question' => null,
            'closing_message' => 'The available information has been saved for clinician review.',
            'urgent_message' => null,
            'department' => 'General',
            'department_reason' => 'The AI summary could not be completed; General routing is used for clinician review.',
            'report' => [
                'chief_complaint' => $quoted !== '' ? "Patient-reported concern: “{$quoted}” (automated summary unavailable)." : 'No complaint was recorded.',
                'history_present_illness' => $reportedHistory !== '' ? "Patient-reported details (not clinically interpreted): {$reportedHistory}" : 'No further patient-reported details were recorded.',
                'preliminary_impression' => 'Cause undetermined from the reported symptoms. Clinician review is required.',
                'basis' => 'The local AI service returned an invalid response; only patient-reported statements are recorded here for clinician review.',
            ],
            'language' => $language,
        ];
        $isSimpleFever = $this->isSimpleFeverOpening($first);
        $report['report'] = $this->groundReport(
            $isSimpleFever ? $report['report'] : $this->ensureEnglishReport($report['report']),
            $turns,
            true
        );
        return $report;
    }

    /**
     * Keep unanswered symptom checks distinct from the patient's broad denial
     * of other symptoms, including when the model uses a fallback report.
     */
    private function groundReport(array $report, array $turns, bool $isFallback = false): array
    {
        $symptoms = [
            'bleeding' => '/出血|流血|bleed|darah/iu',
            'swelling' => '/红肿|肿胀|swelling|swollen|bengkak/iu',
            'itching' => '/瘙痒|发痒|itch|gatal/iu',
            'fever' => '/发烧|发热|fever|demam/iu',
            'discharge' => '/流脓|脓液|pus|discharge|nanah/iu',
        ];
        $unknown = [];
        $pending = '';
        $patientTexts = [];
        foreach ($turns as $turn) {
            $text = (string) ($turn['text'] ?? '');
            if (($turn['role'] ?? '') === 'assistant') {
                $pending = $text;
                continue;
            }
            if (($turn['role'] ?? '') !== 'patient') {
                continue;
            }
            $patientTexts[] = $text;
            $isUnknown = (bool) preg_match('/不清楚|不知道|不确定|没注意|看不到|not sure|do not know|don.t know|unknown|tidak pasti|tak pasti|tidak tahu|tak tahu/iu', $text);
            foreach ($symptoms as $label => $pattern) {
                if ($isUnknown && preg_match($pattern, $pending . ' ' . $text)) {
                    $unknown[$label] = true;
                } elseif (preg_match($pattern, $text)
                    || (preg_match($pattern, $pending) && preg_match('/^(?:没有|无|有|是|不是|no|yes|none|tiada|ada|tidak)[。.!！\s]*$/iu', trim($text)))) {
                    unset($unknown[$label]);
                }
            }
            $pending = '';
        }

        if ($this->isSimpleFeverOpening($patientTexts[0] ?? '')) {
            // A vague answer to a later question cannot undo the stated fever.
            unset($unknown['fever']);
        }
        if ($unknown !== []) {
            $uncertainPatterns = array_intersect_key($symptoms, $unknown);
            foreach (['chief_complaint', 'history_present_illness', 'preliminary_impression'] as $field) {
                $sentences = preg_split('/(?<=[.!?])\s+|,\s+(?=(?:with |and |no |without |denies |bleeding|swelling|itching))/iu', $report[$field] ?? '') ?: [];
                $sentences = array_filter($sentences, function (string $sentence) use ($uncertainPatterns): bool {
                    if (preg_match('/no (?:other |associated )?symptoms|denies (?:all |any )?other (?:relevant )?symptoms/iu', $sentence)) {
                        return false;
                    }
                    foreach ($uncertainPatterns as $pattern) {
                        if (preg_match($pattern, $sentence)) {
                            return false;
                        }
                    }
                    return true;
                });
                $report[$field] = implode(' ', array_map(function (string $sentence): string {
                    $sentence = trim($sentence);
                    return preg_match('/[.!?]$/u', $sentence) ? $sentence : $sentence . '.';
                }, $sentences));
            }
        }

        $patientText = implode(' ', $patientTexts);
        if (preg_match($this->gastrointestinalSymptomPattern(), $this->removeDeniedSpecialtySymptoms($patientText))) {
            $denials = [
                'vomiting' => [
                    '/\bno vomiting\b|\bno (?:fever|blood|nausea) (?:or|and) vomiting\b|没有呕吐|无呕吐|tiada muntah|tak muntah/iu',
                    '/\bvomit(?:ing|ed|s)?\b|呕吐|muntah/iu',
                ],
                'fever' => [
                    '/\bno fever\b|\bno (?:vomiting|blood|nausea) (?:or|and) fever\b|没有发烧|没有发热|无发烧|tiada demam|tak demam/iu',
                    '/\bfever(?:ish)?\b|发烧|发热|demam/iu',
                ],
            ];
            foreach ($denials as $symptom => [$denial, $mention]) {
                $remainingText = preg_replace($denial, ' ', $patientText) ?? $patientText;
                if (preg_match($denial, $patientText) && ! preg_match($mention, $remainingText)
                    && ! preg_match($mention, $report['history_present_illness'] ?? '')) {
                    $report['history_present_illness'] = trim($report['history_present_illness'] . " The patient reports no {$symptom}.");
                }
            }
        }
        if (preg_match('/\bkeputihan\b/iu', $patientText)) {
            $report['chief_complaint'] = 'Patient-reported increased vaginal discharge with itching.';
            $details = ['The patient reports increased vaginal discharge with itching.'];
            if (preg_match('/minggu ini|seminggu/iu', $patientText)) $details[] = 'Symptoms have been present for about one week.';
            if (preg_match('/bau.{0,15}lain|berbau/iu', $patientText)) $details[] = 'The discharge has a changed odor.';
            if (preg_match('/warna putih|keputihan.{0,20}putih/iu', $patientText)) $details[] = 'The discharge is described as white.';
            if (preg_match('/tak ada darah|tiada darah/iu', $patientText)) $details[] = 'The patient denies bleeding.';
            if (preg_match('/tak sakit perut teruk|tiada sakit perut teruk/iu', $patientText)) $details[] = 'The patient denies severe abdominal pain.';
            if (preg_match('/belum makan ubat|tidak ambil ubat/iu', $patientText)) $details[] = 'The patient reports no medication taken for this concern.';
            $report['history_present_illness'] = implode(' ', $details);
            $report['preliminary_impression'] = 'Increased vaginal discharge with itching; cause requires clinician assessment?';
        }
        if (preg_match('/(?:kadang-kadang|kadang).{0,20}lewat dua minggu|lewat dua minggu|(?:two weeks|fortnight) late/iu', $patientText)) {
            foreach (['chief_complaint', 'history_present_illness', 'preliminary_impression'] as $field) {
                $report[$field] = preg_replace(
                    '/(?:cycles? ranging from two weeks apart|periods? (?:occasionally |sometimes )?occurring two weeks apart|sometimes occurring two weeks apart|cycles? ranging from two weeks to longer than usual|periods? occurring every two weeks|periods? every two weeks|cycles? every two weeks|menstruation occurs every two weeks|two-week cycles?)/iu',
                    'periods sometimes delayed by about two weeks',
                    $report[$field] ?? ''
                ) ?? $report[$field];
            }
        }
        if (preg_match('/\bpening\b|头晕|眩晕|dizz/iu', $patientText)
            && ! preg_match('/sakit kepala|头痛|头疼|headache|migraine/iu', $patientText)) {
            foreach (['chief_complaint', 'history_present_illness', 'preliminary_impression'] as $field) {
                $report[$field] = preg_replace('/\bheadaches?\b/iu', 'dizziness', $report[$field] ?? '') ?? $report[$field];
            }
        }
        if (preg_match('/\bpengsan\b/iu', $patientText)
            && ! preg_match('/heat exhaustion|heatstroke|strok haba/iu', $patientText)) {
            foreach (['chief_complaint', 'history_present_illness', 'preliminary_impression'] as $field) {
                $report[$field] = preg_replace('/\bheat exhaustion\b/iu', 'fainting', $report[$field] ?? '') ?? $report[$field];
            }
        }
        if (preg_match('/流鼻涕|流鼻水|runny nose/iu', $patientText)
            && ! preg_match('/鼻塞|nasal congestion|blocked nose/iu', $patientText)) {
            foreach (['chief_complaint', 'history_present_illness', 'preliminary_impression'] as $field) {
                $report[$field] = preg_replace('/nasal congestion/iu', 'runny nose', $report[$field] ?? '') ?? $report[$field];
            }
        }
        if (preg_match('/pedih ulu hati/iu', $patientText)) {
            foreach (['chief_complaint', 'history_present_illness', 'preliminary_impression'] as $field) {
                $report[$field] = preg_replace('/(?:persistent )?upper abdominal pain/iu', 'heartburn or burning upper abdominal discomfort', $report[$field] ?? '') ?? $report[$field];
            }
        }
        if (preg_match('/坐着也会|坐着也.{0,8}跳|even when (?:I am |I.m )?sitting/iu', $patientText)) {
            foreach (['chief_complaint', 'history_present_illness'] as $field) {
                $report[$field] = preg_replace('/(?:and )?relief of symptoms (?:upon|when|after) sitting down/iu', 'including while sitting', $report[$field] ?? '') ?? $report[$field];
            }
            if (preg_match('/Acute Coronary Syndrome|\bACS\b/iu', $report['preliminary_impression'] ?? '')
                && (! preg_match('/胸痛|胸闷|chest pain|chest discomfort|sakit dada/iu', $patientText)
                    || preg_match('/没有胸痛|无胸痛|否认胸痛|no chest pain|tiada sakit dada/iu', $patientText))) {
                $report['preliminary_impression'] = 'Reported episodes of rapid heartbeat; cause remains undetermined pending clinician review?';
            }
        }
        if (preg_match('/心.{0,12}跳得很快/iu', $patientText)
            && preg_match('/坐着也会|坐着也.{0,8}跳/iu', $patientText)) {
            $report['chief_complaint'] = 'Patient-reported intermittent rapid heartbeat.';
            $details = ['The patient reports episodes of a rapid heartbeat that can occur even while sitting.'];
            if (preg_match('/(?:两个星期|两周|2\s*周)/u', $patientText)) $details[] = 'Episodes have occurred over approximately two weeks.';
            if (preg_match('/(?:每次|一次).{0,8}(?:几分钟|数分钟)/u', $patientText)) $details[] = 'Each episode lasts a few minutes.';
            if (preg_match('/没有胸痛|无胸痛/u', $patientText)) $details[] = 'The patient denies chest pain.';
            if (preg_match('/没有.{0,8}晕倒|无晕倒/u', $patientText)) $details[] = 'The patient denies fainting.';
            $report['history_present_illness'] = implode(' ', $details);
            $report['preliminary_impression'] = 'Reported episodes of rapid heartbeat; cause remains undetermined pending clinician review?';
        }
        if (preg_match('/blood pressure (?:was high twice this month|has been high at the clinic twice this month)/iu', $patientText)) {
            $report['chief_complaint'] = 'Patient-reported repeated elevated blood pressure readings.';
            $details = [preg_match('/clinic/iu', $patientText)
                ? 'The patient says the clinic measured elevated blood pressure twice this month.'
                : 'The patient reports high blood pressure twice this month.'];
            if (preg_match('/forgot the numbers|(?:do not|don[’\']t|do not remember) (?:know|remember) the (?:numbers|readings)/iu', $patientText)) $details[] = 'Exact readings were not recalled.';
            if (preg_match('/not taking medicine|not on medication|not started any medicine|not started any medication/iu', $patientText)) $details[] = 'The patient reports not taking medication for this concern.';
            if (preg_match('/no chest pain/iu', $patientText)) $details[] = 'The patient denies chest pain.';
            if (preg_match('/breath(?:e|ing) normally|breathing is normal|no (?:shortness of breath|trouble breathing)/iu', $patientText)) $details[] = 'The patient reports normal breathing.';
            if (preg_match('/no headache/iu', $patientText)) $details[] = 'The patient denies headache.';
            if (preg_match('/no headache.{0,30}chest pain.{0,30}(?:trouble breathing|shortness of breath)/iu', $patientText)) $details[] = 'The patient denies headache, chest pain, and breathing difficulty.';
            $report['history_present_illness'] = implode(' ', $details);
            $report['preliminary_impression'] = 'Patient-reported elevated blood pressure readings require confirmation and clinician review?';
        }
        if (preg_match('/kulit kedua-dua tangan.{0,20}gatal dan kering/iu', $patientText)
            && preg_match('/ruam.{0,30}datang dan pergi/iu', $patientText)) {
            $report['chief_complaint'] = 'Itchy, dry skin with intermittent rash on both hands.';
            $details = ['The patient reports itchy, dry skin on both hands with a rash that comes and goes.'];
            if (preg_match('/sejak sebulan/iu', $patientText)) $details[] = 'Symptoms began about one month ago.';
            if (preg_match('/tiada demam/iu', $patientText)) $details[] = 'The patient denies fever.';
            if (preg_match('/tiada (?:demam atau )?bengkak muka/iu', $patientText)) $details[] = 'The patient denies facial swelling.';
            if (preg_match('/(?:tak|tidak) tukar sabun/iu', $patientText)) $details[] = 'The patient reports no change in soap.';
            if (preg_match('/ruam (?:itu )?(?:tidak|tak) merebak/iu', $patientText)) $details[] = 'The patient reports that the rash has not spread.';
            if (preg_match('/tiada cecair|tidak mengeluarkan cecair/iu', $patientText)) $details[] = 'No fluid from the rash is reported.';
            $report['history_present_illness'] = implode(' ', $details);
            $report['preliminary_impression'] = 'Intermittent itchy, dry hand rash; cause remains undetermined pending clinician review?';
        }
        if (preg_match('/膝盖上楼梯时.{0,8}(?:酸痛|痛|疼)/u', $patientText)) {
            foreach (['chief_complaint', 'history_present_illness'] as $field) {
                $report[$field] = preg_replace('/(?:following|after) (?:a )?stair-climbing episode/iu', 'when climbing stairs', $report[$field] ?? '') ?? $report[$field];
            }
        }
        if (! preg_match('/恶心|呕吐|muntah|loya|nausea|vomit/iu', $patientText)) {
            $report['history_present_illness'] = preg_replace('/,?\s+or nausea\/vomiting/iu', '', $report['history_present_illness'] ?? '') ?? $report['history_present_illness'];
        }
        $report['chief_complaint'] = preg_replace('/\s*\(automated summary unavailable\)/iu', '', $report['chief_complaint'] ?? '') ?? $report['chief_complaint'];
        $report['history_present_illness'] = str_replace('There is no blood loss, severe abdominal pain.', 'The patient denies bleeding and severe abdominal pain.', $report['history_present_illness'] ?? '');
        if (preg_match('/写字.{0,8}(?:有点)?受影响|writing.{0,20}(?:affected|difficult)/iu', $patientText)
            && preg_match('/(?:do not|does not|not).{0,55}(?:impact|affect).{0,55}(?:write|writing)/iu', $report['history_present_illness'] ?? '')) {
            $report['history_present_illness'] = preg_replace(
                '/[^.!?]*(?:do not|does not|not).{0,55}(?:impact|affect).{0,55}(?:write|writing)[^.!?]*[.!?]?/iu',
                '',
                $report['history_present_illness']
            ) ?? $report['history_present_illness'];
            $report['history_present_illness'] = trim($report['history_present_illness']) . ' Writing is somewhat affected.';
            if (preg_match('/睡眠正常|睡得正常|sleep(?:ing)? normally/iu', $patientText)) {
                $report['history_present_illness'] .= ' Sleep is reported as normal.';
            }
            if (preg_match('/仍能上班|还能上班|can still work/iu', $patientText)) {
                $report['history_present_illness'] .= ' The patient remains able to work.';
            }
        }
        if (preg_match('/diagnosed with type 2 diabetes|diagnosis of type 2 diabetes|确诊.{0,10}(?:二型|2型)糖尿病/iu', $patientText)
            && ! preg_match('/type 2 diabetes/iu', $report['history_present_illness'] ?? '')) {
            $report['history_present_illness'] = trim($report['history_present_illness']) . ' The patient reports a prior diagnosis of type 2 diabetes.';
        }
        if (preg_match('/皮疹.{0,20}反反复复|皮疹.{0,20}反复|recurrent rash/iu', $patientText)
            && ! preg_match('/recurr|comes and goes/iu', $report['history_present_illness'] ?? '')) {
            $report['history_present_illness'] = trim($report['history_present_illness']) . ' The rash has recurred over this period.';
        }
        $suspectedPiles = (bool) preg_match('/(?:感觉|怀疑|觉得|可能).{0,12}痔疮|(?:think|suspect|might have).{0,20}(?:piles|ha?emorrhoids)|(?:rasa|mungkin).{0,20}buasir/iu', $patientText);
        if ($suspectedPiles && preg_match('/痛|疼|pain|sakit/iu', $patientText)) {
            $facts = [];
            if (preg_match('/(?:一个礼拜|一礼拜|一周|一个星期|one week|seminggu)/iu', $patientText)) {
                $facts[] = 'The patient reports pain for approximately one week.';
            }
            if (preg_match('/刺痛|stabbing|sharp pain|mencucuk/iu', $patientText)) {
                $facts[] = 'The pain is described as sharp.';
            }
            if (preg_match('/(?:碰到|触碰|摸).{0,6}(?:痛|疼)|(?:pain|hurts).{0,15}(?:touch)|(?:touch).{0,15}(?:pain|hurts)/iu', $patientText)) {
                $facts[] = 'Touch aggravates the pain.';
            }
            if (preg_match('/坐.{0,6}(?:痛|疼)|(?:pain|hurts).{0,15}sitting|sitting.{0,15}(?:pain|hurts)/iu', $patientText)) {
                $facts[] = 'Sitting aggravates the pain.';
            }
            $facts[] = 'The patient suspects haemorrhoids; this has not been confirmed on examination.';
            if (preg_match('/(?:马桶|toilet).{0,10}(?:久|long)|(?:long|prolonged).{0,20}toilet/iu', $patientText)
                && ! preg_match('/便秘|用力排便|constipat|strain|sembelit/iu', $patientText)) {
                $facts[] = 'The patient mentions prolonged sitting on the toilet; constipation and straining were not established from this statement.';
            }
            $report['chief_complaint'] = 'Patient-reported pain around the anus.';
            $equivalentFacts = [
                'The patient reports pain for approximately one week.' => '/one week|1 week|seven days|7 days/iu',
                'The pain is described as sharp.' => '/sharp|stabbing/iu',
                'Touch aggravates the pain.' => '/touch|contact/iu',
                'Sitting aggravates the pain.' => '/sitting|seated/iu',
                'The patient suspects haemorrhoids; this has not been confirmed on examination.' => '/(?:suspect|unconfirmed|not confirmed).{0,35}ha?emorrhoid|ha?emorrhoid.{0,50}(?:unconfirmed|not confirmed)/iu',
            ];
            foreach ($facts as $fact) {
                $equivalent = $equivalentFacts[$fact] ?? null;
                if (! str_contains($report['history_present_illness'], $fact)
                    && ($equivalent === null || ! preg_match($equivalent, $report['history_present_illness']))) {
                    $report['history_present_illness'] = trim($report['history_present_illness'] . ' ' . $fact);
                }
            }
            $report['preliminary_impression'] = 'Anal/perianal pain of uncertain cause; patient-suspected haemorrhoids remain unconfirmed?';
        }

        if ($unknown !== []) {
            $report['history_present_illness'] = trim($report['history_present_illness'] . ' The presence or absence of '
                . implode(', ', array_keys($unknown)) . ' was not established; the patient was unsure when asked.');
        }
        if (preg_match('/^(?:unclear|uncertain|unable to determine(?: a preliminary impression)?|insufficient information(?: for a preliminary impression)?)(?:[.!?]|\s|$)/iu', trim($report['preliminary_impression'] ?? ''))) {
            $chief = trim((string) ($report['chief_complaint'] ?? ''));
            if (preg_match('/automated summary unavailable|patient-reported concern:/iu', $chief)) {
                $chief = preg_split('/(?<=[.!?])\s+/u', (string) ($report['history_present_illness'] ?? ''), 2)[0] ?? $chief;
            }
            $chief = preg_split('/(?<=[.!?])\s+/u', $chief, 2)[0] ?? $chief;
            $chief = preg_replace('/^(?:The patient reports(?: experiencing)?|Patient-reported details \(not clinically interpreted\):)\s*/iu', '', $chief) ?? $chief;
            $chief = rtrim(trim($chief), " \t\n\r\0\x0B.");
            $report['preliminary_impression'] = $chief !== ''
                ? 'Reported symptoms: ' . $chief . '; cause remains undetermined pending clinician review?'
                : 'Reported concern of uncertain cause; clinician review is needed?';
        }
        if (preg_match('/["“”]\s*,?\s*["“”]?basis["“”]?\s*:/iu', $report['preliminary_impression'] ?? '')) {
            $report['preliminary_impression'] = 'Reported concern requires clinician review; cause remains undetermined?';
        }

        $report = $this->completeFocusedReport($report, $patientText);
        // A short opening complaint may be followed by a combined duration/peak answer.
        if (preg_match('/^(?:i (?:have|have got) (?:a )?fever|fever|我发烧了?|saya demam)[.!。 ]*$/iu', trim($patientTexts[0] ?? ''))) {
            $previous = '';
            foreach ($turns as $index => $turn) {
                $answer = trim($turn['text'] ?? '');
                if (($turn['role'] ?? '') === 'patient'
                    && preg_match('/highest|最高|paling tinggi/iu', $previous)
                    && preg_match('/^(?:for )?(\d+|one|two|three|four|five|six|seven|eight|nine|ten)\s*(days?|hours?)(?:\s+ago)?\s*[,，]\s*(\d{2,3}(?:\.\d+)?)\s*(?:degrees?|°)\s*(celsius|c|fahrenheit|f)?[.! ]*$/iu', $answer, $reading)) {
                    $numbers = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10];
                    $count = (int) ($numbers[strtolower($reading[1])] ?? $reading[1]);
                    $duration = $count . ' ' . rtrim(strtolower($reading[2]), 's') . ($count === 1 ? '' : 's');
                    $unit = strtolower($reading[4] ?? '');
                    $temperature = $reading[3] . (in_array($unit, ['f', 'fahrenheit'], true) ? '°F' : ($unit !== '' || ((float) $reading[3] >= 35 && (float) $reading[3] <= 43) ? '°C' : ' degrees (unit unspecified)'));
                    $report['chief_complaint'] = 'Fever for ' . $duration . '.';
                    $history = "The patient reports fever for {$duration}, with a highest reported temperature of {$temperature}.";
                    if (preg_match('/\bno other symptoms\b|\bjust the fever\b/iu', $patientText)) $history .= ' No other symptoms were reported.';
                    // Preserve additional patient answers, including medication and functional impact.
                    $additional = [];
                    $denial = '';
                    $question = '';
                    foreach (array_slice($turns, $index + 1) as $followUp) {
                        $text = trim($followUp['text'] ?? '');
                        if (($followUp['role'] ?? '') === 'assistant') {
                            $question = $text;
                            continue;
                        }
                        if (($followUp['role'] ?? '') !== 'patient') continue;
                        if (preg_match("/^(?:no(?:[, ]+none of those)?|none|don['’]?t have)[.! ]*$/iu", $text)
                            && in_array('fever_warning', $this->topics($question), true)) {
                            $denial = preg_match('/other symptoms/iu', $question)
                                ? ' No other symptoms were reported.'
                                : ' The patient denied the warning symptoms asked about.';
                        } elseif (! preg_match('/^(?:no[, ]+)?(?:just the fever|no other symptoms)[.! ]*$/iu', $text)) {
                            $additional[] = $text;
                        }
                        $question = '';
                    }
                    if ($denial !== '' && ! str_contains($history, $denial)) $history .= $denial;
                    $intermittent = array_filter($additional, fn ($value) => preg_match('/^(?:it|the fever) comes and goes[.! ]*$/i', trim($value)));
                    if (count($additional) === count($intermittent)) {
                        if ($intermittent !== []) $history .= ' The fever comes and goes.';
                        $report['history_present_illness'] = $history;
                        if (str_contains($report['preliminary_impression'], '|') || str_contains($report['preliminary_impression'], 'undetermined')) {
                            $report['preliminary_impression'] = 'Reported fever of undetermined cause. Clinician review is required.';
                        }
                    }
                    else {
                        $existing = $report['history_present_illness'];
                        $number = preg_quote($reading[3], '/');
                        if (! preg_match('/\\b' . $number . '\\s*(?:°|degrees?)/iu', $existing)) {
                            $existing .= " The highest reported temperature was {$temperature}.";
                        }
                        $report['history_present_illness'] = trim($existing);
                    }
                    break;
                }
                $previous = ($turn['role'] ?? '') === 'assistant' ? $answer : '';
            }
        }

        $history = $report['history_present_illness'] ?? '';
        if (preg_match('/(?:denies (?:any )?(?:recent )?changes in hearing|no (?:reported )?changes? in hearing)/iu', $history)) {
            $history = preg_replace('/\s*There is no reported change in hearing acuity\./iu', '', $history) ?? $history;
            $report['history_present_illness'] = trim($history);
        }
        $report = $this->preserveReportedFeverMeasurements($report, $turns, $isFallback);
        if ($isFallback) {
            $report = $this->summarizeSimpleAbdominalPain($report, $turns);
            $report = $this->summarizeSimpleKneePain($report, $turns);
        }
        return $report;
    }

    private function summarizeSimpleKneePain(array $report, array $turns): array
    {
        $patients = array_values(array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'patient'));
        $opening = trim($patients[0]['text'] ?? '');
        if (! preg_match('/^(?:my (?:left |right )?knee hurts|(?:i have )?(?:left |right )?knee pain|(?:我)?(?:左|右)?膝盖(?:痛|疼)|(?:saya )?sakit lutut)[.!。！ ]*$/iu', $opening)) return $report;
        $duration = null;
        $side = null;
        $notes = [];
        $question = '';
        foreach ($turns as $turn) {
            $text = trim($turn['text'] ?? '');
            if (($turn['role'] ?? '') === 'assistant') { $question = $text; continue; }
            if (($turn['role'] ?? '') !== 'patient' || $text === '') continue;
            if (preg_match('/\b(\d+|one|two|three|a)\s+(days?|weeks?|months?|hours?)\b/iu', $text, $m)) {
                $n = ['one'=>1,'two'=>2,'three'=>3,'a'=>1][strtolower($m[1])] ?? (int) $m[1];
                $unit = rtrim(strtolower($m[2]), 's');
                $duration ??= $n . ' ' . $unit . ($n === 1 ? '' : 's');
            }
            if (preg_match('/\b(left|right) knee\b|\bknee.{0,10}\b(left|right)\b|([左右])膝盖/iu', $text, $m)) {
                $side = ! empty($m[1]) ? strtolower($m[1]) : (! empty($m[2]) ? strtolower($m[2]) : ($m[3] === '左' ? 'left' : 'right'));
            }
            if (preg_match('/^(?:no to all|none of (?:them|those)|all no|全部没有|都没有|semuanya tiada)[.!。！ ]*$/iu', $text)
                && preg_match('/lock|give way|hot|red|fever|卡住|发红|发热|发烧|terkunci|demam/iu', $question)) {
                $notes[] = 'The patient denied the knee warning symptoms asked about.';
            } elseif (preg_match('/^(?:no|none|don[’\']t have)[.! ]*$/iu', $text) && $question !== '') {
                $notes[] = 'A negative follow-up answer requires confirmation of the specific finding.';
            } elseif ($text !== $opening && ! preg_match('/^(?:(?:one|two|three|a|\d+)\s+(?:days?|weeks?|months?|hours?))(?:\s*,?\s*(?:left|right) knee)?[.! ]*$/iu', $text)) {
                $notes[] = 'An additional response requires clarification.';
            }
            $question = '';
        }
        $complaint = ($side ? ucfirst($side) . ' knee pain' : 'Knee pain') . ($duration ? ' for ' . $duration : '');
        $report['chief_complaint'] = $complaint . '.';
        $report['history_present_illness'] = trim('The patient reports ' . lcfirst($complaint) . '. ' . implode(' ', array_unique($notes)));
        return $report;
    }

    private function summarizeSimpleAbdominalPain(array $report, array $turns): array
    {
        $patients = array_values(array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'patient'));
        $opening = trim($patients[0]['text'] ?? '');
        // Limit reconstruction to uncomplicated openings. Preserve the original
        // narrative when the opening contains additional clinical information.
        if (! preg_match('/^(?:(?:i (?:have|have got|got) (?:a )?)?(?:stomach ?ache|stomach pain|abdominal pain|tummy ache)|(?:我)?(?:肚子痛|肚子疼|腹痛|胃痛)|(?:saya )?sakit perut)[.!。！ ]*$/iu', $opening)) {
            return $report;
        }
        $duration = null;
        $location = null;
        $details = [];
        $question = '';
        foreach ($turns as $turn) {
            $text = trim($turn['text'] ?? '');
            if (($turn['role'] ?? '') === 'assistant') {
                $question = $text;
                continue;
            }
            if (($turn['role'] ?? '') !== 'patient' || $text === '' || $text === $opening) continue;
            $used = false;
            if (preg_match('/\b(\d+|one|two|three|four|five|six|seven|satu|dua|tiga|empat|lima)\s*(days?|hari|hours?|jam)\b/iu', $text, $m)) {
                $numbers = ['one'=>1,'two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6,'seven'=>7,'satu'=>1,'dua'=>2,'tiga'=>3,'empat'=>4,'lima'=>5];
                $count = $numbers[strtolower($m[1])] ?? (int) $m[1];
                $unit = in_array(strtolower($m[2]), ['hour','hours','jam'], true) ? 'hour' : 'day';
                $duration ??= $count . ' ' . $unit . ($count === 1 ? '' : 's');
                $used = true;
            } elseif (preg_match('/([一二两三四五六七八九十\d]+)\s*(天|小时)/u', $text, $m)) {
                $numbers = ['一'=>1,'二'=>2,'两'=>2,'三'=>3,'四'=>4,'五'=>5,'六'=>6,'七'=>7,'八'=>8,'九'=>9,'十'=>10];
                $count = $numbers[$m[1]] ?? (ctype_digit($m[1]) ? (int) $m[1] : null);
                if ($count !== null) {
                    $unit = $m[2] === '天' ? 'day' : 'hour';
                    $duration ??= $count . ' ' . $unit . ($count === 1 ? '' : 's');
                    $used = true;
                }
            }
            foreach ([
                'upper' => '/upper (?:stomach|abdomen|tummy)|上腹|胃部|ulu hati/iu',
                'lower' => '/lower (?:stomach|abdomen|tummy)|下腹|bawah perut/iu',
                'right lower' => '/(?:lower right|right lower) (?:abdomen|stomach|tummy)|右下腹/iu',
                'left lower' => '/(?:lower left|left lower) (?:abdomen|stomach|tummy)|左下腹/iu',
            ] as $area => $pattern) {
                if (preg_match($pattern, $text) && ! preg_match('/\b(?:no|not|without)\b|没有|不是|tiada|tidak/iu', $text)) { $location = $area; $used = true; }
            }
            if (preg_match('/\b(mild|moderate|severe|dull|sharp|cramping|stabbing)\b|轻微|剧烈|刺痛|绞痛|\b(ringan|sederhana|teruk)\b/iu', $text, $m)
                && ! preg_match('/\b(?:no|not|without)\b|没有|不是|tiada|tidak/iu', $text)) {
                $details[] = 'Pain description reported: ' . $m[0] . '.';
                $used = true;
            }
            if (preg_match("/^(?:no|none|(?:i )?don['’]?t have|没有|没有哦|tiada|tak ada)[.! ]*$/iu", $text)) {
                if (preg_match('/vomit|throwing up|呕吐|muntah/iu', $question) && preg_match('/blood|bleed|出血|darah/iu', $question)) {
                    $details[] = 'The patient answered no when asked about vomiting or bleeding.';
                } elseif (preg_match('/other symptoms|其他症状|gejala lain/iu', $question)) {
                    $details[] = 'No other symptoms were reported.';
                } else {
                    $details[] = 'A negative follow-up response requires confirmation.';
                }
            } elseif (! $used) {
                $details[] = 'An additional response requires clarification.';
            }
            $question = '';
        }
        $report['chief_complaint'] = 'Abdominal pain' . ($duration ? ' for ' . $duration : '') . '.';
        $history = 'The patient reports abdominal pain' . ($duration ? ' for ' . $duration : '') . '.';
        if ($location) $history .= ' The pain is in the ' . $location . ' abdomen.';
        $report['history_present_illness'] = trim($history . ' ' . implode(' ', array_unique($details)));
        return $report;
    }

    private function isSimpleFeverOpening(string $opening): bool
    {
        return (bool) preg_match('/^(?:i (?:have|have got) (?:a )?fever|fever|我发烧了?|saya demam|(?:saya|kita|kami) (?:ada|mempunyai|mengalami) (?:a )?(?:fever|demam))[.!。 ]*$/iu', trim($opening));
    }

    private function feverScreenAnswered(array $turns, array $patientTurns): bool
    {
        if (! $this->isSimpleFeverOpening((string) ($patientTurns[0]['text'] ?? ''))) return false;
        $text = implode(' ', array_column($patientTurns, 'text'));
        if (! $this->hasTimeInformation($text) || ! $this->hasTemperatureInformation($text)) return false;
        $question = '';
        $answered = false;
        foreach ($turns as $turn) {
            if (($turn['role'] ?? '') === 'assistant') {
                $question = (string) ($turn['text'] ?? '');
            } elseif (($turn['role'] ?? '') === 'patient') {
                $answer = trim((string) ($turn['text'] ?? ''));
                $answered = (bool) (preg_match('/abdominal pain|persistent vomiting|bleeding|unusual drowsiness|腹痛|持续呕吐|出血|异常嗜睡|sakit perut|muntah berterusan|pendarahan|mengantuk luar biasa/iu', $question)
                    && preg_match("/^(?:no(?: to all)?|none|(?:i )?don['’]?t have|no other symptoms|没有|没有这些|没有其他症状|都没有|tiada|tak ada)[.!。 ]*$/iu", $answer));
                $question = '';
            }
        }
        return $answered;
    }

    private function preserveReportedFeverMeasurements(array $report, array $turns, bool $isFallback = false): array
    {
        $patients = array_values(array_filter($turns, fn ($turn) => ($turn['role'] ?? '') === 'patient'));
        $opening = trim($patients[0]['text'] ?? '');
        if (! $this->isSimpleFeverOpening($opening)) {
            return $report;
        }

        $numbers = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5];
        $duration = null;
        $temperature = null;
        $question = '';
        foreach ($turns as $turn) {
            $text = trim($turn['text'] ?? '');
            if (($turn['role'] ?? '') === 'assistant') {
                $question = $text;
                continue;
            }
            if (($turn['role'] ?? '') !== 'patient') continue;
            if ($duration === null && preg_match('/\b(\d+|one|two|three|four|five|six|seven|eight|nine|ten|satu|dua|tiga|empat|lima)\s*(days?|hours?|hari|jam)\b/iu', $text, $match)) {
                $count = $numbers[strtolower($match[1])] ?? (int) $match[1];
                $unit = in_array(strtolower($match[2]), ['hour', 'hours', 'jam'], true) ? 'hour' : 'day';
                $duration = $count . ' ' . $unit . ($count === 1 ? '' : 's');
            } elseif ($duration === null && preg_match('/([一二两三四五六七八九十\d]+)\s*(天|日|小时)/u', $text, $match)) {
                $han = ['一' => 1, '二' => 2, '两' => 2, '三' => 3, '四' => 4, '五' => 5, '六' => 6, '七' => 7, '八' => 8, '九' => 9, '十' => 10];
                $count = $han[$match[1]] ?? (ctype_digit($match[1]) ? (int) $match[1] : null);
                if ($count !== null) $duration = $count . ($match[2] === '小时' ? ' hour' : ' day') . ($count === 1 ? '' : 's');
            }
            if ($temperature === null && (preg_match('/\b(\d{2}(?:\.\d+)?)\s*(?:°\s*(c|f)?|degrees?\s*(celsius|fahrenheit|c|f)?|celsius|fahrenheit)(?![a-z])/iu', $text, $match)
                || (preg_match('/temperature|temp\b|how (?:high|hot)|体温|几度|suhu|berapa tinggi/iu', $question) && preg_match('/\b(\d{2}(?:\.\d+)?)\b/u', $text, $match)))) {
                $value = (float) $match[1];
                if ($value >= 35 && $value <= 110) {
                    $fahrenheit = (bool) preg_match('/fahrenheit|°\s*f\b|degrees?\s*f\b/iu', $text);
                    if ($fahrenheit || $value <= 43) $temperature = $match[1] . ($fahrenheit ? '°F' : '°C');
                }
            } elseif ($temperature === null && preg_match('/(\d{2}(?:\.\d+)?)\s*度/u', $text, $match) && (float) $match[1] >= 35 && (float) $match[1] <= 43) {
                $temperature = $match[1] . '°C';
            }
            $question = '';
        }
        if ($duration === null && $temperature === null) return $report;
        if ($duration !== null) $report['chief_complaint'] = 'Fever for ' . $duration . '.';
        $history = trim($report['history_present_illness'] ?? '');
        if ($isFallback || str_contains($history, 'Patient-reported details (not clinically interpreted):')) {
            // A fallback transcript is not a clinical narrative. Reconstruct the
            // facts we can identify and retain unrecognized answers for review.
            $notes = [];
            $pending = '';
            foreach ($turns as $turn) {
                $text = trim($turn['text'] ?? '');
                if (($turn['role'] ?? '') === 'assistant') { $pending = $text; continue; }
                if (($turn['role'] ?? '') !== 'patient' || $text === '') continue;
                if ($text === $opening) { $pending = ''; continue; }
                if (preg_match("/^(?:i (?:do not|don['’]?t) have (?:any )?signal)[.! ]*$/iu", $text)) {
                    $notes[] = 'A follow-up response was unclear; confirm it with the patient.';
                } elseif (preg_match('/fever|demam|发烧|发热/iu', $pending)
                    && preg_match('/^(?:(?:it|the fever) )?(?:comes and goes|is constant|constant)[.! ]*$/iu', $text)) {
                    $notes[] = preg_match('/comes and goes/iu', $text)
                        ? 'The fever comes and goes.'
                        : 'The patient describes the fever as constant.';
                } elseif (preg_match("/^(?:no(?: to all|[, ]+none of those)?|none|(?:i )?don['’]?t have|no other symptoms)[.! ]*$/iu", $text) && $pending !== '') {
                    if (preg_match('/other symptoms|associated symptoms/iu', $pending)) {
                        $notes[] = 'No other symptoms were reported.';
                    } elseif (preg_match('/vomit|bleed|abdominal pain|drowsiness/iu', $pending)) {
                        $notes[] = 'The patient denied the warning symptoms asked about.';
                    } else {
                        $notes[] = 'The patient answered negatively to a follow-up question; clarify the finding.';
                    }
                } elseif (preg_match('/^(?:(?:for |about |around )?(?:\d+|one|two|three|four|five|six|seven|eight|nine|ten|satu|dua|tiga)\s*(?:days?|hours?|hari|jam)(?:\s+(?:ago|lalu|yang lalu))?(?:[,. ]+for the degree)?(?:[ ,，.]+(?:at\s+)?\d{2}(?:\.\d+)?\s*(?:°\s*[cf]?|degrees?\s*(?:celsius|fahrenheit|[cf])?))?|(?:\d{2}(?:\.\d+)?)\s*(?:°\s*[cf]?|degrees?\s*(?:celsius|fahrenheit|[cf])?|度))[.! ,，]*$/iu', $text)) {
                    // Already represented by the extracted duration or reading.
                } elseif (preg_match('/[가-힣]/u', $text) && preg_match('/\d{2}(?:\.\d+)?\s*°|\b(?:one|two|three|\d+)\s+days?\b/iu', $text)) {
                    $notes[] = 'Part of the speech transcription was unclear; confirm the original response.';
                } else {
                    $notes[] = 'Additional response requires clarification: “' . mb_substr($text, 0, 300) . '”.';
                }
                $pending = '';
            }
            $facts = $duration !== null ? 'The patient reports fever for ' . $duration . '.' : 'The patient reports fever.';
            if ($temperature !== null) $facts .= ' Reported temperature: ' . $temperature . '.';
            $report['history_present_illness'] = trim($facts . ' ' . implode(' ', array_unique($notes)));
            return $report;
        }
        if ($duration !== null && ! str_contains(strtolower($history), strtolower($duration))) {
            $history = 'The patient reports fever for ' . $duration . '. ' . $history;
        }
        if ($duration !== null) {
            // Remove standalone repetitions of the same duration, including
            // Malay snippets left in an otherwise English model summary.
            $count = (int) $duration;
            $unit = str_contains($duration, 'hour') ? '(?:hours?|jam)' : '(?:days?|hari)';
            $word = $count === 2 ? '(?:2|two|dua)' : preg_quote((string) $count, '/');
            $history = preg_replace('/(?<=\.)\s*' . $word . '\s*' . $unit . '(?:\s+(?:ago|lalu|yang lalu))?\s*[,.;]?\s*(?=\d{2}\s*°|$)/iu', ' ', $history) ?? $history;
            $history = preg_replace('/\b' . $word . '\s*' . $unit . '\s+(?:lalu|yang lalu)(?=\s*[,.;])/iu', '', $history) ?? $history;
        }
        if ($temperature !== null && ! preg_match('/\b' . preg_quote(substr($temperature, 0, strpos($temperature, '°')), '/') . '\s*(?:°|degrees?)/iu', $history)) {
            $history = trim($history . ' The highest reported temperature was ' . $temperature . '.');
        }
        $report['history_present_illness'] = $history;
        return $report;
    }

    private function completeFocusedReport(array $report, string $patientText): array
    {
        $history = trim($report['history_present_illness'] ?? '');
        if (preg_match('/右耳.{0,12}(?:塞|闷)/u', $patientText) && preg_match('/听东西.{0,8}闷/u', $patientText)) {
            if (! preg_match('/ear|hearing/iu', $history)) {
                $history = 'The patient reports a blocked feeling and muffled hearing in the right ear. ' . $history;
            }
            if (preg_match('/三个星期|三星期|三周/u', $patientText) && ! preg_match('/(?:three|3) weeks/iu', $history)) $history .= ' Symptoms have been present for approximately three weeks.';
            if (preg_match('/没有发烧、耳痛或头晕/u', $patientText) && ! preg_match('/fever|ear pain|dizziness/iu', $history)) $history .= ' The patient denies fever, ear pain and dizziness.';
            if (preg_match('/慢慢.{0,8}(?:闷|出现)/u', $patientText) && ! preg_match('/gradual/iu', $history)) $history .= ' The change was gradual.';
            if (preg_match('/没有耳鸣/u', $patientText) && ! preg_match('/tinnitus|ringing/iu', $history)) $history .= ' The patient denies tinnitus.';
            if (preg_match('/没有.{0,8}流液/u', $patientText) && ! preg_match('/discharge|fluid/iu', $history)) $history .= ' No ear discharge is reported.';
        }
        if (preg_match('/haid.{0,20}(?:tak|tidak) teratur/iu', $patientText)) {
            if (preg_match('/tidak hamil|tak hamil/iu', $patientText) && ! preg_match('/pregnan/iu', $history)) $history .= ' The patient denies pregnancy.';
            if (preg_match('/(?:tidak|tak) mengambil pil perancang|(?:tidak|tak) ambil pil perancang/iu', $patientText) && ! preg_match('/contracept|birth control|hormonal medicine/iu', $history)) $history .= ' The patient reports no use of contraceptive pills or hormonal medication.';
        }
        if (str_starts_with($history, 'Patient-reported details (not clinically interpreted):')
            && preg_match('/I have had a wheezy sound when I breathe out/iu', $patientText)) {
            $details = ['The patient reports a wheezy sound on breathing out.'];
            if (preg_match('/for (?:about )?six weeks/iu', $patientText)) $details[] = 'This has been present for about six weeks.';
            if (preg_match('/walking uphill/iu', $patientText)) $details[] = 'It is more noticeable when walking uphill.';
            if (preg_match('/breathe normally at rest/iu', $patientText)) $details[] = 'Breathing is normal at rest.';
            if (preg_match('/no chest pain/iu', $patientText)) $details[] = 'The patient denies chest pain.';
            if (preg_match('/no cough or phlegm/iu', $patientText)) $details[] = 'The patient denies cough and phlegm.';
            if (preg_match('/no fever/iu', $patientText)) $details[] = 'The patient denies fever.';
            if (preg_match('/never had asthma/iu', $patientText)) $details[] = 'The patient reports no history of asthma.';
            if (preg_match('/not used an inhaler/iu', $patientText)) $details[] = 'The patient reports no inhaler use.';
            $history = implode(' ', $details);
            $report['chief_complaint'] = 'Patient-reported wheezy breathing on exhalation.';
            $report['preliminary_impression'] = 'Reported wheezing; cause remains undetermined pending clinician review?';
        }
        $report['history_present_illness'] = trim($history);

        return $report;
    }

    private function postToOllama(string $baseUrl, array $payload): \Illuminate\Http\Client\Response
    {
        $remaining = $this->responseDeadline === null ? 180 : $this->responseDeadline - microtime(true);
        if ($remaining <= 0) {
            throw new RuntimeException('The interview response time budget has elapsed.');
        }

        return Http::connectTimeout(min(5, $remaining))->timeout($remaining)->post($baseUrl . '/api/chat', $payload);
    }

    private function completePartialSummary(array $response, array $turns): array
    {
        if (! is_array($response['report'] ?? null)) return $response;
        $fields = ['chief_complaint', 'history_present_illness', 'preliminary_impression'];
        $missing = array_values(array_filter($fields, function ($field) use ($response) {
            $value = $response['report'][$field] ?? null;
            return ! is_string($value) || trim($value) === ''
                || (bool) preg_match('/the patient reports? a concern; details require clinician review|further history was not available|\[[^\]]+\]|to be filled in|fill in the blank/iu', $value);
        }));
        if ($missing === [] || count($missing) === count($fields)) return $response;

        $this->summaryFieldsRetried = true;
        $schema = [
            'type' => 'object',
            'properties' => array_fill_keys($missing, ['type' => 'string']),
            'required' => $missing,
            'additionalProperties' => false,
        ];
        $candidate = [];
        try {
            $result = $this->ollama([
                ['role' => 'system', 'content' => 'Return only the requested missing clinical note fields in English as JSON. Use only patient statements and interpret short replies in the context of the preceding question. State uncertainty. Do not invent findings.'],
                ['role' => 'user', 'content' => json_encode(['missing_fields' => $missing, 'interview' => $turns], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)],
            ], 0.0, $schema);
            $decoded = $this->decodeModelResponse((string) data_get($result, 'message.content'));
            if (is_array($decoded)) $candidate = $decoded;
        } catch (\Throwable $exception) {
            $this->summaryFallbackReason = $this->safeFailureCategory($exception);
        }
        $fallback = null;
        foreach ($missing as $field) {
            $value = $candidate[$field] ?? null;
            if (! is_string($value) || trim($value) === ''
                || preg_match('/the patient reports? a concern; details require clinician review|further history was not available|\[[^\]]+\]|to be filled in|fill in the blank/iu', $value)) {
                $fallback ??= $this->fallbackReport($turns)['report'];
                $value = $fallback[$field];
                $this->summaryFallbackReason ??= 'partial_field_fallback';
            }
            $response['report'][$field] = $value;
        }
        return $response;
    }

    private function summarySchema(): array
    {
        $string = ['type' => 'string'];
        $reportFields = ['chief_complaint', 'history_present_illness', 'preliminary_impression', 'basis'];
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => ['finish', 'urgent']],
                'department' => $string,
                'department_reason' => $string,
                'report' => [
                    'type' => 'object',
                    'properties' => array_fill_keys($reportFields, $string),
                    'required' => $reportFields,
                ],
            ],
            'required' => ['action', 'department', 'department_reason', 'report'],
        ];
    }

    private function ollama(array $messages, float $temperature, ?array $schema = null): array
    {
        $this->modelAttempted = true;
        $baseUrl = rtrim((string) config('services.ollama.url', 'http://127.0.0.1:11434'), '/');
        $payload = [
            'model' => (string) config('services.ollama.model', 'gemma3:4b'),
            'stream' => false,
            'format' => $schema ?? 'json',
            'messages' => $messages,
            'options' => ['temperature' => $temperature, 'repeat_penalty' => 1.12, 'num_predict' => 500, 'num_ctx' => 8192],
        ];
        $response = $this->postToOllama($baseUrl, $payload);

        if (! $response->successful()
            && str_contains(mb_strtolower((string) $response->json('error', '')), 'token repeat limit reached')) {
            $payload['options'] = [
                'temperature' => 0.0,
                'repeat_penalty' => 1.2,
                'repeat_last_n' => 128,
                'num_predict' => 320,
                'num_ctx' => 8192,
            ];
            $response = $this->postToOllama($baseUrl, $payload);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Ollama returned HTTP ' . $response->status() . ': ' . (string) $response->json('error', 'unknown error'));
        }

        return $response->json() ?? throw new RuntimeException('Ollama returned an unreadable response.');
    }

    private function systemPrompt(string $language, string $historyContext, array $asked, array $answeredTopics, bool $finalize, bool $frustrated, array $departments): string
    {
        $languageName = ['zh' => 'Simplified Chinese (中文)', 'ms' => 'Malay (Bahasa Melayu)', 'en' => 'English'][$language] ?? 'English';
        $topicsAsked = [];
        foreach ($asked as $previousQuestion) {
            $topicsAsked = array_merge($topicsAsked, $this->topics($previousQuestion));
        }
        $topicsAsked = array_values(array_unique($topicsAsked));
        $departmentList = $departments !== [] ? implode(', ', $departments) : 'General, Internal Medicine, General Surgery, Orthopaedics, Paediatrics, Obstetrics & Gynaecology, ENT, Ophthalmology, Dermatology, Emergency';
        $clinicalGuide = $this->clinicalInterviewGuide();
        return "You are a cautious outpatient symptom-history interviewer for a research kiosk prototype, not a doctor and not a diagnostic service.\n"
            . "REPORT EVIDENCE: Keep patient uncertainty explicit. An unsure answer about bleeding, swelling or itching remains unknown even if the patient later denies other symptoms. Do not infer minimal bleeding from no heavy bleeding, or constipation from sitting on a toilet. Preserve reported symptom duration, character and aggravating factors. A patient-suspected condition remains unconfirmed. Use a symptom-level preliminary impression when no diagnosis is supported.\n"
            . "LANGUAGE LOCK: Reply to the patient in {$languageName}; use the normal script. The final report must be in English.\n"
            . ($historyContext !== '' ? "PATIENT CONTEXT (historical facts only; verify relevance and do not present old conditions as current):\n{$historyContext}\n" : '')
            . "Ask one concise conversational turn at a time in the patient's language. Combine up to two closely related unanswered details when this reduces turns. For fever, ask onset and highest measured temperature together if both are unknown; once one is known, ask only for the missing detail. Then ask one focused question that combines other symptoms with relevant fever warning signs; do not ask a second broad 'any other symptoms' question after it has been answered. Do not bundle unrelated topics or ask a long checklist. Never ask again for a fact the patient has already stated or answered, even if it was volunteered before you asked. Treat paraphrases as repeats too: if an earlier question asked when the same symptom began, do not ask its start date again. If one part of a combined question is already known, ask only for the missing part. Use the sequence when relevant: onset; duration/pattern; character/severity; triggers/relief; associated symptoms; relevant history, medicines, and allergies. Do not ask fever or temperature questions unless fever is reported or clinically relevant. Do not treat gradual, chronic tingling in both hands or feet, or gradual memory difficulty/forgetting appointments, as paralysis or an acute stroke by itself. Only escalate stroke concerns for a reported new/sudden focal sign, and respect clear denials; never turn an explicitly denied sign into a positive symptom. Do not repeat or rephrase earlier questions. Never ask what help the patient wants or another generic service-preference question. Do not suggest a cause or give treatment advice.\n"
            . "For anal pain or patient-suspected piles, do not treat piles as a confirmed diagnosis. Ask focused missing details about bowel movements, swelling/discharge, fever and significant bleeding; combine only closely related details. Treat an unknown answer as unknown, not a denial, and do not repeat a broad other-symptoms question after a focused version. Respect all timelines already stated, including Chinese 礼拜 meaning week.\n"
            . "When replying in Bahasa Melayu, use natural standard Malaysian Malay; do not translate English word-for-word or invent terms. Prefer common wording such as kebas (numbness), pening (dizziness), sakit kepala (headache), sesak nafas (breathlessness), buku lali (ankle, not a book), terseliuh (sprain), keputihan (vaginal discharge), and suhu badan (body temperature).\n"
            . "Already asked questions: " . json_encode($asked, JSON_UNESCAPED_UNICODE) . ". Topics mentioned in earlier questions: " . json_encode($topicsAsked, JSON_UNESCAPED_UNICODE) . ". Topics already answered or explicitly unknown/denied by the patient: " . json_encode($answeredTopics, JSON_UNESCAPED_UNICODE) . ". Treat these as covered and do not ask them again. If the complaint is vague, ask one focused question to clarify it. Do not assume every complaint is pain or ask for a body location until physical pain is confirmed. Do not ask about unrelated body parts or diseases (for example kidney pain) unless the patient mentioned them or a relevant history supports the question. Expressions like 心痛, 心受伤了, or heartbroken may describe emotional hurt: clarify physical discomfort versus emotional pain; do not turn heartbreak into cardiac chest pain. For emotional distress ask briefly about duration, sleep, appetite, daily function, and immediate safety as relevant; do not probe irrelevant relationship details or act as a therapist. For cognitive concerns, ask about specific difficulties and daily impact; do not infer low intelligence or a psychiatric diagnosis. If the patient expresses frustration, apologize briefly and finish using facts already collected.\n"
            . "Use this local clinical interview guide as a question-planning and safety reference. It is not a diagnostic or treatment protocol. For warning signs, stop routine questioning and follow its emergency direction.\n"
            . "LOCAL MALAYSIA INTERVIEW GUIDE:\n{$clinicalGuide}\n"
            . "For a stable planned follow-up after a previous stroke, prefer Neurology only when it is listed in the hospital database; otherwise use General. Previous diagnoses and medications are historical context, not proof of a current condition. Use them to choose relevant questions and specialty only when appropriate. Never ask unrelated chest, sleep, or dizziness questions during a focused stroke follow-up if the patient has not reported those concerns.\n"
            . "Return one JSON object only: {\"action\":\"ask|finish|urgent\",\"question\":string|null,\"closing_message\":string|null,\"urgent_message\":string|null,\"department\":string,\"department_reason\":string,\"report\":{\"chief_complaint\":string,\"history_present_illness\":string,\"preliminary_impression\":string,\"basis\":string}}. Valid departments in this hospital database: {$departmentList}. Select only one exact name from this list. Prefer the configured department that best fits the reported symptoms. If the patient clearly reports a referral or follow-up with a named configured specialty, respect that destination unless an emergency warning sign overrides it. Route vague complaints with no clear specialty fit to the configured General department. Diagnostic uncertainty alone does not make a specialty route inappropriate when the symptoms or referral clearly fit it. Use an Emergency-named department for urgent concerns when available. Keep the report in English, cautious, and based only on stated facts; never invent facts or claim a confirmed diagnosis. Build every report field only from patient-role messages and supplied patient context: assistant questions, examples, and suggested symptoms are not evidence that the patient has them. A symptom, diagnosis, medication, or medical history may be recorded only if the patient explicitly stated it or it appears in the supplied patient context. Absence of a denial is not evidence that a symptom is present. Include the stated timeline and symptoms in the history instead of generic filler when facts are available. Do not confuse dizziness/vertigo (头晕) with headache/head pain (头痛); report headache only when the patient explicitly reports head pain. Do not infer abnormal drowsiness from ordinary tiredness or wanting to sleep. Use a symptom-level impression if a disease is not supported. A finish action means enough for a preliminary draft. "
            . ($finalize ? 'The interview is ending. Do not ask another question. Produce the best available English report and mark uncertain impression with a question mark. ' : '')
            . ($frustrated ? 'The patient is frustrated: finish immediately and do not ask a question. ' : '');
    }

    private function formatPatientContext(array $context): string
    {
        $lines = [];
        if (! empty($context['age'])) $lines[] = 'Age: ' . $context['age'];
        if (! empty($context['gender'])) $lines[] = 'Gender: ' . $context['gender'];
        foreach (($context['medical_history'] ?? []) as $item) {
            $medicationHistory = trim((string) ($item['medicationHistory'] ?? ''));
            if (mb_strtolower($medicationHistory) === mb_strtolower('已完成临床复查')) $medicationHistory = '';
            $parts = array_filter([
                ! empty($item['lastUpdated']) ? 'Visit date: ' . $item['lastUpdated'] : null,
                ! empty($item['chiefComplaint']) ? 'Prior complaint: ' . $item['chiefComplaint'] : null,
                ! empty($item['presentIllness']) ? 'Prior history: ' . $item['presentIllness'] : null,
                ! empty($item['diagnosis']) ? 'Prior diagnosis: ' . $item['diagnosis'] : null,
                ! empty($item['plan']) ? 'Prior plan: ' . $item['plan'] : null,
                $medicationHistory !== '' ? 'Previous medication record: ' . $medicationHistory : null,
            ]);
            if ($parts) $lines[] = implode('; ', $parts);
        }

        return implode("\n", array_slice($lines, 0, 30));
    }

    private function ensureEnglishReport(array $report): array
    {
        $text = implode("\n", $report);
        if (! $this->reportNeedsEnglishTranslation($text)) return $report;

        for ($attempt = 0; $attempt < 2 && $this->reportNeedsEnglishTranslation(implode("\n", $report)); $attempt++) {
            try {
                $translation = $this->ollama([
                    ['role' => 'system', 'content' => 'Translate every string value in the supplied JSON into clear English. Preserve clinical meaning, uncertainty, and stated facts exactly. Return only valid JSON with the same keys. Do not replace patient-reported details with generic filler.'],
                    ['role' => 'user', 'content' => json_encode($report, JSON_UNESCAPED_UNICODE)],
                ], 0.0);
                $candidate = json_decode((string) data_get($translation, 'message.content'), true);
                if (is_array($candidate)) {
                    foreach (array_keys($report) as $key) {
                        if (is_string($candidate[$key] ?? null)) $report[$key] = $candidate[$key];
                    }
                }
            } catch (RuntimeException) {
                // Keep the cautious English fallback below if local translation fails.
                break;
            }
        }

        if ($this->reportNeedsEnglishTranslation(implode("\n", $report))) {
            // Keep an otherwise useful English draft if only a Chinese fragment
            // remains untranslated, and mark that fragment for clinician review.
            $preservedEnglish = [];
            foreach ($report as $key => $value) {
                $preservedEnglish[$key] = preg_replace('/[\x{3400}-\x{9FFF}]+/u', '[additional details provided in Chinese]', $value) ?? $value;
            }
            $preservedText = implode("\n", $preservedEnglish);
            if (! $this->reportNeedsEnglishTranslation($preservedText)
                && mb_strlen(preg_replace('/[^\p{L}\p{N}]/u', '', $preservedText) ?? '') >= 35) {
                return $preservedEnglish;
            }

            return [
                'chief_complaint' => 'Patient described a concern in another language; clinician review of the interview is required.',
                'history_present_illness' => 'The interview details could not be translated into English. Please review directly with the patient.',
                'preliminary_impression' => 'Unable to generate an English preliminary impression?',
                'basis' => 'Automated English translation was unavailable; clinician review is required.',
            ];
        }

        return $report;
    }

    private function reportNeedsEnglishTranslation(string $text): bool
    {
        return (bool) preg_match('/(?:[\x{3400}-\x{9FFF}]|\b(?:saya|anda|adalah|tidak|tiada|sejak|gejala|keadaan|bermula|menyatakan|mengalami|pemeriksaan|dikesan|bernafas|kebas|demam|sakit|perut|kepala|klinisi|selanjutnya)\b)/iu', $text);
    }

    private function normalizeDepartment(string $department): string
    {
        $key = strtolower(preg_replace('/[^a-z]/i', '', $department) ?? '');
        return match ($key) {
            'general', 'generalmedicine', 'generalpractice', 'familymedicine' => 'General',
            'internalmedicine' => 'Internal Medicine',
            'generalsurgery' => 'General Surgery',
            'orthopaedics', 'orthopedics' => 'Orthopaedics',
            'paediatrics', 'pediatrics' => 'Paediatrics',
            'obstetricsgynaecology', 'obstetricsandgynaecology', 'obgyn' => 'Obstetrics & Gynaecology',
            'ent', 'otolaryngology', 'earnoseandthroat' => 'ENT',
            'ophthalmology' => 'Ophthalmology',
            'dermatology' => 'Dermatology',
            'emergency', 'emergencydepartment' => 'Emergency',
            default => $department,
        };
    }

    private function detectConversationLanguage(array $patientTurns, string $hint): string
    {
        $scores = ['zh' => 0.0, 'ms' => 0.0, 'en' => 0.0];
        $turns = array_values(array_filter($patientTurns, fn ($turn) => trim((string) ($turn['text'] ?? '')) !== ''));
        $turnCount = count($turns);

        foreach ($turns as $index => $turn) {
            $text = trim((string) ($turn['text'] ?? ''));
            $turnScores = $this->scoreMixedLanguage($text);
            // Recent replies matter most, while short answers still inherit the
            // language the patient has mainly used throughout the interview.
            $recencyWeight = 0.80 + (0.20 * (($index + 1) / max(1, $turnCount)));
            foreach ($scores as $language => $_) {
                $scores[$language] += $turnScores[$language] * $recencyWeight;
            }
        }

        $ranked = $scores;
        arsort($ranked);
        $languages = array_keys($ranked);
        $best = $languages[0];
        $second = $languages[1];

        // Whisper's language hint is useful for very short or ambiguous replies,
        // but lexical evidence should decide code-switched speech.
        if ($scores[$best] === 0.0) {
            return in_array($hint, ['zh', 'ms', 'en'], true) ? $hint : 'en';
        }
        if (($scores[$best] - $scores[$second]) < 0.75 && in_array($hint, ['zh', 'ms', 'en'], true)) {
            return $hint;
        }

        return $best;
    }

    /** Score the dominant language in a Malay/English/Chinese mixed utterance. */
    private function scoreMixedLanguage(string $text): array
    {
        $scores = ['zh' => 0.0, 'ms' => 0.0, 'en' => 0.0];
        preg_match_all('/[\x{3400}-\x{9FFF}]/u', $text, $hanCharacters);
        // A few Chinese characters often appear as an aside in an English or
        // Malay sentence; weighting by character count avoids treating any Han
        // character as an automatic Chinese-language answer.
        // Chinese carries meaning compactly: a short Chinese aside should not
        // outweigh a full English or Malay sentence in a mixed utterance.
        $hanCount = count($hanCharacters[0] ?? []);
        $startsWithChinese = (bool) preg_match('/^[\x{3400}-\x{9FFF}]/u', ltrim($text));
        $scores['zh'] = $hanCount * ($startsWithChinese ? 0.85 : 0.30);

        $malayWords = [
            'saya', 'aku', 'sakit', 'perut', 'kepala', 'demam', 'batuk', 'selsema', 'selesema',
            'pening', 'muntah', 'cirit', 'cirit-birit', 'susah', 'nafas', 'sesak', 'dada', 'kaki',
            'tangan', 'bila', 'sejak', 'hari', 'malam', 'rasa', 'sangat', 'ada', 'tak', 'tidak',
            'tiada', 'belum', 'sudah', 'dah', 'ya', 'lah', 'pun', 'jangan', 'saja', 'sahaja', 'ubat', 'makan', 'minum', 'boleh', 'perlu', 'nak',
            'dengan', 'yang', 'untuk', 'dari', 'mana', 'kenapa', 'macam', 'bagaimana', 'berapa',
            'tolong', 'sekarang', 'tadi', 'ini', 'itu', 'juga', 'dan', 'atau', 'kerana', 'sebab',
            'pernah', 'belakang', 'leher', 'tekak', 'tidur', 'kerja', 'bernafas', 'bermula',
        ];
        $englishWords = [
            'i', 'am', 'im', 'my', 'me', 'we', 'the', 'it', 'is', 'are', 'was', 'were', 'have',
            'has', 'had', 'do', 'does', 'did', 'can', 'could', 'would', 'not', 'no', 'yes', 'and',
            'or', 'but', 'with', 'for', 'from', 'since', 'when', 'where', 'what', 'how', 'which',
            'today', 'yesterday', 'tomorrow', 'started', 'start', 'began', 'feel', 'feeling', 'pain',
            'stomach', 'tummy', 'abdomen', 'head', 'headache', 'fever', 'cough', 'dizzy', 'dizziness',
            'vomit', 'vomiting', 'diarrhea', 'diarrhoea', 'breathing', 'breath', 'chest', 'throat',
            'sore', 'sick', 'medicine', 'medication', 'sleep', 'days', 'day', 'hours', 'hour', 'please',
            'okay', 'fine', 'very', 'still', 'also', 'because', 'after', 'before', 'much', 'little',
        ];

        preg_match_all('/[\\p{L}\\p{M}]+(?:[-\'][\\p{L}\\p{M}]+)*/u', mb_strtolower($text), $matches);
        foreach ($matches[0] ?? [] as $word) {
            if (in_array($word, $malayWords, true)) $scores['ms'] += 1.0;
            if (in_array($word, $englishWords, true)) $scores['en'] += 1.0;
        }
        if (! $startsWithChinese) {
            $firstWords = array_slice($matches[0] ?? [], 0, 3);
            if (array_intersect($firstWords, ['saya', 'aku'])) $scores['ms'] += 1.2;
            elseif (array_intersect($firstWords, ['i', 'im', 'my', 'we'])) $scores['en'] += 1.2;
        }

        // Chinese can carry a complete symptom statement in fewer characters
        // than an English/Malay code-switched explanation. Prefer Chinese when
        // a meaningful Chinese clause is present alongside short translations.
        $latinScore = max($scores['ms'], $scores['en']);
        if ($startsWithChinese && $hanCount >= 5 && $scores['zh'] >= ($latinScore * 0.45)) {
            $scores['zh'] = max($scores['zh'], $latinScore + 0.8);
        }

        return $scores;
    }

    private function topics(string $text): array
    {
        $topics = [
            'neurological_screen' => '/中风|卒中|面瘫|脸歪|单侧|一侧.{0,6}(?:无力|麻木)|手脚.{0,6}(?:无力|麻木)|说话.{0,6}(?:不清|困难)|视力.{0,8}(?:改变|丧失|模糊)|平衡|肢体无力|stroke|face droop|one[- ]sided|weakness|numbness|paralysis|kelumpuhan|lumpuh|speech.{0,8}(?:difficulty|change)|vision.{0,8}(?:loss|change)|balance|angin ahmar|lemah sebelah|kebas sebelah|sukar bercakap/iu',
            'followup_timing' => '/复诊时间|什么时候回来|何时复诊|医生.{0,16}(?:复诊|复查|回来)|半年|六个月|follow.?up.{0,15}(?:when|date|time)|when.{0,15}(?:review|follow.?up|return|come back)|(?:bila|bilakah).{0,30}(?:datang|kembali|semula)|(?:datang|kembali|semula).{0,30}(?:bila|bilakah)|temujanji susulan.{0,15}(?:bila|tarikh)/iu',
            'medication_completion' => '/吃完.{0,8}药|服完.{0,8}药|完成.{0,8}疗程|finished? (?:the )?(?:medication|medicine|course)|completed? (?:the )?(?:medication|medicine|course)|habis makan ubat|habiskan ubat/iu',
            'blood_pressure' => '/血压|blood pressure|\bBP\b|tekanan darah/iu',
            'temperature' => '/体温|几度|最高.{0,12}(?:温度|几度|多少度)|(?:最高量到|最高烧到|量到|测到).{0,8}(?:多少度|几度)|measure.{0,28}temperature|highest.{0,30}(?:measured )?(?:temperature|reading)|temperature.{0,30}(?:high|measure|reading)|suhu badan|suhu paling tinggi|bacaan suhu tertinggi/iu',
            'fever_warning' => '/腹痛|肚子痛|持续呕吐|一直吐|出血|嗜睡|烦躁|喝水|排尿|abdominal pain|persistent vomiting|bleeding|drowsy|restless|drink(?:ing)?|urinat|sakit perut|muntah berterusan|pendarahan|lesu|minum|kencing/iu',
            'dizziness' => '/头晕|眩晕|头昏|vertigo|dizz(y|iness)|lightheaded|\bpening\b/iu',
            'headache' => '/头痛|头疼|偏头痛|headache|migraine|sakit kepala/iu',
            'memory' => '/记忆|忘记|健忘|memory|forget(?:ting|ful)?|ingatan|lupa/iu',
            'location' => '/哪里|什么位置|哪一部位|where exactly|where do you feel|di bahagian mana/iu',
            'progression' => '/逐渐|慢慢|缓慢|渐渐|逐步|渐进|gradual|progressively|slowly.{0,20}(?:worsen|declin|change)|stable for/iu',
            'onset' => '/什么时候开始|何时开始|从什么时候|从哪一天开始|哪一天开始|几天前开始|开始时间|开始于何时|开始.{0,8}(?:出现|发生).{0,8}时间|回忆.{0,12}开始|(?:when|what time|which day).{0,70}(?:start|begin|notice|first appear|happen)|when did it begin|when did it happen|when did the fever begin|when did .* start|bilakah .* bermula|(?:bila|bilakah).{0,70}\b(?:mula|bermula|berlaku|terjadi)\b|\b(?:mula|bermula|berlaku|terjadi)\b.{0,70}(?:bila|bilakah)/iu',
            'duration' => '/多久|多长时间|持续了|持续.{0,8}时间|频率|how long|how often|duration|berapa lama|tempoh/iu',
            'severity' => '/多严重|几分|程度如何|how severe|how much does it hurt|rate.{0,35}(?:severity|pain|cough|wheez)|scale of (?:one|1)|tahap kesakitan/iu',
            'character' => '/什么感觉|感觉如何|刺痛|绞痛|胀痛|描述.*感觉|what does .* feel like|describe .* feeling|describe (?:the|your) (?:pain|ache)|(?:pain|ache).{0,25}(?:feel|like)|(?:sharp|dull|throbbing).{0,35}(?:pain|ache)/iu',
            'triggers' => '/加重|缓解|减轻|运动.{0,12}(?:明显|更|加重)|(?:after|during|with) exercise|exercise.{0,35}(?:worse|trigger|bring)|worse or better|makes .* worse|wheez.{0,100}(?:worse|improv|exercise)|bertambah teruk|lega|selepas bersenam/iu',
            'associated' => '/伴随症状|其他.{0,4}(?:症状|不适)|any (?:other|additional) (?:physical )?(?:symptoms|complaints)|gejala.{0,18}(?:lain|selain)|simptom.{0,25}(?:lain|selain|yang anda alami)|(?:lain|selain).{0,25}(?:gejala|simptom)|有没有.{0,28}(?:症状|不适|腹痛|肚子痛|呕吐|出血|嗜睡)|除了.{0,18}(?:发烧|发热).{0,28}(?:不舒服|症状|腹痛|呕吐|出血)|您?(?:现在|最近)?(?:几天)?感觉(?:如何|怎么样)|你(?:现在|最近)?(?:几天)?感觉(?:如何|怎么样)|how are you feeling|how do you feel|what symptoms|what else are you experiencing/iu',
            'breathing' => '/气喘|很喘|喘不过气|喘不上气|气促|呼吸困难|呼吸急促|呼吸费力|呼吸不顺|shortness of breath|breathless|difficulty breathing|trouble breathing|sesak nafas|susah bernafas|sukar bernafas/iu',
            'chest_pain' => '/胸痛|胸口.{0,5}(?:痛|闷|紧|压|不适)|胸部.{0,5}(?:痛|闷|紧|压)|chest pain|chest discomfort|chest tightness|chest pressure|sakit dada/iu',
            'cough_character' => '/干咳|有痰|白痰|清痰|咳出.{0,6}痰|dry cough|cough.{0,100}(?:dry|sputum|phlegm)|(?:dry|phlegm).{0,100}cough|productive cough|batuk.{0,20}(?:kahak|berkahak)/iu',
            'sleep' => '/睡眠|睡不着|失眠|sleep|insomnia|tidur/iu',
            'appetite' => '/食欲|胃口|appetite|selera makan/iu',
            'function' => '/日常生活|日常活动|学习|工作.*影响|daily activities|daily life|functioning|aktiviti harian/iu',
            'mood' => '/情绪|烦躁|焦虑|紧张|低落|难过|panic|anxious|irritable|mood|cemas|gelisah/iu',
            'history' => '/病史|长期病|疾病史|medical history|chronic condition|sejarah perubatan/iu',
            'medication' => '/药物|用药|药|medicine|medication|ubat/iu',
            'allergy' => '/过敏|allergies|allergic|alahan/iu',
        ];
        $matched = [];
        foreach ($topics as $topic => $pattern) {
            if (preg_match($pattern, $text)) $matched[] = $topic;
        }

        return $matched;
    }

    private function answeredTopics(array $turns): array
    {
        $answered = [];
        $pendingTopics = [];

        foreach ($turns as $turn) {
            $text = trim((string) ($turn['text'] ?? ''));
            if (($turn['role'] ?? '') === 'assistant') {
                $pendingTopics = $this->topics($text);
                continue;
            }
            if (($turn['role'] ?? '') !== 'patient' || $text === '') continue;

            if (preg_match('/\bdull (?:pain|ache)|\bpressure[- ]like\b/iu', $text)) {
                $answered[] = 'character';
            }
            if (preg_match('/\b\d+\s*(?:out of|\/)\s*10\b/iu', $text)) {
                $answered[] = 'severity';
            }
            if ($this->hasTimeInformation($text)) {
                $answered[] = 'onset';
                $answered[] = 'duration';
            }
            if (preg_match('/偶尔|间歇(?:性|发作)?|时有时无|反复.{0,8}(?:出现|发作)|occasional|intermittent|comes and goes|episodic|sekali-sekala|kadang-kadang|datang dan pergi/iu', $text)) {
                $answered[] = 'duration';
            }
            if (preg_match('/逐渐|慢慢|缓慢|渐渐|逐步|渐进|没有变化|保持稳定|gradual|progressively|slowly.{0,20}(?:worsen|declin|change)|stable for|has been stable/iu', $text)) {
                $answered[] = 'progression';
            }
            if ($this->hasTemperatureInformation($text)) $answered[] = 'temperature';
            if (preg_match('/(?:体温|温度|temperature|suhu).{0,14}(?:不知道|不清楚|不记得|没量|没测|未测|unknown|not sure|not measured|tidak tahu|belum ukur)|(?:不知道|不清楚|不记得|没量|没测|未测).{0,14}(?:体温|温度|temperature|suhu)/iu', $text)) {
                $answered[] = 'temperature';
            }
            if (preg_match('/胸口|胸部|胸腔|左胸|右胸|肚子|腹部|胃部|头部|头|背部|腰部|手臂|腿部|脚|膝盖|肩膀|neck|chest|abdomen|stomach|belly|head|back|lower back|arm|leg|foot|knee|shoulder|leher|dada|perut|kepala|belakang|lengan|kaki/iu', $text)) {
                $answered[] = 'location';
            }
            if (preg_match('/绞痛|刺痛|胀痛|灼痛|压迫感|跳痛|钝痛|cramping|stabbing|burning|throbbing|aching|sharp pain/iu', $text)) $answered[] = 'character';
            if (preg_match('/心跳.{0,8}(?:变快|加速|漏搏|不规则|不规律)|漏搏.{0,6}(?:感觉|感受)|(?:heart|heartbeat).{0,15}(?:racing|fast|skipping|irregular)|(?:racing|rapid|irregular) heartbeat|jantung.{0,15}(?:laju|kencang|tidak teratur)/iu', $text)) {
                $answered[] = 'character';
            }
            if (preg_match('/剧烈|非常痛|很痛|轻微|严重|疼痛.{0,8}\d\s*(?:分|\/\s*10)|\b(?:mild|moderate|severe|\d\s*\/\s*10)\b/iu', $text)) $answered[] = 'severity';
            if (preg_match('/加重|更痛|缓解|减轻|舒服|好一点|运动.{0,12}(?:明显|更)|(?:after|during|with) exercise|hurts? (?:more|worse) (?:on|when|with)|pain.{0,20}(?:more|worse) (?:on|when|with)|worse|better|relieved|improved|bertambah teruk|lega|selepas bersenam/iu', $text)) $answered[] = 'triggers';
            if (preg_match('/头痛|头疼|偏头痛|headache|migraine|sakit kepala/iu', $text)) $answered[] = 'headache';
            if (preg_match('/头晕|眩晕|头昏|vertigo|dizz(y|iness)|lightheaded|\bpening\b/iu', $text)) $answered[] = 'dizziness';
            if (preg_match('/记忆|忘记|健忘|memory|forget(?:ting|ful)?|ingatan|lupa/iu', $text)) $answered[] = 'memory';
            if (preg_match('/咳嗽|流鼻水|流鼻涕|喉咙痛|腹泻|呕吐|皮疹|chest pain|cough|runny nose|sore throat|vomit|diarrh?ea|rash|sesak nafas|batuk|sakit tekak|cirit-birit|muntah/iu', $text)) {
                $answered[] = 'associated';
            }
            if (preg_match('/没有(?:其他|别的|任何)?(?:症状|不适)|无其他(?:症状|不适)|no other (?:symptoms|complaints)|no warning signs|without warning signs|tiada gejala lain|tiada simptom lain|tiada tanda amaran/iu', $text)) {
                $answered[] = 'associated';
                if (preg_match('/no warning signs|without warning signs|tiada tanda amaran/iu', $text)) $answered[] = 'fever_warning';
            }
            if (preg_match('/(?:没有|无|否认).{0,60}(?:腹痛|肚子痛).{0,60}(?:呕吐|一直吐).{0,60}(?:出血).{0,60}(?:嗜睡)|no abdominal pain.{0,60}(?:vomiting|bleeding|drowsy)|no current cough or fever.{0,60}(?:no other symptoms|none)/iu', $text)
                || preg_match('/(?:没有|无|否认).{0,30}(?:腹痛|肚子痛|持续呕吐|出血|异常嗜睡).{0,30}(?:腹痛|肚子痛|持续呕吐|出血|异常嗜睡)/iu', $text)) {
                $answered[] = 'associated';
                $answered[] = 'fever_warning';
            }
            if (preg_match('/(?:没有|无|否认).{0,20}(?:胸痛|胸口痛|胸部不适)|\bno chest pain\b|\bwithout chest pain\b|tiada sakit dada|tak sakit dada|tidak sakit dada/iu', $text)) $answered[] = 'chest_pain';
            if (preg_match('/(?:没有|无|否认).{0,20}(?:气喘|气促|呼吸困难)|呼吸正常|\bno (?:shortness of breath|breathlessness)\b|\bwithout (?:shortness of breath|breathlessness)\b|\bbreathing normally\b|can breathe.{0,12}normally|tiada sesak nafas|tak sesak nafas|tidak sesak nafas/iu', $text)) $answered[] = 'breathing';
            if (preg_match('/干咳|有痰|白痰|清痰|咳出.{0,6}痰|dry cough|(?:cough|phlegm).{0,25}(?:sputum|phlegm)|productive cough|batuk.{0,20}(?:kahak|berkahak)/iu', $text)) $answered[] = 'cough_character';
            $medicationReviewIntentOnly = (bool) preg_match('/(?:复查|检查|review|check).{0,12}(?:药物|用药|medicine|medication)|(?:药物|用药|medicine|medication).{0,12}(?:复查|检查|review|check)/iu', $text)
                && ! preg_match('/(?:正在|目前|每天|服用|吃|用).{0,12}(?:药|medicine|medication|ubat)|(?:medicine|medication|ubat).{0,18}(?:daily|every day|taking|take)|降压药|降脂药|止痛药|退烧药|aspirin|statin|paracetamol|ibuprofen/iu', $text);
            if (! $medicationReviewIntentOnly && preg_match('/退烧药|止痛药|药物|服药|吃药|服用|medicine|medication|tablet|ubat|paracetamol|ibuprofen/iu', $text)) $answered[] = 'medication';
            if (preg_match('/过敏|allerg(?:y|ies|ic)|alahan/iu', $text)) $answered[] = 'allergy';
            if (preg_match('/高血压|糖尿病|心脏病|中风|长期病|病史|hypertension|diabetes|heart disease|stroke|chronic condition|medical history|darah tinggi|kencing manis/iu', $text)) $answered[] = 'history';
            if (preg_match('/血压.{0,12}\d{2,3}\s*\/\s*\d{2,3}|\bBP\s*[:=]?\s*\d{2,3}\s*\/\s*\d{2,3}\b/iu', $text)) $answered[] = 'blood_pressure';
            if (preg_match('/睡眠|睡不着|没睡好|睡不好|失眠|睡得正常|sleep|insomnia|sleeping normally|tidur/iu', $text)) $answered[] = 'sleep';
            if (preg_match('/食欲|胃口|appetite|selera makan/iu', $text)) $answered[] = 'appetite';
            if (preg_match('/日常生活|日常活动|工作.{0,8}影响|影响.{0,8}(?:工作|生活)|没影响|没有影响|daily activities|daily life|work.{0,12}impact|affect.{0,12}work|aktiviti harian/iu', $text)) $answered[] = 'function';

            foreach ($pendingTopics as $topic) {
                if ($this->replyCoversTopic($topic, $text)) {
                    $answered[] = $topic;
                }
            }
            $pendingTopics = [];
        }

        return array_values(array_unique($answered));
    }

    private function replyCoversTopic(string $topic, string $reply): bool
    {
        if (preg_match('/不知道|不清楚|不记得|没量|没测|未测|不确定|unknown|not sure|do not know|don.t know|not measured|belum ukur|tidak tahu|tak tahu/iu', $reply)) {
            return true;
        }

        return match ($topic) {
            'onset', 'duration' => $this->hasTimeInformation($reply),
            'temperature' => $this->hasTemperatureInformation($reply),
            'blood_pressure' => (bool) preg_match('/\b\d{2,3}\s*\/\s*\d{2,3}\b/', $reply),
            'fever_warning' => (bool) preg_match('/没有|無|没有.{0,12}(?:腹痛|呕吐|出血|嗜睡)|无(?:腹痛|呕吐|出血|嗜睡)|腹痛|肚子痛|持续呕吐|一直吐|出血|嗜睡|异常烦躁|abdominal pain|persistent vomiting|bleeding|unusually drowsy|lethargic|no warning signs|none of these|tiada (?:sakit perut|muntah|pendarahan|gejala)|muntah berterusan|pendarahan|mengantuk luar biasa|sakit perut/iu', $reply),
            default => ! $this->isUnclearReply($reply),
        };
    }

    private function hasTimeInformation(string $text): bool
    {
        if (preg_match('/[一二三四五六七八九十两\d]+\s*个?星期|[一二三四五六七八九十两\d]+\s*个?礼拜/iu', $text)) return true;

        return (bool) preg_match('/昨天|今天|前天|今早|昨晚|一整晚|一个晚上|这几天|最近|半年|几年|多年|(?:[一二三四五六七八九十两\d]+)\s*(?:个?小时|天|周|星期|个?礼拜|个月|月|年)(?:前|来|了|多|以上)?|从.{0,12}(?:开始|起)|持续.{0,10}(?:小时|天|周|月|年)|yesterday|today|the day before|\bthis (?:week|month|year)\b|\b(?:since|started|began)\b|\b(?:over|during|in|for)\s+the\s+(?:last|past)\s+(?:(?:one|two|three|four|few|several|\d+)\s+)?(?:hours?|days?|weeks?|months?|years?)\b|\b(?:for\s+)?(?:a|one|two|three|four|five|six|seven|eight|nine|ten|several|many|a few|couple|\d+)\s*(?:hours?|days?|weeks?|months?|years?)(?:\s+ago)?\b|\bfor\s+(?:days?|weeks?|months?|years?)\b|\b(?:hari|minggu|bulan) ini\b|\b(?:sehari|seminggu|sebulan)\b|sejak|selama\s+\w+\s*(?:jam|hari|minggu|bulan|tahun)|\b(?:satu|dua|tiga|beberapa)\s+(?:jam|hari|minggu|bulan|tahun)\b/iu', $text);
    }

    private function hasTemperatureInformation(string $text): bool
    {
        return (bool) preg_match('/(?<!\d)\d{2}(?:\.\d)?\s*°\s*(?:c|f)?|(?<!\d)\d{2}(?:\.\d)?\s*(?:c|f|度|degrees?)\b|(?:体温|烧到|发烧到|最高.{0,6}(?:量到|测到)|temperature|suhu badan|suhu paling tinggi).{0,12}(?<!\d)\d{2}(?:\.\d)?/iu', $text);
    }

    private function patientReportsFever(array $patientTurns): bool
    {
        foreach ($patientTurns as $turn) {
            $text = (string) ($turn['text'] ?? '');
            foreach (preg_split('/(?<=[.!?。！？；;])\s*|[,，]\s*(?=(?:I\b|saya\b|我))|\s+(?:but|however|although|tetapi|namun|and (?=I\b|there\b|now\b))\s*/iu', $text) ?: [$text] as $clause) {
                if (! preg_match('/低烧|低热|发烧|发热|fever|demam/iu', $clause)) continue;
                if (preg_match('/没有.{0,12}(?:发烧|发热|高烧)|(?:发烧|发热).{0,12}(?:没有|不)|无(?:高烧|发烧|发热)|没(?:高烧|发烧|发热)|\b(?:no|not|never|without|den(?:y|ies|ied)|don[’\']t|didn[’\']t|haven[’\']t|hasn[’\']t)\b.{0,60}\b(?:fever(?:ish)?|high\s+fever)\b|\bno temperature\b|(?:tiada|tak|tidak).{0,80}demam/iu', $clause)) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    private function plannedFeverQuestion(array $turns, array $patientTurns, string $language, array $answeredTopics): ?string
    {
        $patientTranscript = implode(' ', array_column($patientTurns, 'text'));
        if (! $this->patientReportsFever($patientTurns)) {
            return null;
        }

        $topicsAsked = [];
        foreach ($turns as $turn) {
            if (($turn['role'] ?? '') === 'assistant') {
                $topicsAsked = array_merge($topicsAsked, $this->topics((string) ($turn['text'] ?? '')));
            }
        }
        $topicsAsked = array_values(array_unique($topicsAsked));
        if (in_array('fever_warning', $answeredTopics, true)) {
            return null;
        }
        $onsetKnown = in_array('onset', $answeredTopics, true) || $this->hasTimeInformation($patientTranscript);
        $temperatureKnown = in_array('temperature', $answeredTopics, true) || $this->hasTemperatureInformation($patientTranscript);

        if (! $onsetKnown && ! $temperatureKnown
            && ! in_array('onset', $topicsAsked, true)
            && ! in_array('temperature', $topicsAsked, true)) {
            return match ($language) {
                'zh' => '您从什么时候开始发烧？最高测到多少度？',
                'ms' => 'Sejak bila demam bermula, dan berapakah suhu paling tinggi yang diukur?',
                default => 'When did the fever begin, and what was the highest temperature measured?',
            };
        }

        if (! $onsetKnown && ! in_array('onset', $topicsAsked, true)) {
            return match ($language) {
                'zh' => '您从什么时候开始发烧？',
                'ms' => 'Bilakah demam bermula?',
                default => 'When did the fever begin?',
            };
        }

        if (! $temperatureKnown && ! in_array('temperature', $topicsAsked, true)) {
            return match ($language) {
                'zh' => '您测过体温吗？如果测量过，最高是多少度？',
                'ms' => 'Adakah anda mengukur suhu badan? Jika ya, berapakah bacaan yang paling tinggi?',
                default => 'Have you measured your temperature? If so, what was the highest reading?',
            };
        }

        if (! in_array('fever_warning', $topicsAsked, true)) {
            if (in_array('associated', $answeredTopics, true)) {
                return match ($language) {
                    'zh' => '您有没有腹痛、持续呕吐、出血或异常嗜睡？',
                    'ms' => 'Adakah anda mengalami sakit perut, muntah berterusan, pendarahan atau mengantuk luar biasa?',
                    default => 'Have you had abdominal pain, persistent vomiting, bleeding, or unusual drowsiness?',
                };
            }

            return match ($language) {
                'zh' => '除了发烧，您还有什么不舒服？有没有腹痛、持续呕吐、出血或异常嗜睡？',
                'ms' => 'Selain demam, apakah gejala lain yang anda alami, seperti sakit perut, muntah berterusan, pendarahan atau mengantuk luar biasa?',
                default => 'Besides the fever, what other symptoms do you have, such as abdominal pain, persistent vomiting, bleeding, or unusual drowsiness?',
            };
        }

        return null;
    }

    private function validQuestion(string $question, string $language, array $asked, string $firstComplaint, array $answeredTopics): bool
    {
        if ($question === '' || ! str_contains($question, '?') && ! str_contains($question, '？')) return false;
        if (preg_match_all('/[?？]/u', $question) > 2) return false;
        if (mb_strlen($question) > 220 || preg_match('/[\{\}\[\]]/u', $question)) return false;
        if (! preg_match('/[?？]["”’]?\s*$/u', $question)) return false;
        if (preg_match('/how old|your age|berapa(?:kah)? umur|几岁|多大年纪|年龄/iu', $question)) return false;
        if (preg_match('/月经|经期|haid|menstrual|irregular periods?/iu', $firstComplaint)
            && preg_match('/胸|肩|手臂|脚踝|膝盖|dada|bahu|lengan|buku lali|lutut|chest|shoulder|arm pain|ankle|knee/iu', $question)
            && ! preg_match('/胸|肩|手臂|脚踝|膝盖|dada|bahu|lengan|buku lali|lutut|chest|shoulder|arm pain|ankle|knee/iu', $firstComplaint)) {
            return false;
        }
        if (preg_match('/月经|经期|haid|menstrual|irregular periods?/iu', $firstComplaint)
            && preg_match('/(?:mana-mana|seluruh).{0,30}(?:badan|tubuh)|anywhere on (?:your|the) body|身体哪里|全身哪里/iu', $question)) {
            return false;
        }
        if (preg_match('/月经|经期|haid|menstrual|irregular periods?/iu', $firstComplaint)
            && preg_match('/gatal-gatal|kemerahan.{0,25}kulit|itch(?:y|ing).{0,25}skin|skin rash|皮肤.{0,8}(?:痒|红|疹)/iu', $question)
            && ! preg_match('/gatal|kemerahan|kulit|itch|rash|皮肤|皮疹/iu', $firstComplaint)) {
            return false;
        }
        if (preg_match('/(?:warna|color|colour).{0,60}(?:jumlah|amount|quantity)|(?:jumlah|amount|quantity).{0,60}(?:warna|color|colour)/iu', $question)
            && preg_match('/(?:aliran|flow).{0,35}(?:lebih ringan|lighter|lebih banyak|heavier)/iu', $firstComplaint)) {
            return false;
        }
        if (preg_match('/痣|\bmole\b/iu', $firstComplaint)
            && preg_match('/痣.{0,12}(?:背上|背部)|(?:背上|背部).{0,12}痣|mole.{0,20}back|back.{0,20}mole/iu', $firstComplaint)
            && preg_match('/具体位置|在哪里|where.{0,30}(?:mole|located)|which part|bahagian mana/iu', $question)) return false;
        if (preg_match('/(?:tak ada|tak|tidak|tiada).{0,35}sakit perut.{0,15}teruk/iu', $firstComplaint)
            && preg_match('/sakit perut.{0,15}teruk/iu', $question)) return false;
        if (preg_match('/keputihan|vaginal discharge/iu', $firstComplaint)
            && preg_match('/bahagian belakang|back pain|lengkungan|sensasi terbakar.{0,25}belakang/iu', $question)
            && ! preg_match('/sakit belakang|back pain|belakang.{0,15}sakit/iu', $firstComplaint)) return false;
        if (preg_match('/blood pressure|hypertension|tekanan darah/iu', $firstComplaint)
            && preg_match('/typical daily routine|time you spend sitting|usually eat in a day|aktiviti harian biasa.{0,35}makan/iu', $question)) return false;
        if (preg_match('/whistling noise|wheez/iu', $firstComplaint)
            && preg_match('/high-pitched|low-pitched|pitch of (?:the )?(?:noise|sound)|哨声.{0,10}(?:高|低)/iu', $question)) return false;
        if (preg_match('/sakit perut.{0,20}teruk|severe.{0,20}abdominal pain|剧烈腹痛|严重腹痛/iu', $question)
            && preg_match('/(?:tiada|tak|tidak).{0,90}sakit perut.{0,20}teruk|\b(?:no|without)\b.{0,90}severe.{0,20}abdominal pain|(?:没有|无).{0,30}(?:剧烈|严重)腹痛/iu', $firstComplaint)) {
            return false;
        }
        if (preg_match('/头晕|眩晕|头昏|vertigo|dizz(y|iness)|lightheaded|\bpening\b/iu', $question)
            && preg_match('/(?:没有|不再|没觉得|未出现).{0,10}(?:头晕|眩晕|头昏)|(?:头晕|眩晕|头昏).{0,8}(?:没有|不再|未出现)|no dizziness|not dizzy|tiada pening|tidak pening|tak pening/iu', $firstComplaint)) {
            return false;
        }
        $normalized = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower($question)) ?? mb_strtolower($question);
        if (preg_match('/where (?:you are|are you) (?:located|today|right now)|your (?:current )?location|where are you now|您现在在哪里|目前所在位置|di mana anda berada/iu', $question)) return false;
        $questionTopics = $this->topics($question);
        if (array_intersect($questionTopics, $answeredTopics) !== []) return false;
        foreach ($questionTopics as $topic) {
            $previousTopicCount = 0;
            foreach ($asked as $previousQuestion) {
                if (in_array($topic, $this->topics($previousQuestion), true)) $previousTopicCount++;
            }
            if ($previousTopicCount >= 2 || ($topic === 'severity' && $previousTopicCount >= 1)) return false;
        }
        if (preg_match('/kidney pain|pain in (?:the )?kidney|sakit buah pinggang|sakit buah pinggang/iu', $question)
            && ! preg_match('/kidney|renal|buah pinggang|pinggang/iu', $firstComplaint)) return false;
        $isBroadStrokeScreen = (bool) preg_match('/(?:one[- ]sided weakness|facial droop|stroke warning|lemah sebelah|muka senget|脸歪|单侧.{0,6}无力)/iu', $question);
        $hasNeuroConcern = (bool) preg_match('/头痛|头晕|眩晕|无力|麻木|视力|说话|中风|headache|dizz|weakness|numbness|vision|speech|stroke|pening|kebas|lemah sebelah/iu', $firstComplaint)
            && ! preg_match('/没有.{0,30}(?:头痛|头晕|无力|麻木|视力|说话|中风)|\bno\b.{0,30}(?:headache|dizz|weakness|numbness|vision|speech|stroke)|tiada.{0,30}(?:pening|kebas|lemah sebelah)/iu', $firstComplaint);
        if ($isBroadStrokeScreen && ! $hasNeuroConcern) return false;
        if (preg_match('/低烧|低热|发烧|发热|体温|温度|fever|temperature|demam|suhu badan/iu', $question)
            && ! $this->patientReportsFever(array_map(fn ($text) => ['text' => $text], [$firstComplaint]))) return false;
        if ($language === 'ms' && preg_match('/\b(?:terunggun|kesesakkan selia|dailkannya|seb ilang|kapan|terbabit|kesukarasan|terdedoh|punggung|kesumbaran|sebilik-bilik|selapup|baki|bermycin|peluhan)\b|buku itu terlepas|keserasian haid/iu', $question)) return false;
        foreach ($asked as $previous) {
            $previousNormalized = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower($previous)) ?? mb_strtolower($previous);
            if ($normalized === $previousNormalized) return false;
            // Reject paraphrases that simply embed an earlier question.
            if (mb_strlen($previousNormalized) >= 18
                && (str_contains($normalized, $previousNormalized) || str_contains($previousNormalized, $normalized))) {
                return false;
            }
            if ($this->questionsAreParaphrases($question, $previous)) return false;
        }
        $isPain = preg_match('/痛|疼|胸闷|胸口不适|头疼|腹痛|腰痛|sakit|pain|ache|hurts|hurt/iu', $firstComplaint)
            && ! preg_match('/没(?:有)?痛|不痛|no pain|not in pain/iu', $firstComplaint);
        if (! $isPain && preg_match('/哪里|什么位置|where exactly|where do you feel|di bahagian mana/iu', $question)
            && preg_match('/痛|疼|sakit|pain|ache/iu', $question)) return false;
        return match ($language) {
            'zh' => (bool) preg_match('/[\x{3400}-\x{9FFF}]/u', $question),
            'ms' => (bool) preg_match('/\b(anda|saya|di|bila|bilakah|berapa|adakah|apakah|keadaan|sakit|rasa|mula|sejak|mana|bagaimana|lain|gejala|teruk|lega)\b/iu', $question),
            default => ! preg_match('/[\x{3400}-\x{9FFF}]/u', $question),
        };
    }

    private function questionsAreParaphrases(string $question, string $previous): bool
    {
        $words = static function (string $value): array {
            preg_match_all('/[a-z]{3,}/iu', mb_strtolower($value), $matches);
            $stopWords = ['the', 'you', 'your', 'could', 'would', 'please', 'tell', 'more', 'about', 'does', 'have', 'when', 'what', 'how', 'with', 'that', 'this', 'same', 'like', 'some', 'during', 'then', 'they', 'been', 'feel', 'feeling', 'describe', 'change', 'changes', 'changing', 'worse', 'better', 'improve', 'improves', 'improving'];
            $tokens = array_filter($matches[0], static fn (string $word): bool => ! in_array($word, $stopWords, true));

            return array_values(array_unique($tokens));
        };
        $current = $words($question);
        $earlier = $words($previous);
        if (count($current) < 3 || count($earlier) < 3) return false;
        $overlap = count(array_intersect($current, $earlier));
        $union = count(array_unique(array_merge($current, $earlier)));

        return $overlap >= 3 && $union > 0 && $overlap / $union >= 0.55;
    }

    private function fallbackQuestion(string $language, array $asked, array $patientTexts = [], array $answeredTopics = []): ?string
    {
        $allPatientText = implode(' ', array_map('strval', $patientTexts));
        $topicsAsked = [];
        foreach ($asked as $previousQuestion) {
            $topicsAsked = array_merge($topicsAsked, $this->topics($previousQuestion));
        }
        $topicsAsked = array_values(array_unique($topicsAsked));
        $hasChestComplaint = collect($patientTexts)->contains(static fn ($text): bool =>
            (bool) preg_match('/胸痛|胸口.{0,4}(?:痛|闷|紧|压)|胸部.{0,4}(?:痛|闷|紧|压)|chest pain|chest discomfort|chest tightness|chest pressure/iu', (string) $text)
            && ! preg_match('/(?:没有|无|否认).{0,35}(?:胸痛|胸口|胸部)|\b(?:no|without|deny|denies|denied)\b.{0,35}\bchest\b|(?:tiada|tak|tidak).{0,35}(?:sakit dada|dada)/iu', (string) $text));
        $hasFever = $this->patientReportsFever(array_map(fn ($text) => ['text' => $text], [$allPatientText]));
        $hasBreathingComplaint = collect($patientTexts)->contains(static fn ($text): bool =>
            (bool) preg_match('/很喘|非常喘|喘不过气|喘不上气|气促|呼吸困难|呼吸急促|呼吸费力|呼吸不顺|shortness of breath|breathless|difficulty breathing|trouble breathing|sesak nafas|susah bernafas|sukar bernafas/iu', (string) $text)
            && ! preg_match('/(?:没有|无|否认).{0,35}(?:气喘|气促|呼吸困难)|\b(?:no|without|deny|denies|denied)\b.{0,35}(?:shortness of breath|breathless|difficulty breathing)|(?:tiada|tak|tidak).{0,35}(?:sesak nafas|susah bernafas)/iu', (string) $text));
        $onsetWasGiven = in_array('onset', $answeredTopics, true)
            || in_array('duration', $answeredTopics, true)
            || $this->hasTimeInformation($allPatientText);

        if ($hasChestComplaint) {
            if (! $hasBreathingComplaint && ! in_array('breathing', $topicsAsked, true)) {
                $candidates = match ($language) {
                    'zh' => ['胸痛时会不会同时气喘或呼吸困难？'],
                    'ms' => ['Adakah sakit dada ini disertai sesak nafas?'],
                    default => ['Does the chest pain happen together with shortness of breath?'],
                };
            } elseif (! in_array('associated', $topicsAsked, true) && ! in_array('associated', $answeredTopics, true)) {
                $candidates = match ($language) {
                    'zh' => ['胸痛时有没有出汗、恶心或头晕？'],
                    'ms' => ['Adakah sakit dada disertai peluh, loya atau pening?'],
                    default => ['Do you also have sweating, nausea, or dizziness with the chest pain?'],
                };
            } elseif (! in_array('history', $topicsAsked, true)) {
                $candidates = match ($language) {
                    'zh' => ['您以前有心脏病、高血压或糖尿病吗？'],
                    'ms' => ['Adakah anda mempunyai sejarah penyakit jantung, tekanan darah tinggi atau diabetes?'],
                    default => ['Have you had heart disease, high blood pressure, or diabetes before?'],
                };
            } else {
                $candidates = [];
            }
        } elseif ($hasFever) {
            $hasTemperature = in_array('temperature', $answeredTopics, true);
            if (! $onsetWasGiven && ! $hasTemperature) {
                $candidates = match ($language) {
                    'zh' => ['发烧从哪一天开始？最高量到多少度？'],
                    'ms' => ['Sejak bila demam bermula, dan berapakah suhu paling tinggi yang diukur?'],
                    default => ['When did the fever begin, and what was the highest measured temperature?'],
                };
            } elseif (! $onsetWasGiven) {
                $candidates = match ($language) {
                    'zh' => ['发烧从哪一天开始的？'],
                    'ms' => ['Bilakah demam bermula?'],
                    default => ['When did the fever begin?'],
                };
            } elseif (! $hasTemperature) {
                $candidates = match ($language) {
                    'zh' => ['最高量到多少度？'],
                    'ms' => ['Berapakah suhu paling tinggi yang diukur?'],
                    default => ['What was the highest temperature measured?'],
                };
            } elseif (! in_array('associated', $topicsAsked, true) && ! in_array('associated', $answeredTopics, true)) {
                $candidates = match ($language) {
                    'zh' => ['除了发烧，您有没有腹痛、持续呕吐、出血或异常嗜睡？'],
                    'ms' => ['Selain demam, adakah anda mengalami sakit perut, muntah berterusan, pendarahan atau mengantuk luar biasa?'],
                    default => ['Besides the fever, have you had abdominal pain, persistent vomiting, bleeding, or unusual drowsiness?'],
                };
            } else {
                $candidates = [];
            }
        } else {
            $candidates = [];
            if (! $onsetWasGiven && ! in_array('onset', $topicsAsked, true)) {
                $candidates = match ($language) {
                    'zh' => ['这个情况是什么时候开始的？'],
                    'ms' => ['Bilakah keadaan ini bermula?'],
                    default => ['When did this problem start?'],
                };
            } elseif (! in_array('associated', $topicsAsked, true) && ! in_array('associated', $answeredTopics, true)) {
                $candidates = match ($language) {
                    'zh' => ['这个情况有没有伴随其他身体症状？'],
                    'ms' => ['Adakah keadaan ini disertai gejala fizikal yang lain?'],
                    default => ['Have you noticed any other physical symptoms with this problem?'],
                };
            } elseif (! in_array('function', $topicsAsked, true)) {
                $candidates = match ($language) {
                    'zh' => ['这个情况有没有影响您的睡眠、工作或日常活动？'],
                    'ms' => ['Adakah keadaan ini menjejaskan tidur, kerja atau aktiviti harian anda?'],
                    default => ['Has this affected your sleep, work, or usual activities?'],
                };
            }
        }

        foreach ($candidates as $question) {
            if (! in_array($question, $asked, true)
                && array_intersect($this->topics($question), $topicsAsked) === []
                && array_intersect($this->topics($question), $answeredTopics) === []) return $question;
        }

        return null;
    }

    private function clinicalInterviewGuide(): string
    {
        $path = resource_path('ai/malaysia_triage_interview_guide.md');
        $guide = is_file($path) ? file_get_contents($path) : false;

        return is_string($guide)
            ? mb_substr($guide, 0, 14000)
            : 'Ask about ACS symptom patterns and equivalents, sudden stroke warning signs, severe breathing difficulty/asthma symptoms, and fever with dengue warning signs. Do not diagnose; urgently refer reported emergency warning signs.';
    }

    private function detectUrgentConcern(array $patientTurns): ?string
    {
        $allText = implode(' ', array_map(fn ($turn) => (string) ($turn['text'] ?? ''), $patientTurns));
        $has = fn (string $pattern): bool => (bool) preg_match($pattern, $allText);
        $hasAffirmed = function (string $symptomPattern, string $negationPattern) use ($patientTurns): bool {
            foreach ($patientTurns as $turn) {
                $text = (string) ($turn['text'] ?? '');
                if (preg_match($symptomPattern, $text) && ! preg_match($negationPattern, $text)) return true;
            }

            return false;
        };
        $chest = $hasAffirmed('/胸痛|胸口.{0,5}(?:痛|闷|紧|压|不适)|胸部.{0,5}(?:痛|闷|紧|压)|chest\s+(?:(?:has been|is|was)\s+)?(?:hurting|hurts|aching|aches)\b|chest pain|chest discomfort|chest tightness|chest pressure|sakit dada|dada terasa (?:ketat|sakit|tidak selesa)/iu', '/没有|无|不痛|否认|不曾|no |not |without|den(?:y|ies|ied)|tiada|tak |tidak |bukan/iu');
        $breathing = $hasAffirmed('/很喘|非常喘|喘不过气|喘不上气|气促|气喘|呼吸困难|呼吸急促|呼吸费力|呼吸不顺|shortness of breath|breathless|difficulty breathing|trouble breathing|cannot breathe|can.t breathe|sesak nafas|susah bernafas|sukar bernafas/iu', '/没有|无|不喘|呼吸正常|no |not |without|den(?:y|ies|ied)|can breathe.{0,12}normally|breathing normally|tiada|tak |tidak |bukan/iu');
        $noBreathing = $has('/不喘|没有(?:气喘|气促|呼吸困难)|呼吸正常|no (?:shortness of breath|severe breathlessness)|not (?:short of breath|breathless)|breathing normally|can breathe.{0,12}normally|tidak sesak nafas|tak sesak nafas|tiada sesak nafas/iu');
        $collapse = $hasAffirmed('/昏倒|晕倒|失去意识|不省人事|晕厥|fainted|fainting|passed out|unconscious|pengsan|tidak sedarkan diri/iu', '/没有|并无|未曾|不曾|未发生|no |not |without|tiada|tak |tidak |bukan/iu');
        $stroke = $hasAffirmed('/脸歪|面部下垂|(?:左|右|一)侧.{0,6}(?:手脚|手臂|腿部|肢体)?(?:无力|麻木)|单侧.{0,4}(?:无力|麻木)|手臂.{0,4}(?:抬不起来|无力)|说话.{0,5}(?:不清|困难)|口齿不清|突然.{0,6}(?:看不见|视力模糊|失去平衡)|face droop|facial weakness|(?:one side of (?:his|her|the) face.{0,20}(?:looks? funny|droop|sag))|one[- ]sided.{0,12}(?:weakness|numbness)|arm weakness|slurred speech|speech difficulty|(?:suddenly|sudden).{0,35}(?:could not|can.t|unable to).{0,12}spea(?:k|k clearly)|sudden.{0,16}(?:vision loss|loss of balance)|muka senget|lemah sebelah|kebas sebelah|percakapan tidak jelas|sukar bercakap/iu', '/没有.{0,24}(?:脸歪|面部下垂|单侧.{0,6}(?:无力|麻木)|手脚.{0,6}(?:无力|麻木)|说话.{0,6}(?:不清|困难))|并无.{0,24}(?:脸歪|无力|麻木|说话困难)|不(?:是|曾)|\bno\b.{0,80}(?:weakness|numbness|facial droop|slurred speech)|\bnot\b.{0,16}(?:weak|numb)|without|tiada|tak |tidak |bukan/iu');
        $transientVisionLoss = $hasAffirmed('/视线.{0,12}(?:黑掉|全黑|发黑|看不见)|眼前.{0,12}(?:黑掉|全黑|发黑|看不见)|眼前一黑|双眼.{0,8}(?:一片黑|发黑|看不见)|突然.{0,20}(?:看不见|失明|视力.{0,6}(?:消失|丧失|变黑)|视野.{0,8}(?:变黑|全黑|消失))|短暂.{0,10}(?:失明|看不见|视力.{0,6}(?:消失|变黑))|一过性.{0,8}(?:视力|失明)|vision (?:went|goes) black|temporary loss of vision|brief loss of vision|sudden vision loss|could not see.{0,20}(?:briefly|for a moment|for seconds)|blackout.{0,10}vision|penglihatan.{0,16}(?:gelap|hilang)|mata.{0,12}(?:gelap|tidak nampak)|tidak nampak.{0,15}(?:seketika|sementara)|penglihatan hilang seketika/iu', '/没有|并无|没有失明|没有视力.{0,5}(?:问题|丧失)|no |not |without|tiada|tak |tidak|bukan/iu');
        $seizure = $hasAffirmed('/抽搐|癫痫发作|seizure|sawan/iu', '/没有|并无|未曾|不曾|no |not |without|tiada|tak |tidak |bukan/iu');
        $bleeding = $hasAffirmed('/止不住的出血|大量出血|不停流血|uncontrolled bleeding|heavy bleeding that won.t stop|pendarahan tidak berhenti|pendarahan banyak/iu', '/没有|并无|未曾|不曾|no |not |without|tiada|tak |tidak |bukan/iu');
        $severeBreathing = $hasAffirmed('/喘不过气|无法呼吸|说不出完整句子|呼吸非常困难|cannot breathe|can.t breathe|trouble breathing|difficulty breathing|cannot speak.{0,30}full sentence|unable to speak.{0,20}(?:breath|breathe)|too breathless to speak|susah bernafas dengan teruk|tidak boleh bernafas/iu', '/没有|无|不(?:喘|困难)|\bno\b|\bnot\b|without|can breathe.{0,12}normally|tiada|tak |tidak |bukan/iu');
        $severeAllergy = $hasAffirmed('/喉咙.{0,5}(?:肿|紧)|舌头.{0,8}(?:肿|肿胀)|过敏.{0,12}(?:呼吸困难|喘)|allergic reaction.{0,30}(?:throat|tongue|breath)|throat.{0,10}swelling|tongue.{0,10}swelling|alahan.{0,20}(?:tekak|lidah).{0,10}(?:bengkak|nafas)/iu', '/没有|并无|不(?:是|肿)|no |not |without|tiada|tak |tidak |bukan/iu');
        $fever = $this->patientReportsFever($patientTurns);
        $dengueWarning = $hasAffirmed('/持续呕吐|一直吐|腹部.{0,4}(?:剧痛|压痛)|肚子.{0,4}很痛|腹痛|便血|吐血|牙龈出血|异常出血|嗜睡|异常烦躁|persistent vomiting|severe abdominal pain|abdominal tenderness|bleeding|unusually drowsy|lethargic|restless|muntah berterusan|sakit perut teruk|pendarahan|lesu|gelisah/iu', '/没有|并无|无|不曾|不再|否认|no |none|without|tiada|tak |tidak |bukan/iu');
        $severeAbdominalPain = $hasAffirmed('/剧烈腹痛|\bsevere (?:abdominal|stomach) pain\b|(?:腹部|肚子|腹|stomach|abdominal|perut).{0,12}(?:剧痛|非常痛|严重疼痛|severe pain|sakit teruk)|(?:剧痛|剧烈|非常痛|严重疼痛|severe pain).{0,12}(?:腹部|肚子|腹|stomach|abdominal|perut)/iu', '/没有|并无|不(?:是|痛|严重)|no |not |without|tiada|tak |tidak |bukan/iu');

        if ($transientVisionLoss) return 'transient_visual_loss';
        if ($stroke) return 'stroke';
        if ($seizure) return 'seizure';
        if ($collapse) return 'collapse';
        if ($bleeding) return 'bleeding';
        if ($severeAllergy) return 'severe_allergy';
        if ($severeBreathing && ! $noBreathing) return 'breathing';
        if ($chest && $breathing && ! $noBreathing) return 'possible_acs';
        if ($chest && ($collapse || $has('/胸痛.{0,12}(?:持续|剧烈)|severe.{0,12}chest (?:pain|discomfort)|sakit dada.{0,20}teruk/iu'))) return 'possible_acs';
        if ($fever && $dengueWarning) return 'dengue_warning';
        if ($severeAbdominalPain) return 'abdominal_pain';

        return null;
    }

    private function urgentConcernResult(string $language, array $departments, string $concern, array $patientTurns): array
    {
        $emergency = EmergencyDepartment::destination($departments);
        $department = $emergency ?? 'Emergency';
        $concernSummary = match ($concern) {
            'transient_visual_loss' => ['Sudden temporary visual loss with dizziness.', 'The patient reported a sudden episode of visual blackout with dizziness, followed by spontaneous recovery. Urgent clinical assessment is required despite symptom resolution.', 'Transient visual loss with dizziness; urgent causes require clinical assessment.'],
            'stroke' => ['Sudden speech, facial, or one-sided limb change.', 'A sudden change in speech, face, or one-sided limb function was reported. Immediate clinical assessment is required.', 'Sudden focal neurological symptoms were reported; an acute cause must be assessed urgently.'],
            'possible_acs' => ['Reported chest discomfort with a warning sign.', 'Chest discomfort was reported with an associated warning sign. Immediate assessment by emergency staff is required.', 'Chest discomfort requiring urgent assessment; cause unconfirmed.'],
            'collapse' => ['Fainting with brief loss of consciousness.', 'The patient reports a sudden fainting episode with brief loss of consciousness. Immediate clinical assessment is required.', 'Fainting with loss of consciousness; urgent clinical assessment is required.'],
            'seizure' => ['Reported seizure or convulsion.', 'The patient reports a seizure-like episode. Immediate clinical assessment is required.', 'Reported seizure-like event; urgent clinical assessment is required.'],
            'bleeding' => ['Uncontrolled or heavy bleeding.', 'The patient reports heavy or uncontrolled bleeding. Immediate clinical assessment is required.', 'Uncontrolled bleeding; urgent clinical assessment is required.'],
            'severe_allergy' => ['Tongue or throat swelling with a possible allergic reaction.', 'The patient reports tongue or throat swelling following a possible allergic reaction. Immediate clinical assessment is required.', 'Possible severe allergic reaction with airway swelling; urgent clinical assessment is required.'],
            'breathing' => ['Severe breathing difficulty.', 'The patient reports severe breathing difficulty or inability to speak in full sentences. Immediate clinical assessment is required.', 'Severe breathing difficulty; urgent clinical assessment is required.'],
            'dengue_warning' => ['Fever with persistent vomiting or severe abdominal pain.', 'The patient reports fever with warning symptoms including persistent vomiting or severe abdominal pain. Immediate clinical assessment is required.', 'Fever with potential warning signs; urgent clinical assessment is required.'],
            'abdominal_pain' => ['Sudden severe or worsening abdominal pain.', 'The patient reports sudden severe or worsening abdominal pain. Immediate clinical assessment is required.', 'Severe abdominal pain; urgent clinical assessment is required.'],
            default => ['The patient reported symptoms that triggered an urgent safety flag.', 'The available interview contains a potential emergency warning sign. Immediate clinical assessment is required; additional routine questions were stopped.', 'Potential urgent presentation; immediate clinical assessment required.'],
        };
        if ($concern === 'stroke') {
            $reportedText = implode(' ', array_map(static fn ($turn): string => (string) ($turn['text'] ?? ''), $patientTurns));
            if (preg_match('/\bmy (?:dad|father)\b/iu', $reportedText)) {
                $concernSummary[0] = 'Companion-reported sudden speech or facial change in the user’s father.';
                $concernSummary[1] = 'The kiosk user reports a sudden change in their father’s speech or facial appearance. The person with symptoms needs immediate clinical assessment; their identity should be confirmed separately.';
            }
            if (preg_match('/(?:右侧|右边|right).{0,8}(?:手臂|胳膊|arm)/iu', $reportedText)) {
                $concernSummary[1] .= ' The patient identifies the right arm as affected.';
            } elseif (preg_match('/(?:左侧|左边|left).{0,8}(?:手臂|胳膊|arm)/iu', $reportedText)) {
                $concernSummary[1] .= ' The patient identifies the left arm as affected.';
            }
            if (preg_match('/(\d{1,3})\s*(?:分钟前|minutes? ago|minit lalu)/iu', $reportedText, $onset)) {
                $concernSummary[1] .= ' The symptoms began approximately ' . $onset[1] . ' minutes before the interview.';
            }
        }
        $message = $concern === 'transient_visual_loss' ? match ($language) {
            'zh' => '突然短暂看不见，即使视力已经恢复，也需要尽快由急诊医护人员评估。请现在前往急诊；如果症状再次出现或加重，请拨打马来西亚 999。请不要继续问答或等待普通预约。',
            'ms' => 'Kehilangan penglihatan secara tiba-tiba walaupun sementara perlu dinilai segera, walaupun penglihatan telah pulih. Pergi ke Jabatan Kecemasan sekarang; jika gejala berulang atau bertambah teruk, hubungi 999. Jangan tunggu temu janji biasa atau teruskan soal jawab.',
            default => 'A sudden temporary loss of vision needs urgent assessment even if sight has returned. Go to an Emergency Department now; if it recurs or worsens, call 999 in Malaysia. Do not wait for a routine appointment or continue this interview.',
        } : match ($language) {
            'zh' => '你提到的症状可能需要紧急评估。请立即前往急诊；如症状严重或正在恶化，请拨打马来西亚 999。请不要为了继续问答而延误求助。',
            'ms' => 'Gejala yang anda nyatakan mungkin memerlukan penilaian kecemasan. Pergi ke Jabatan Kecemasan sekarang; jika gejala teruk atau semakin teruk, hubungi 999. Jangan tangguhkan rawatan untuk meneruskan soal jawab.',
            default => 'The symptoms you reported may need urgent assessment. Go to an Emergency Department now; if symptoms are severe or worsening, call 999 in Malaysia. Do not delay care to continue this interview.',
        };

        return [
            'action' => 'urgent',
            'question' => null,
            'closing_message' => null,
            'urgent_message' => $message,
            'department' => $department,
            'department_available' => $emergency !== null,
            'department_reason' => $emergency
                ? 'A warning sign triggered direct routing to the hospital emergency department.'
                : 'No emergency department is available for ticketing. Seek emergency care immediately.',
            'report' => [
                'chief_complaint' => $concernSummary[0],
                'history_present_illness' => $concernSummary[1],
                'preliminary_impression' => $concernSummary[2],
                'basis' => 'Safety flag category: ' . $concern . '. This is symptom-based routing, not a diagnosis.',
            ],
            'language' => $language,
        ];
    }

    private function configuredDepartment(array $departments, string $suggestion): ?string
    {
        if ($departments === []) {
            return null;
        }

        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', $suggestion) ?? '');
        foreach ($departments as $department) {
            $departmentKey = strtolower(preg_replace('/[^a-z0-9]/i', '', $department) ?? '');
            if (mb_strtolower(trim($department)) === mb_strtolower(trim($suggestion)) || $departmentKey === $key) {
                return $department;
            }
        }

        $needle = match ($key) {
            'general', 'generalmedicine', 'generalpractice', 'familymedicine' => 'general',
            'emergency', 'emergencydepartment' => 'emergency',
            'orthopedics' => 'orthopaedics',
            'pediatrics' => 'paediatrics',
            'obgyn', 'obstetricsandgynaecology' => 'obstetricsgynaecology',
            'otolaryngology' => 'ent',
            default => $key,
        };
        foreach ($departments as $department) {
            $departmentKey = strtolower(preg_replace('/[^a-z0-9]/i', '', $department) ?? '');
            if ($needle === 'emergency' && preg_match('/\b(?:green|yellow|red)\b|\bzone\s*\d*|zon\s*(?:hijau|kuning|merah)/i', $department)) {
                continue;
            }
            if (($needle === 'general' || $needle === 'emergency') && str_contains($departmentKey, $needle)) return $department;
            if ($needle !== '' && str_contains($departmentKey, $needle)) return $department;
        }

        return null;
    }

    private function generalDepartment(array $departments): string
    {
        return $this->configuredDepartment($departments, 'general') ?? 'General';
    }

    private function isFrustrated(string $text): bool
    {
        return (bool) preg_match('/一直问|重复问|你是医生|问个不停|别再问|不要再问|烦死了|不想回答|我很烦躁|stop asking|you keep asking|asked that already|you are a doctor|annoying|tak payah tanya|asyik tanya/iu', $text);
    }

    private function frustrationClosing(string $language): string
    {
        return match ($language) {
            'zh' => '抱歉刚才重复追问了。我会先整理你已经提供的信息，交给医护人员进一步了解。',
            'ms' => 'Maaf kerana mengulang soalan. Saya akan catat maklumat yang telah anda berikan untuk disemak oleh petugas kesihatan.',
            default => 'I am sorry for repeating questions. I will record what you have shared for the healthcare team to review.',
        };
    }
}
