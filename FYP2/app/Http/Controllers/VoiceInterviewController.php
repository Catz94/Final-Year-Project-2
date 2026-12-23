<?php

namespace App\Http\Controllers;

use App\Services\LocalVoiceInterviewService;
use App\Services\InterviewTiming;
use App\Services\QueueTicketService;
use App\Services\EmergencyDepartment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class VoiceInterviewController extends Controller
{
    public function page(): View|RedirectResponse
    {
        $patientId = (int) session('patient_id', 0);
        $patient = DB::table('patients')->where('patientId', $patientId)->first();
        if (! $patient) {
            session()->forget(['patient_id', 'voice_sync_interview_id', 'voice_sync_started_at', 'voice_sync_final_report', 'voice_sync_saved_ticket_id']);
            return redirect()->route('patient-ui')->withErrors(['patient' => 'Please verify your identity before beginning the symptom interview.']);
        }

        $interviewId = (string) Str::uuid();
        $interviewTiming = InterviewTiming::current();
        session()->put([
            'voice_sync_interview_id' => $interviewId,
            'voice_sync_timing' => $interviewTiming,
            'voice_sync_started_at' => null,
            'voice_sync_final_report' => null,
            'voice_sync_saved_ticket_id' => null,
        ]);

        $history = DB::table('medical_history')
            ->where('patientId', $patientId)
            ->orderByDesc('lastUpdated')
            ->limit(5)
            ->get(['chiefComplaint', 'presentIllness', 'medicationHistory', 'diagnosis', 'plan', 'lastUpdated'])
            ->map(fn ($row) => (array) $row)
            ->all();

        return view('voiceSync', [
            'patient' => $patient,
            'interviewId' => $interviewId,
            'interviewTiming' => $interviewTiming,
            'medicalHistory' => $history,
            'age' => $patient->dateOfBirth ? \Carbon\Carbon::parse($patient->dateOfBirth)->age : null,
        ]);
    }

    public function transcribe(Request $request): JsonResponse
    {
        $patientId = (int) session('patient_id', 0);
        if (! $patientId || ! DB::table('patients')->where('patientId', $patientId)->exists()) {
            return response()->json(['message' => 'Patient session expired. Verify your identity again.'], 401);
        }

        $validated = $request->validate([
            'interviewId' => ['required', 'uuid', function ($attribute, $value, $fail): void {
                if ($value !== session('voice_sync_interview_id')) $fail('This interview has expired. Reload the page to start again.');
            }],
            'language' => ['nullable', 'in:auto,zh,en,ms'],
            'audio' => ['required', 'file', 'max:30720', 'mimes:webm,ogg,mp4,wav,mp3,m4a'],
        ]);

        if (! session('voice_sync_started_at')) {
            session(['voice_sync_started_at' => now()->timestamp]);
        }

        $audio = $request->file('audio');
        $language = $validated['language'] ?? 'auto';
        $url = rtrim((string) config('services.whisper.url', 'http://127.0.0.1:5101'), '/')
            . '/transcribe?language=' . rawurlencode($language);

        try {
            $response = Http::connectTimeout(5)
                ->timeout(300)
                ->attach(
                    'audio',
                    file_get_contents($audio->getRealPath()),
                    $audio->getClientOriginalName(),
                    ['Content-Type' => $audio->getMimeType() ?: 'application/octet-stream']
                )
                ->post($url);
        } catch (ConnectionException $exception) {
            report($exception);
            return response()->json(['message' => 'Could not reach the local Whisper service. Check that the Python service is running on port 5101.'], 502);
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'The Whisper request failed inside Laravel. Check the Laravel log for details.'], 500);
        }

        if (! $response->successful()) {
            return response()->json(['message' => (string) ($response->json('detail') ?? 'Whisper could not transcribe this recording.')], $response->status());
        }

        return response()->json([
            'text' => (string) $response->json('text', ''),
            'language' => $this->interviewLanguageHint($response->json('language', $language)),
            'language_probability' => $response->json('language_probability'),
        ]);
    }

    public function interview(Request $request, LocalVoiceInterviewService $service): JsonResponse
    {
        $patientId = (int) session('patient_id', 0);
        if (! $patientId || ! DB::table('patients')->where('patientId', $patientId)->exists()) {
            return response()->json(['message' => 'Patient session expired. Verify your identity again.'], 401);
        }

        $validated = $request->validate([
            'interviewId' => ['required', 'uuid', function ($attribute, $value, $fail): void {
                if ($value !== session('voice_sync_interview_id')) $fail('This interview has expired. Reload the page to start again.');
            }],
            'turns' => ['required', 'array', 'min:1', 'max:40'],
            'turns.*.role' => ['required', 'in:patient,assistant'],
            'turns.*.text' => ['required', 'string', 'max:4000'],
            'turns.*.language' => ['nullable', 'string', 'max:35'],
            'finalize' => ['sometimes', 'boolean'],
        ]);

        $turns = $validated['turns'];
        foreach ($turns as &$turn) {
            if (isset($turn['language'])) {
                $turn['language'] = $this->interviewLanguageHint($turn['language']);
            }
        }
        unset($turn);
        if (! collect($turns)->contains(fn ($turn) => $turn['role'] === 'patient')) {
            throw ValidationException::withMessages(['turns' => 'Add a patient response before requesting the next interview step.']);
        }
        if (! session('voice_sync_started_at')) {
            session(['voice_sync_started_at' => now()->timestamp]);
        }

        $elapsed = now()->timestamp - (int) session('voice_sync_started_at');
        $timing = session('voice_sync_timing', InterviewTiming::DEFAULTS);
        $deadline = $timing['interview_seconds'];
        $graceEnd = $deadline + $timing['interview_grace_seconds'];
        $finalize = (bool) ($validated['finalize'] ?? false) || $elapsed >= $deadline;
        if ($elapsed > $graceEnd) {
            $last = array_key_last($turns);
            if ($last !== null && $turns[$last]['role'] === 'patient' && $last > 0 && $turns[$last - 1]['role'] === 'assistant') {
                array_pop($turns); // Do not accept a last answer received after the grace period.
            }
            $finalize = true;
        }

        $patient = DB::table('patients')->where('patientId', $patientId)->first();
        $history = DB::table('medical_history')
            ->where('patientId', $patientId)
            ->orderByDesc('lastUpdated')
            ->limit(5)
            ->get(['chiefComplaint', 'presentIllness', 'medicationHistory', 'diagnosis', 'plan', 'lastUpdated'])
            ->map(fn ($row) => (array) $row)
            ->all();
        $patientContext = [
            'age' => $patient?->dateOfBirth ? \Carbon\Carbon::parse($patient->dateOfBirth)->age : null,
            'gender' => $patient->gender ?? null,
            'medical_history' => $history,
            'departments' => DB::table('department as d')
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('doctor as available_doctor')
                    ->whereColumn('available_doctor.deptId', 'd.deptId')->where('available_doctor.isAvailable', 1))
                ->orderBy('d.deptName')->pluck('d.deptName')->all(),
        ];

        try {
            $service->setResponseBudget($finalize ? 12 : min(25, max(1, $deadline - $elapsed)));
            $result = $service->respond($turns, $patientContext, $finalize);
        } catch (Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning('Consultation processing failed', [
                'reason' => 'internal_error',
                'finalize' => $finalize,
                'exception_type' => get_class($exception),
                'source_file' => basename($exception->getFile()),
                'source_line' => $exception->getLine(),
            ]);
            if (! $finalize) {
                try {
                    $result = $service->recoverInterview($turns, $patientContext['departments'], false);
                } catch (Throwable $recoveryException) {
                    \Illuminate\Support\Facades\Log::warning('Consultation recovery failed', [
                        'exception_type' => get_class($recoveryException),
                        'source_file' => basename($recoveryException->getFile()),
                        'source_line' => $recoveryException->getLine(),
                    ]);
                    return response()->json(['message' => 'Could not prepare the next question. Your answers remain on this page; retry while time remains.'], 502);
                }
            } else {
                $result = $service->finalizeAfterError($turns, $patientContext['departments']);
            }
        }

        if (in_array($result['action'] ?? '', ['finish', 'urgent'], true)) {
            session(['voice_sync_final_report' => [
                'interviewId' => $validated['interviewId'],
                'result' => $result,
                'finishedAt' => now()->timestamp,
            ]]);
        }

        $result['elapsed_seconds'] = max(0, min($elapsed, $graceEnd));
        $result['finalize'] = $finalize;
        return response()->json($result);
    }

    public function submit(Request $request, QueueTicketService $tickets): JsonResponse
    {
        $validated = $request->validate([
            'interviewId' => ['required', 'uuid'],
        ]);
        $interviewId = $validated['interviewId'];
        if ($interviewId !== session('voice_sync_interview_id')) {
            return response()->json(['message' => 'This interview has expired. Reload the page to start again.'], 409);
        }

        $savedTicketId = session('voice_sync_saved_ticket_id');
        if ($savedTicketId) {
            return $this->ticketResult((string) $savedTicketId);
        }

        $final = session('voice_sync_final_report');
        if (! is_array($final) || ($final['interviewId'] ?? null) !== $interviewId) {
            return response()->json(['message' => 'Complete or finalize the interview before submitting its record.'], 422);
        }

        $result = $final['result'];
        $report = $result['report'] ?? [];
        $chiefComplaint = trim((string) ($report['chief_complaint'] ?? ''));
        $history = trim((string) ($report['history_present_illness'] ?? ''));
        $impression = trim((string) ($report['preliminary_impression'] ?? ''));
        if ($chiefComplaint === '' || $history === '' || $impression === '') {
            return response()->json(['message' => 'The final report is incomplete. Retry the final AI summary before submitting.'], 422);
        }

        $patientId = (int) session('patient_id', 0);
        $patientExists = DB::table('patients')->where('patientId', $patientId)->exists();
        if (! $patientExists) return response()->json(['message' => 'Patient session expired. Verify your identity again.'], 401);

        $department = $this->resolveDepartment((string) ($result['department'] ?? 'General'), ($result['action'] ?? '') === 'urgent');
        if (! $department) {
            return response()->json([
                'message' => ($result['action'] ?? '') === 'urgent'
                    ? 'No emergency department is available for ticketing. Please go directly to Emergency now.'
                    : 'A General department is not configured in the hospital database. Add a General department before submitting this test record.',
            ], 422);
        }

        try {
            $ticketId = $tickets->issue($patientId, $department->deptId, $chiefComplaint, $history, $impression);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'The queue record could not be saved. Please retry.'], 500);
        }

        session(['voice_sync_saved_ticket_id' => $ticketId]);
        return $this->ticketResult($ticketId);
    }

    private function interviewLanguageHint(mixed $language): string
    {
        $code = strtolower(str_replace('_', '-', trim((string) $language)));
        $primary = explode('-', $code)[0];

        return in_array($primary, ['en', 'ms', 'zh'], true) ? $primary : 'auto';
    }

    public function ticket(): View|RedirectResponse
    {
        $patientId = (int) session('patient_id', 0);
        $ticketId = (string) session('voice_sync_saved_ticket_id', '');
        if (! $patientId || $ticketId === '') {
            return redirect()->route('voice-sync')->withErrors(['ticket' => 'Submit a consultation before viewing a queue ticket.']);
        }

        $ticket = DB::table('queue_ticket as qt')
            ->join('department as d', 'qt.deptId', '=', 'd.deptId')
            ->where('qt.ticketId', $ticketId)
            ->where('qt.patientId', $patientId)
            ->select('qt.ticketId', 'qt.ticketNumber', 'qt.issueTime', 'qt.status', 'qt.deptId', 'd.deptName')
            ->first();
        if (! $ticket) return redirect()->route('voice-sync');

        $patientsAhead = DB::table('queue_ticket')
            ->where('deptId', $ticket->deptId)
            ->where('status', 'WAITING')
            ->where('issueTime', '>=', now()->subHours(24))
            ->where('issueTime', '<', $ticket->issueTime)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('clinical_summaries as verified_summary')
                    ->whereColumn('verified_summary.ticketId', 'queue_ticket.ticketId')
                    ->where('verified_summary.isVerified', 1);
            })
            ->count();

        $urgentMessage = session('voice_sync_final_report.result.action') === 'urgent'
            ? session('voice_sync_final_report.result.urgent_message') ?: 'Please go directly to Emergency now.'
            : null;

        return view('ticketPrinting', compact('ticket', 'patientsAhead', 'urgentMessage'));
    }

    private function resolveDepartment(string $suggestion, bool $urgent): ?object
    {
        $departments = DB::table('department')->orderBy('deptName')->get(['deptId', 'deptName']);
        $availableIds = DB::table('doctor')->where('isAvailable', 1)->distinct()->pluck('deptId')->all();
        $isAvailable = fn ($department): bool => $department && in_array($department->deptId, $availableIds, true);
        $general = $departments->first(fn ($department) => str_contains($this->departmentKey($department->deptName), 'general'));
        $emergencyGreen = $departments->first(fn ($department) => str_contains($this->departmentKey($department->deptName), 'emergency')
            && (str_contains($this->departmentKey($department->deptName), 'green') || str_contains($this->departmentKey($department->deptName), 'hijau')));
        $exact = $departments->first(fn ($department) => mb_strtolower(trim($department->deptName)) === mb_strtolower(trim($suggestion)));
        if ($urgent) {
            $staffed = $departments->filter($isAvailable);
            $destination = EmergencyDepartment::destination($staffed->pluck('deptName')->all());
            return $destination === null ? null : $staffed->firstWhere('deptName', $destination);
        }
        if ($exact && $isAvailable($exact)) return $exact;

        $target = $this->departmentKey($suggestion);
        $allowedTargets = [
            'general', 'internalmedicine', 'generalsurgery', 'orthopaedics', 'paediatrics',
            'obstetricsgynaecology', 'ent', 'ophthalmology', 'dermatology', 'emergency',
        ];
        if (! in_array($target, $allowedTargets, true)) {
            $matched = $departments->first(fn ($department) => $this->departmentKey($department->deptName) === $target
                || ($target !== '' && str_contains($this->departmentKey($department->deptName), $target)));
            if ($isAvailable($matched)) return $matched;
            $target = 'general';
        }

        $matched = $departments->first(fn ($department) => $this->departmentKey($department->deptName) === $target
            || str_contains($this->departmentKey($department->deptName), $target));
        if ($isAvailable($matched)) return $matched;

        if ($isAvailable($general)) return $general;
        return $isAvailable($emergencyGreen) ? $emergencyGreen : null;
    }

    private function departmentKey(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $name) ?? '');
    }

    private function ticketResult(string $ticketId): JsonResponse
    {
        $ticket = DB::table('queue_ticket as qt')
            ->join('department as d', 'qt.deptId', '=', 'd.deptId')
            ->where('qt.ticketId', $ticketId)
            ->where('qt.patientId', (int) session('patient_id', 0))
            ->select('qt.ticketId', 'qt.ticketNumber', 'd.deptName')
            ->first();
        if (! $ticket) return response()->json(['message' => 'The queue ticket could not be found.'], 404);

        return response()->json([
            'success' => true,
            'ticketNumber' => $ticket->ticketNumber,
            'department' => $ticket->deptName,
            'ticketUrl' => route('ticket-printing'),
        ]);
    }
}
