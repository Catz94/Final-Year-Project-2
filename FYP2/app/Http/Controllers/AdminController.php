<?php

namespace App\Http\Controllers;

use App\Services\InterviewTiming;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AdminController extends Controller
{
    private const WHISPER_MODELS = [
        'tiny' => ['label' => 'Tiny', 'resource' => 'Fastest; lowest resource use'],
        'base' => ['label' => 'Base', 'resource' => 'Fast; low resource use'],
        'small' => ['label' => 'Small', 'resource' => 'Current prototype default; balanced'],
        'medium' => ['label' => 'Medium', 'resource' => 'Higher accuracy potential; slower'],
        'large-v3' => ['label' => 'Large v3', 'resource' => 'High resource use; test on this computer'],
        'large-v3-turbo' => ['label' => 'Large v3 Turbo', 'resource' => 'Faster large model; test on this computer'],
    ];

    public function dashboard(): View
    {
        $totalPatients = DB::table('patients')->count();
        $visitsToday = DB::table('queue_ticket')->whereDate('issueTime', today())->count();
        $waitingCount = $this->activeQueueQuery()->where('qt.status', 'WAITING')->count();
        $pendingReviews = $this->activeQueueQuery()
            ->join('clinical_summaries as cs', 'qt.ticketId', '=', 'cs.ticketId')
            ->where('cs.isVerified', 0)
            ->where('qt.status', 'WAITING')
            ->count();

        $waitingByDepartment = $this->activeQueueQuery()
            ->select('qt.deptId', DB::raw('COUNT(*) as waitingCount'))
            ->where('qt.status', 'WAITING')
            ->groupBy('qt.deptId');
        $availableDoctors = DB::table('doctor')
            ->select('deptId', DB::raw('COUNT(*) as availableDoctors'))
            ->where('isAvailable', 1)
            ->groupBy('deptId');
        $departmentQueue = DB::table('department as d')
            ->leftJoinSub($waitingByDepartment, 'wq', 'wq.deptId', '=', 'd.deptId')
            ->leftJoinSub($availableDoctors, 'ad', 'ad.deptId', '=', 'd.deptId')
            ->select(
                'd.deptId', 'd.deptName',
                DB::raw('COALESCE(wq.waitingCount, 0) as waitingCount'),
                DB::raw('COALESCE(ad.availableDoctors, 0) as availableDoctors')
            )
            ->orderByDesc('waitingCount')
            ->orderBy('d.deptName')
            ->get();

        $recentLogs = DB::table('queue_ticket as qt')
            ->join('patients as p', 'qt.patientId', '=', 'p.patientId')
            ->leftJoin('department as d', 'qt.deptId', '=', 'd.deptId')
            ->leftJoin('clinical_summaries as cs', 'qt.ticketId', '=', 'cs.ticketId')
            ->select(
                'qt.ticketId', 'qt.ticketNumber', 'qt.issueTime', 'qt.status', 'cs.isVerified',
                'p.patientId', 'p.fullName', 'd.deptName',
                'cs.extractedSymptoms', 'cs.structuredNarrative'
            )
            ->orderByDesc('qt.issueTime')
            ->orderByDesc('qt.ticketId')
            ->limit(20)
            ->get();

        return view('adminDashboard', compact(
            'totalPatients', 'visitsToday', 'waitingCount', 'pendingReviews',
            'departmentQueue', 'recentLogs'
        ));
    }

    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $patients = DB::table('patients as p')
            ->join('queue_ticket as qt', 'p.patientId', '=', 'qt.patientId')
            ->join('clinical_summaries as cs', 'qt.ticketId', '=', 'cs.ticketId')
            ->where('cs.isVerified', 0)
            ->where('qt.status', 'WAITING')
            ->where('qt.issueTime', '>=', now()->subHours(24))
            ->where(function (Builder $query) use ($term): void {
                $query->where('p.fullName', 'like', '%' . $term . '%');
                if (ctype_digit($term)) {
                    $query->orWhere('p.patientId', (int) $term);
                }
            })
            ->select('p.patientId', 'p.fullName')
            ->distinct()
            ->orderBy('p.fullName')
            ->limit(6)
            ->get()
            ->map(fn ($patient) => [
                'type' => 'Patient',
                'label' => $patient->fullName,
                'detail' => 'Patient #' . $patient->patientId . ' · Pending patient log',
                'url' => route('admin.patient-logs', ['search' => $patient->patientId]),
            ]);

        $doctors = DB::table('doctor as d')
            ->leftJoin('department as dept', 'd.deptId', '=', 'dept.deptId')
            ->where(function (Builder $query) use ($term): void {
                $query->where('d.fullName', 'like', '%' . $term . '%')
                    ->orWhere('d.doctorId', 'like', '%' . $term . '%')
                    ->orWhere('d.email', 'like', '%' . $term . '%');
            })
            ->select('d.doctorId', 'd.fullName', 'dept.deptName')
            ->orderBy('d.fullName')
            ->limit(6)
            ->get()
            ->map(fn ($doctor) => [
                'type' => 'Doctor',
                'label' => $doctor->fullName,
                'detail' => $doctor->doctorId . ' · ' . ($doctor->deptName ?: 'No department'),
                'url' => route('admin.staff', ['doctor' => $doctor->doctorId]) . '#doctor-' . Str::slug($doctor->doctorId),
            ]);

        return response()->json(['results' => $patients->concat($doctors)->values()]);
    }

    public function patientLogs(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $summaries = $this->pendingSummaryQuery()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('p.fullName', 'like', "%{$search}%")
                        ->orWhere('qt.ticketId', 'like', "%{$search}%")
                        ->orWhere('qt.ticketNumber', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $searchQuery->orWhere('p.patientId', (int) $search);
                    }
                });
            })
            ->orderByDesc('qt.issueTime')
            ->paginate(15)
            ->withQueryString();

        return view('admin.patientLogs.index', compact('summaries', 'search'));
    }

    public function showPatientLog(int $summaryId): View|RedirectResponse
    {
        $summary = $this->pendingSummaryQuery()
            ->where('cs.summaryId', $summaryId)
            ->first();

        if (! $summary) {
            return redirect()->route('admin.patient-logs')
                ->with('status', 'That summary is no longer awaiting review.');
        }

        return view('admin.patientLogs.show', compact('summary'));
    }

    public function staffManagement(Request $request): View
    {
        $doctorSearch = trim((string) $request->query('doctor', ''));
        $doctorCounts = DB::table('doctor')
            ->select('deptId', DB::raw('COUNT(*) as doctorsCount'))
            ->groupBy('deptId');
        $queueCounts = $this->activeQueueQuery()
            ->select('qt.deptId', DB::raw('COUNT(*) as queueCount'))
            ->where('qt.status', 'WAITING')
            ->groupBy('qt.deptId');

        $departments = DB::table('department as d')
            ->leftJoinSub($doctorCounts, 'dc', 'dc.deptId', '=', 'd.deptId')
            ->leftJoinSub($queueCounts, 'qc', 'qc.deptId', '=', 'd.deptId')
            ->select('d.deptId', 'd.deptName', DB::raw('COALESCE(dc.doctorsCount, 0) as doctorsCount'), DB::raw('COALESCE(qc.queueCount, 0) as queueCount'))
            ->orderBy('d.deptName')
            ->get();

        $doctors = DB::table('doctor as d')
            ->leftJoin('department as dept', 'd.deptId', '=', 'dept.deptId')
            ->select('d.doctorId', 'd.fullName', 'd.specialization', 'd.email', 'd.deptId', 'd.isAvailable', 'd.WorkstationId', 'dept.deptName')
            ->when($doctorSearch !== '', function (Builder $query) use ($doctorSearch): void {
                $query->where(function (Builder $searchQuery) use ($doctorSearch): void {
                    $searchQuery->where('d.doctorId', $doctorSearch)
                        ->orWhere('d.fullName', 'like', '%' . $doctorSearch . '%');
                });
            })
            ->orderBy('d.fullName')
            ->get();
        $departmentOptions = DB::table('department')->orderBy('deptName')->get(['deptId', 'deptName']);

        return view('admin.staffManagement', compact('departments', 'doctors', 'departmentOptions', 'doctorSearch'));
    }

    public function updateDoctor(Request $request, string $doctorId): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:100', Rule::unique('doctor', 'email')->ignore($doctorId, 'doctorId')],
            'deptId' => ['required', 'string', Rule::exists('department', 'deptId')],
            'isAvailable' => ['required', 'boolean'],
        ]);

        $criticalDepartmentIds = DB::table('department')->get(['deptId', 'deptName'])
            ->filter(function ($department): bool {
                $key = strtolower(preg_replace('/[^a-z0-9]/i', '', $department->deptName) ?? '');
                return str_contains($key, 'general')
                    || (str_contains($key, 'emergency') && (str_contains($key, 'green') || str_contains($key, 'hijau')));
            })
            ->pluck('deptId')
            ->all();
        $anotherCriticalDoctorAvailable = DB::table('doctor')
            ->where('isAvailable', 1)
            ->where('doctorId', '!=', $doctorId)
            ->whereIn('deptId', $criticalDepartmentIds)
            ->exists();
        $newAssignmentKeepsCriticalCoverage = (int) $validated['isAvailable'] === 1
            && in_array($validated['deptId'], $criticalDepartmentIds, true);
        if (! $anotherCriticalDoctorAvailable && ! $newAssignmentKeepsCriticalCoverage) {
            return back()->withErrors([
                'isAvailable' => 'At least one doctor must remain available in General Outpatient or Emergency Green Zone.',
            ])->withInput();
        }

        $previousEmail = DB::table('doctor')->where('doctorId', $doctorId)->value('email');
        $newEmail = filled($validated['email'] ?? null) ? trim($validated['email']) : null;

        DB::table('doctor')->where('doctorId', $doctorId)->update([
            'email' => $newEmail,
            'deptId' => $validated['deptId'],
            'isAvailable' => (int) $validated['isAvailable'],
        ]);

        if ($previousEmail && $previousEmail !== $newEmail) {
            DB::table('staff_password_reset_tokens')->where('email', $previousEmail)
                ->where('role', 'doctor')->delete();
        }

        return back()->with('status', 'Doctor assignment updated.');
    }

    public function storeDoctor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'fullName' => ['required', 'string', 'max:100'],
            'specialization' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100', Rule::unique('doctor', 'email')],
            'deptId' => ['required', 'string', Rule::exists('department', 'deptId')],
            'doctorPassword' => ['required', 'string', 'min:8', 'max:72'],
            'isAvailable' => ['required', 'boolean'],
        ]);

        $doctorIds = DB::table('doctor')->where('doctorId', 'like', 'DOC-%')->pluck('doctorId');
        $lastSequence = $doctorIds->reduce(function (int $highest, string $existingId): int {
            return preg_match('/^DOC-(\d+)$/i', $existingId, $matches)
                ? max($highest, (int) $matches[1])
                : $highest;
        }, 0);
        $sequence = $lastSequence + 1;
        do {
            $doctorId = 'DOC-' . str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
            $sequence++;
        } while (DB::table('doctor')->where('doctorId', $doctorId)->exists());

        DB::table('doctor')->insert([
            'doctorId' => $doctorId,
            'fullName' => trim($validated['fullName']),
            'specialization' => trim($validated['specialization']),
            'email' => trim($validated['email']),
            'deptId' => $validated['deptId'],
            'isAvailable' => (int) $validated['isAvailable'],
            'WorkstationId' => null,
            'doctorPassword' => Hash::make($validated['doctorPassword']),
        ]);

        return back()->with('status', "Doctor account {$doctorId} created. Use this ID to log in; the initial password was saved securely.");
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'deptName' => ['required', 'string', 'max:100', Rule::unique('department', 'deptName')],
        ]);

        $departmentSlug = Str::upper(Str::slug(trim($validated['deptName'])));
        $departmentSlug = $departmentSlug !== '' ? $departmentSlug : 'DEPARTMENT';
        $departmentSlug = Str::substr($departmentSlug, 0, 45); // deptId is varchar(50), including the DEPT- prefix.

        $departmentId = 'DEPT-' . $departmentSlug;
        $suffix = 2;
        while (DB::table('department')->where('deptId', $departmentId)->exists()) {
            $suffixText = '-' . $suffix;
            $availableSlugLength = 45 - Str::length($suffixText);
            $departmentId = 'DEPT-' . Str::substr($departmentSlug, 0, $availableSlugLength) . $suffixText;
            $suffix++;
        }

        DB::table('department')->insert([
            'deptId' => $departmentId,
            'deptName' => trim($validated['deptName']),
        ]);

        return back()->with('status', 'Department added.');
    }

    public function updateDepartment(Request $request, string $departmentId): RedirectResponse
    {
        $validated = $request->validate([
            'deptName' => ['required', 'string', 'max:100', Rule::unique('department', 'deptName')->ignore($departmentId, 'deptId')],
        ]);

        DB::table('department')->where('deptId', $departmentId)->update([
            'deptName' => trim($validated['deptName']),
        ]);

        return back()->with('status', 'Department name updated.');
    }

    public function deleteDepartment(string $departmentId): RedirectResponse
    {
        $hasDoctors = DB::table('doctor')->where('deptId', $departmentId)->exists();
        $hasTickets = DB::table('queue_ticket')->where('deptId', $departmentId)->exists();

        if ($hasDoctors || $hasTickets) {
            return back()->withErrors(['department' => 'This department has doctors or queue history. Reassign staff and retain historical records before removing it.']);
        }

        DB::table('department')->where('deptId', $departmentId)->delete();

        return back()->with('status', 'Department removed.');
    }

    public function analytics(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (! empty($validated['from']) && ! empty($validated['to']) && $validated['to'] < $validated['from']) {
            return back()->withErrors(['to' => 'The end date must be on or after the start date.'])->withInput();
        }

        $startDate = Carbon::parse($validated['from'] ?? now()->subDays(6)->toDateString())->startOfDay();
        $endDate = Carbon::parse($validated['to'] ?? now()->toDateString())->endOfDay();

        if ($startDate->copy()->startOfDay()->diffInDays($endDate->copy()->startOfDay()) >= 90) {
            return back()->withErrors(['from' => 'Choose a period of 90 days or fewer.'])->withInput();
        }

        $periodTickets = DB::table('queue_ticket')
            ->whereBetween('issueTime', [$startDate, $endDate]);
        $totalVisits = (clone $periodTickets)->count();
        $currentQueue = $this->activeQueueQuery()->where('qt.status', 'WAITING')->count();

        $pendingSummaries = $this->activeQueueQuery()
            ->where('qt.status', 'WAITING')
            ->whereExists(function (Builder $query): void {
                $query->selectRaw('1')
                    ->from('clinical_summaries as cs')
                    ->whereColumn('cs.ticketId', 'qt.ticketId')
                    ->where('cs.isVerified', 0);
            })
            ->count();
        $verifiedSummaries = DB::table('clinical_summaries as cs')
            ->join('queue_ticket as qt', 'cs.ticketId', '=', 'qt.ticketId')
            ->whereBetween('qt.issueTime', [$startDate, $endDate])
            ->where('cs.isVerified', 1)
            ->count();

        $departmentVolumes = DB::table('queue_ticket as qt')
            ->join('department as d', 'qt.deptId', '=', 'd.deptId')
            ->whereBetween('qt.issueTime', [$startDate, $endDate])
            ->select('d.deptName', DB::raw('COUNT(*) as total'))
            ->groupBy('d.deptName')
            ->orderByDesc('total')
            ->get();

        $dailyCounts = DB::table('queue_ticket')
            ->whereBetween('issueTime', [$startDate, $endDate])
            ->selectRaw('DATE(issueTime) as visitDate, COUNT(*) as total')
            ->groupByRaw('DATE(issueTime)')
            ->orderBy('visitDate')
            ->pluck('total', 'visitDate');
        $selectedDayVisits = (int) ($dailyCounts[$endDate->toDateString()] ?? 0);
        $dailyVisits = [];
        for ($date = $startDate->copy()->startOfDay(); $date->lte($endDate); $date->addDay()) {
            $key = $date->toDateString();
            $dailyVisits[] = ['date' => $key, 'total' => (int) ($dailyCounts[$key] ?? 0)];
        }

        return view('admin.analytics', compact(
            'startDate', 'endDate', 'totalVisits', 'selectedDayVisits', 'currentQueue', 'pendingSummaries',
            'verifiedSummaries', 'departmentVolumes', 'dailyVisits'
        ));
    }

    public function settings(): View
    {
        $settingsTableReady = Schema::hasTable('ai_model_settings');
        $savedModel = null;
        if ($settingsTableReady) {
            $savedModel = DB::table('ai_model_settings')
                ->where('settingKey', 'whisper_model')
                ->value('settingValue');
        }

        $serviceOnline = false;
        $runningModel = null;
        try {
            $response = Http::connectTimeout(2)->timeout(4)->get($this->whisperServiceUrl() . '/models');
            if ($response->successful()) {
                $serviceOnline = true;
                $runningModel = $response->json('active_model');
            }
        } catch (Throwable) {
            $serviceOnline = false;
        }

        return view('admin.settings', [
            'models' => self::WHISPER_MODELS,
            'savedModel' => $savedModel,
            'runningModel' => $runningModel,
            'serviceOnline' => $serviceOnline,
            'settingsTableReady' => $settingsTableReady,
            'interviewTiming' => InterviewTiming::current(),
        ]);
    }

    public function updateInterviewTiming(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'interview_seconds' => ['required', 'integer', 'min:15', 'max:600'],
            'interview_grace_seconds' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        if (! Schema::hasTable('ai_model_settings')) {
            return back()->withErrors(['interview_seconds' => 'Apply the AI settings migration before saving interview timing.']);
        }

        $now = now();
        $rows = [];
        foreach ($validated as $key => $value) {
            $rows[] = [
                'settingKey' => $key,
                'settingValue' => (string) $value,
                'updatedBy' => (string) session('user_id'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('ai_model_settings')->upsert($rows, ['settingKey'], ['settingValue', 'updatedBy', 'updated_at']);

        return back()->with('status', 'Interview timing saved for new consultations.');
    }

    public function updateWhisperSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'whisperModel' => ['required', Rule::in(array_keys(self::WHISPER_MODELS))],
        ]);

        if (! Schema::hasTable('ai_model_settings')) {
            return back()->withErrors(['whisperModel' => 'Run the new AI settings migration before saving model choices.']);
        }

        try {
            $response = Http::asJson()->connectTimeout(5)->timeout(300)->post(
                $this->whisperServiceUrl() . '/configure',
                ['model' => $validated['whisperModel']]
            );
        } catch (Throwable) {
            return back()->withErrors(['whisperModel' => 'The local Whisper service is offline. Start it before changing the active model.']);
        }

        if (! $response->successful()) {
            $detail = (string) $response->json('detail', 'The service could not load this model.');
            return back()->withErrors(['whisperModel' => $detail]);
        }

        $setting = DB::table('ai_model_settings')->where('settingKey', 'whisper_model')->first();
        $settingValues = [
            'settingValue' => $validated['whisperModel'],
            'updatedBy' => (string) session('user_id'),
            'updated_at' => now(),
        ];

        if ($setting) {
            DB::table('ai_model_settings')->where('settingKey', 'whisper_model')->update($settingValues);
        } else {
            DB::table('ai_model_settings')->insert($settingValues + [
                'settingKey' => 'whisper_model',
                'created_at' => now(),
            ]);
        }

        return back()->with('status', 'Whisper is now using ' . $validated['whisperModel'] . '.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff-login');
    }

    private function pendingSummaryQuery(): Builder
    {
        return DB::table('clinical_summaries as cs')
            ->join('queue_ticket as qt', 'cs.ticketId', '=', 'qt.ticketId')
            ->join('patients as p', 'qt.patientId', '=', 'p.patientId')
            ->leftJoin('department as d', 'qt.deptId', '=', 'd.deptId')
            ->where('cs.isVerified', 0)
            ->where('qt.status', 'WAITING')
            ->where('qt.issueTime', '>=', now()->subHours(24))
            ->select(
                'cs.summaryId', 'cs.extractedSymptoms', 'cs.structuredNarrative', 'cs.preliminaryImpression',
                'cs.bloodPressure', 'cs.heartRate', 'cs.temperature', 'cs.o2Saturation',
                'cs.isVerified', 'qt.ticketId', 'qt.ticketNumber', 'qt.issueTime', 'qt.status',
                'p.patientId', 'p.fullName', 'p.gender', 'p.dateOfBirth', 'd.deptName'
            );
    }

    private function activeQueueQuery(): Builder
    {
        $cutoff = now()->subHours(24);

        return DB::table('queue_ticket as qt')
            ->where('qt.issueTime', '>=', $cutoff)
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')
                    ->from('clinical_summaries as verified_summary')
                    ->whereColumn('verified_summary.ticketId', 'qt.ticketId')
                    ->where('verified_summary.isVerified', 1);
            });
    }

    private function whisperServiceUrl(): string
    {
        return rtrim((string) config('services.whisper.url', 'http://127.0.0.1:5101'), '/');
    }
}
