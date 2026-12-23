<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DoctorController extends Controller
{
    public function index(Request $request)
    {
        // 校验是否以医生身份登录
        if (session('user_type') !== 'doctor') {
            return redirect('/staff-login')->with('error', 'Please log in as a doctor first.');
        }

        $doctorId = session('user_id');
        $doctorName = session('user_name');

        // 获取当前登录医生的详细信息（包含所属 deptId）
        $doctor = DB::table('doctor')->where('doctorId', $doctorId)->first();
        $deptId = $doctor ? $doctor->deptId : null;

        // 1. 获取该医生所属科室的所有排队患者队列 (关联 queue_ticket, patients, clinical_summaries)
        $queueList = $this->activeQueueQuery($deptId)->get();
        $departmentOptions = DB::table('department')->orderBy('deptName')->get(['deptId', 'deptName']);
        $transferDepartments = $departmentOptions->where('deptId', '!=', $deptId)->values();
        $transfersByTicket = $this->transferHistoryForTickets($queueList->pluck('ticketId')->all());
        foreach ($queueList as $ticket) {
            $ticket->transferHistory = $transfersByTicket->get($ticket->ticketId, collect());
        }

        // 2. 确定当前选中的患者摘要 (可通过 URL 传参 ?ticketId=xxx，默认取队列中的第一个)
        $selectedTicketId = $request->query('ticketId');
        
        if ($selectedTicketId) {
            $summary = DB::table('clinical_summaries')
                ->leftJoin('queue_ticket', 'clinical_summaries.ticketId', '=', 'queue_ticket.ticketId')
                ->leftJoin('patients', 'queue_ticket.patientId', '=', 'patients.patientId')
                ->where('clinical_summaries.ticketId', $selectedTicketId)
                ->where('queue_ticket.deptId', $deptId)
                ->where('queue_ticket.status', 'WAITING')
                ->where('queue_ticket.issueTime', '>=', now()->subHours(24))
                ->where('clinical_summaries.isVerified', 0)
                ->select('clinical_summaries.*', 'patients.*', 'queue_ticket.patientId', 'queue_ticket.ticketId')
                ->first();
        } else {
            // 默认获取队列中的第一个
            $summary = DB::table('clinical_summaries')
                ->leftJoin('queue_ticket', 'clinical_summaries.ticketId', '=', 'queue_ticket.ticketId')
                ->leftJoin('patients', 'queue_ticket.patientId', '=', 'patients.patientId')
                ->where('queue_ticket.deptId', $deptId)
                ->where('queue_ticket.status', 'WAITING')
                ->where('queue_ticket.issueTime', '>=', now()->subHours(24))
                ->where('clinical_summaries.isVerified', 0)
                ->select('clinical_summaries.*', 'patients.*', 'queue_ticket.patientId', 'queue_ticket.ticketId')
                ->orderBy('clinical_summaries.summaryId', 'desc')
                ->first();
        }

        // 如果没有排队数据，提供默认占位对象
        if (!$summary) {
            $summary = (object)[
                'summaryId' => null,
                'ticketId' => null,
                'patientId' => null,
                'bloodPressure' => null,
                'heartRate' => null,
                'temperature' => null,
                'o2Saturation' => null,
                'extractedSymptoms' => 'No symptoms recorded',
                'structuredNarrative' => 'No condition description available',
                'preliminaryImpression' => '',
                'fullName' => 'No patients in queue',
                'dateOfBirth' => null,
                'gender' => '-'
            ];
        }

        // 计算年龄
        $age = $summary->dateOfBirth ? Carbon::parse($summary->dateOfBirth)->age : null;

        // 3. 获取当前选中患者的往期医疗历史 (来自 medical_history 表)
        $medicalHistories = [];
        if (!empty($summary->patientId)) {
            $medicalHistories = DB::table('medical_history')
                ->leftJoin('clinical_summaries as history_summary', 'medical_history.summaryId', '=', 'history_summary.summaryId')
                ->leftJoin('queue_ticket as history_ticket', 'history_summary.ticketId', '=', 'history_ticket.ticketId')
                ->leftJoin('department as history_department', 'history_ticket.deptId', '=', 'history_department.deptId')
                ->where('medical_history.patientId', $summary->patientId)
                ->select('medical_history.*', 'history_department.deptName as departmentName')
                ->orderBy('medical_history.lastUpdated', 'desc')
                ->get();
        }

        return view('doctorDashboard', compact('doctorName', 'queueList', 'summary', 'age', 'medicalHistories', 'selectedTicketId', 'departmentOptions', 'transferDepartments'));
    }

    public function queue(): JsonResponse
    {
        if (session('user_type') !== 'doctor') {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $departmentId = DB::table('doctor')->where('doctorId', session('user_id'))->value('deptId');
        $tickets = $this->activeQueueQuery($departmentId)->get();
        $transfersByTicket = $this->transferHistoryForTickets($tickets->pluck('ticketId')->all());
        $queue = $tickets->map(fn ($ticket) => [
                'ticketId' => $ticket->ticketId,
                'ticketNumber' => $ticket->ticketNumber,
                'patientId' => $ticket->patientId,
                'fullName' => $ticket->fullName,
                'timeLabel' => Carbon::parse($ticket->issueTime)->format('H:i'),
                'transferHistory' => $transfersByTicket->get($ticket->ticketId, collect())->map(fn ($transfer) => [
                    'fromDepartment' => $transfer->fromDepartment,
                    'toDepartment' => $transfer->toDepartment,
                    'reason' => $transfer->reason,
                    'doctorName' => $transfer->doctorName,
                    'transferredAt' => Carbon::parse($transfer->transferredAt)->format('d/m/Y H:i'),
                ])->values(),
            ])
            ->values();

        return response()->json(['queue' => $queue]);
    }

    private function transferHistoryForTickets(array $ticketIds)
    {
        if ($ticketIds === []) {
            return collect();
        }

        return DB::table('queue_transfer as transfer')
            ->leftJoin('department as from_department', 'transfer.fromDeptId', '=', 'from_department.deptId')
            ->leftJoin('department as to_department', 'transfer.toDeptId', '=', 'to_department.deptId')
            ->leftJoin('doctor as transferring_doctor', 'transfer.doctorId', '=', 'transferring_doctor.doctorId')
            ->whereIn('transfer.ticketId', $ticketIds)
            ->select(
                'transfer.ticketId',
                'transfer.doctorId',
                'transfer.reason',
                'transfer.transferredAt',
                'from_department.deptName as fromDepartment',
                'to_department.deptName as toDepartment',
                'transferring_doctor.fullName as doctorName'
            )
            ->orderByDesc('transfer.transferredAt')
            ->get()
            ->groupBy('ticketId');
    }

    public function transfer(Request $request): JsonResponse
    {
        if (session('user_type') !== 'doctor') {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'ticketId' => ['required', 'string', 'max:50'],
            'toDeptId' => ['required', 'string', 'exists:department,deptId'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $doctorId = session('user_id');
        $fromDeptId = DB::table('doctor')->where('doctorId', $doctorId)->value('deptId');
        $ticket = DB::table('queue_ticket')
            ->where('ticketId', $validated['ticketId'])
            ->where('deptId', $fromDeptId)
            ->where('status', 'WAITING')
            ->where('issueTime', '>=', now()->subHours(24))
            ->first();

        if (! $ticket) {
            return response()->json(['success' => false, 'message' => 'This ticket is no longer in your active queue.'], 409);
        }
        if ($validated['toDeptId'] === $fromDeptId) {
            return response()->json(['success' => false, 'message' => 'Choose a different destination department.'], 422);
        }

        DB::transaction(function () use ($ticket, $validated, $doctorId, $fromDeptId): void {
            DB::table('queue_transfer')->insert([
                'ticketId' => $ticket->ticketId,
                'fromDeptId' => $fromDeptId,
                'toDeptId' => $validated['toDeptId'],
                'reason' => trim($validated['reason']),
                'doctorId' => $doctorId,
                'transferredAt' => now(),
            ]);
            DB::table('queue_ticket')->where('ticketId', $ticket->ticketId)->update(['deptId' => $validated['toDeptId']]);
        });

        return response()->json(['success' => true, 'message' => 'Patient transferred successfully.']);
    }

    private function activeQueueQuery(?string $departmentId): Builder
    {
        return DB::table('queue_ticket')
            ->join('patients', 'queue_ticket.patientId', '=', 'patients.patientId')
            ->leftJoin('clinical_summaries', 'queue_ticket.ticketId', '=', 'clinical_summaries.ticketId')
            ->where('queue_ticket.deptId', $departmentId)
            ->where('queue_ticket.status', 'WAITING')
            ->where('queue_ticket.issueTime', '>=', now()->subHours(24))
            ->where(function ($query): void {
                $query->whereNull('clinical_summaries.summaryId')
                    ->orWhereNull('clinical_summaries.isVerified')
                    ->orWhere('clinical_summaries.isVerified', '!=', 1);
            })
            ->select('queue_ticket.*', 'patients.fullName', 'patients.patientId', 'clinical_summaries.summaryId')
            ->orderBy('queue_ticket.issueTime');
    }

    public function saveVerify(Request $request)
    {
        if (session('user_type') !== 'doctor') {
            return response()->json(['success' => false, 'message' => 'Unauthorized Access'], 401);
        }

        $doctorId = session('user_id');
        $summaryId = $request->input('summaryId');

        if (!$summaryId) {
            return response()->json(['success' => false, 'message' => 'Corresponding clinical summary record ID not found'], 400);
        }

        $fields = $request->validate([
            'scheduleFollowUp' => ['sometimes', 'boolean'],
            'followUpDate' => ['exclude_unless:scheduleFollowUp,true', 'required', 'date_format:Y-m-d', 'after_or_equal:' . now('Asia/Kuala_Lumpur')->toDateString()],
        ]);
        $followUpDate = $fields['followUpDate'] ?? null;

        return DB::transaction(function () use ($request, $summaryId, $doctorId, $followUpDate) {
            $doctorDepartmentId = DB::table('doctor')->where('doctorId', $doctorId)->value('deptId');
            $visit = DB::table('clinical_summaries as cs')
                ->join('queue_ticket as qt', 'cs.ticketId', '=', 'qt.ticketId')
                ->where('cs.summaryId', $summaryId)
                ->where('cs.isVerified', 0)
                ->where('qt.deptId', $doctorDepartmentId)
                ->where('qt.status', 'WAITING')
                ->where('qt.issueTime', '>=', now()->subHours(24))
                ->lockForUpdate()->first(['qt.patientId']);
            if (! $visit) {
                return response()->json(['success' => false, 'message' => 'This patient is no longer in the active queue. Refresh the page and select an active patient.'], 409);
            }

            $bloodPressure = $request->filled('bloodPressure') ? trim((string) $request->input('bloodPressure')) : null;
            $heartRate = $request->filled('heartRate') ? trim((string) $request->input('heartRate')) : null;
            $temperature = $request->filled('temperature') ? trim((string) $request->input('temperature')) : null;
            $o2Saturation = $request->filled('o2Saturation') ? trim((string) $request->input('o2Saturation')) : null;
            $extractedSymptoms = $request->input('extractedSymptoms');
            $structuredNarrative = $request->input('structuredNarrative');
            $preliminaryImpression = $request->input('preliminaryImpression');
            $plan = trim((string) $request->input('plan', ''));
            $diagnosis = trim((string) $request->input('diagnosis', ''));
            $vitalEntries = [];
            foreach (['BP' => $bloodPressure, 'HR' => $heartRate, 'Temp' => $temperature, 'O2' => $o2Saturation] as $label => $value) {
                if ($value !== null && $value !== '') $vitalEntries[] = "{$label}: {$value}";
            }
            $vitalSigns = implode(', ', $vitalEntries);

            // 1. 更新 clinical_summaries 表（写入 isVerified, verifiedDate, doctorId）
            DB::table('clinical_summaries')
                ->where('summaryId', $summaryId)
                ->update([
                    'bloodPressure' => $bloodPressure,
                    'heartRate' => $heartRate,
                    'temperature' => $temperature,
                    'o2Saturation' => $o2Saturation,
                    'extractedSymptoms' => $extractedSymptoms,
                    'structuredNarrative' => $structuredNarrative,
                    'preliminaryImpression' => $preliminaryImpression,
                    'isVerified' => 1,
                    'verifiedDate' => now(),
                    'followUpDate' => $followUpDate,
                    'doctorId' => $doctorId
                ]);

            $modelRecord = DB::table('llmparserengine')->select('modelId')->first();
            $modelId = $modelRecord ? $modelRecord->modelId : 'MODEL-DEFAULT';

            // 2. 写入 medical_history 表
            $historyId = 'HIS-' . time() . '-' . rand(100, 999);
            DB::table('medical_history')->insert([
                'historyId' => $historyId,
                'chiefComplaint' => $extractedSymptoms,
                'presentIllness' => $structuredNarrative,
                'medicationHistory' => '',
                'vitalSigns' => $vitalSigns,
                'diagnosis' => $diagnosis,
                'plan' => $plan !== '' ? $plan : null,
                'lastUpdated' => now(),
                'patientId' => $visit->patientId,
                'modelId' => $modelId,
                'summaryId' => $summaryId
            ]);

            return response()->json(['success' => true, 'message' => 'Saved and verified successfully!']);
        }, 3);
    }
}
