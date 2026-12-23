<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QueueTicketService
{
    public function issue(int $patientId, string $departmentId, string $chiefComplaint, string $history, ?string $impression): string
    {
        $ticketId = 'TICK-' . Str::upper(str_replace('-', '', (string) Str::uuid()));
        DB::transaction(function () use ($ticketId, $patientId, $departmentId, $chiefComplaint, $history, $impression): void {
            // Serialize ticket allocation within this department, including the first ticket of a new day.
            $lockedDepartment = DB::table('department')->where('deptId', $departmentId)->lockForUpdate()->first();
            if (! $lockedDepartment) {
                throw new \RuntimeException('The selected department no longer exists.');
            }
            $ruleSetId = DB::table('triageroutingengine')->orderBy('ruleSetId')->value('ruleSetId');
            $adminWorkstationId = DB::table('admincontroldashboard')->orderBy('adminWorkStationId')->value('adminWorkStationId');
            if (! $ruleSetId || ! $adminWorkstationId) {
                throw ValidationException::withMessages(['ticket' => 'Queue setup is incomplete. Please contact the registration desk.']);
            }

            $issueTime = now('UTC');
            $ticketNumber = $this->nextTicketNumber($departmentId, $issueTime);
            DB::table('queue_ticket')->insert([
                'ticketId' => $ticketId,
                'ticketNumber' => $ticketNumber,
                'issueTime' => $issueTime,
                'status' => 'WAITING',
                'ruleSetId' => $ruleSetId,
                'patientId' => $patientId,
                'deptId' => $departmentId,
                'adminWorkStationId' => $adminWorkstationId,
            ]);
            DB::table('clinical_summaries')->insert([
                'extractedSymptoms' => $chiefComplaint,
                'structuredNarrative' => $history,
                'preliminaryImpression' => $impression,
                'isVerified' => 0,
                'verifiedDate' => null,
                'ticketId' => $ticketId,
                'doctorId' => null,
            ]);
        });
        return $ticketId;
    }

    private function nextTicketNumber(string $departmentId, \Carbon\CarbonInterface $issueTime): string
    {
        $localDayStartUtc = $issueTime->copy()->timezone('Asia/Kuala_Lumpur')->startOfDay()->utc();
        $localDayEndUtc = $localDayStartUtc->copy()->addDay();
        $previousNumbers = DB::table('queue_ticket')
            ->where('deptId', $departmentId)
            ->where('issueTime', '>=', $localDayStartUtc)
            ->where('issueTime', '<', $localDayEndUtc)
            ->pluck('ticketNumber');
        $lastNumber = $previousNumbers
            ->filter(fn ($number) => preg_match('/^\\d+$/', (string) $number))
            ->map(fn ($number) => (int) $number)
            ->max() ?? 0;

        return str_pad((string) ($lastNumber + 1), 3, '0', STR_PAD_LEFT);
    }
}
