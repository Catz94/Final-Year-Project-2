<?php

namespace App\Http\Controllers;

use App\Services\QueueTicketService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PatientController extends Controller
{
    public function showVerification(): View
    {
        $this->clearKioskSession();

        return view('patientUI');
    }

    public function verifyIdentity(Request $request): RedirectResponse
    {
        $this->clearKioskSession();
        $rawIcNumber = trim((string) $request->input('icNumber', ''));

        if (! preg_match('/^[0-9 -]+$/D', $rawIcNumber)) {
            return back()->withErrors(['icNumber' => 'Enter a valid 12-digit Malaysian identity card number.'])
                ->withInput();
        }

        $icNumber = preg_replace('/[ -]/', '', $rawIcNumber) ?? '';

        if (! $this->isPlausibleMalaysiaIc($icNumber)) {
            return back()->withErrors(['icNumber' => 'This does not look like a valid Malaysian IC number. Check the date and number, then try again.'])
                ->withInput(['icNumber' => $icNumber]);
        }

        $patient = $this->findPatientByIc($icNumber);

        if ($patient) {
            session(['patient_id' => (int) $patient->patientId]);
            session()->forget('pending_patient_ic');

            return redirect()->route($this->entryRoute())->with('patient_returning', true);
        }

        session(['pending_patient_ic' => $icNumber]);

        return redirect()->route('patient.registration');
    }

    public function scanResult(Request $request)
    {
        $this->clearKioskSession();
        $validated = $request->validate([
            'icNumber' => ['required', 'string', 'regex:/^[0-9]{12}$/D'],
            'fullName' => ['required', 'string', 'max:100'],
            'dateOfBirth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'gender' => ['required', 'in:Male,Female'],
            'address' => ['required', 'string', 'max:5000'],
        ]);

        $icNumber = $validated['icNumber'];
        if (! $this->isPlausibleMalaysiaIc($icNumber)
            || Carbon::parse($validated['dateOfBirth'])->format('ymd') !== substr($icNumber, 0, 6)) {
            return response()->json(['success' => false, 'message' => 'The scanned card could not be verified. Please try again.'], 422);
        }

        $patient = $this->findPatientByIc($icNumber);
        if ($patient) {
            session(['patient_id' => (int) $patient->patientId]);
            session()->forget(['pending_patient_ic', 'pending_ic_profile']);

            return response()->json(['success' => true, 'redirect' => route($this->entryRoute())]);
        }

        $profile = [
            'icNumber' => $icNumber,
            'fullName' => trim($validated['fullName']),
            'dateOfBirth' => $validated['dateOfBirth'],
            'gender' => $validated['gender'],
            'address' => trim($validated['address']),
        ];
        session([
            'pending_patient_ic' => $icNumber,
            'pending_ic_profile' => $profile,
        ]);

        return response()->json(['success' => true, 'redirect' => route('patient.registration')]);
    }

    public function showRegistration(): View|RedirectResponse
    {
        return $this->registrationView('patientRegistration');
    }

    public function showRegistrationWithKeyboard(): View|RedirectResponse
    {
        return $this->registrationView('patientRegistrationKeyboard');
    }

    private function registrationView(string $viewName): View|RedirectResponse
    {
        $pendingIcNumber = session('pending_patient_ic');

        if (! is_string($pendingIcNumber) || ! $this->isPlausibleMalaysiaIc($pendingIcNumber)) {
            return redirect()->route('patient-ui');
        }

        $profile = session('pending_ic_profile');

        return view($viewName, [
            'icNumber' => $pendingIcNumber,
            'icProfile' => is_array($profile) && ($profile['icNumber'] ?? null) === $pendingIcNumber ? $profile : null,
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $pendingIcNumber = session('pending_patient_ic');

        if (! is_string($pendingIcNumber) || ! $this->isPlausibleMalaysiaIc($pendingIcNumber)) {
            return redirect()->route('patient-ui')->withErrors(['icNumber' => 'Please verify your IC number first.']);
        }

        $profile = session('pending_ic_profile');
        $hasScannedProfile = is_array($profile) && ($profile['icNumber'] ?? null) === $pendingIcNumber;
        $rules = [
            'phoneNo' => ['required', 'string', 'max:20', 'regex:/^[0-9+() .-]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:100'],
        ];
        if (! $hasScannedProfile) {
            $rules += [
                'fullName' => ['required', 'string', 'max:100'],
                'dateOfBirth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
                'gender' => ['required', 'in:Male,Female,Other,Prefer not to say'],
                'address' => ['required', 'string', 'max:5000'],
            ];
        }

        $validated = $request->validate($rules, [
            'dateOfBirth.before_or_equal' => 'Date of birth cannot be in the future.',
            'phoneNo.regex' => 'Enter a valid phone number.',
        ]);

        if (! $hasScannedProfile && Carbon::parse($validated['dateOfBirth'])->format('ymd') !== substr($pendingIcNumber, 0, 6)) {
            return back()->withErrors(['dateOfBirth' => 'The date of birth must match the date encoded in the IC number.'])
                ->withInput();
        }

        $patientDetails = $hasScannedProfile ? $profile : $validated;

        $patientId = DB::transaction(function () use ($pendingIcNumber, $validated, $patientDetails): int {
            $existingPatient = $this->findPatientByIc($pendingIcNumber);

            if ($existingPatient) {
                return (int) $existingPatient->patientId;
            }

            return (int) DB::table('patients')->insertGetId([
                'icNumber' => $pendingIcNumber,
                'fullName' => trim($patientDetails['fullName']),
                'dateOfBirth' => $patientDetails['dateOfBirth'],
                'gender' => $patientDetails['gender'],
                'address' => trim($patientDetails['address']),
                'phoneNo' => trim($validated['phoneNo']),
                'email' => trim($validated['email'] ?? ''),
            ], 'patientId');
        });

        session(['patient_id' => $patientId]);
        session()->forget(['pending_patient_ic', 'pending_ic_profile']);

        return redirect()->route($this->entryRoute())->with('patient_registered', true);
    }

    private function clearKioskSession(): void
    {
        session()->forget(['patient_id', 'pending_patient_ic', 'pending_ic_profile', 'voice_sync_interview_id',
            'voice_sync_started_at', 'voice_sync_final_report', 'voice_sync_saved_ticket_id', 'print_follow_up_ticket']);
    }

    private function todaysAppointments(): Builder
    {
        return DB::table('clinical_summaries as cs')
            ->join('queue_ticket as qt', 'qt.ticketId', '=', 'cs.ticketId')
            ->where('qt.patientId', session('patient_id'))
            ->where('cs.isVerified', 1)
            ->where('cs.followUpDate', now('Asia/Kuala_Lumpur')->toDateString());
    }

    private function entryRoute(): string
    {
        return $this->todaysAppointments()->whereNull('cs.followUpTicketId')->exists()
            ? 'patient.visit-choice' : 'voice-sync';
    }

    public function visitChoice(): View|RedirectResponse
    {
        if (! session('patient_id')) return redirect()->route('patient-ui');
        if ($this->entryRoute() === 'voice-sync') return redirect()->route('voice-sync');
        return view('patient.visitChoice');
    }

    public function followUps(): View|RedirectResponse
    {
        if (! session('patient_id')) return redirect()->route('patient-ui');
        $appointments = $this->todaysAppointments()
            ->join('department as d', 'd.deptId', '=', 'qt.deptId')
            ->whereNull('cs.followUpTicketId')
            ->orderBy('d.deptName')->orderBy('cs.summaryId')
            ->get(['cs.summaryId', 'd.deptName', 'qt.ticketNumber']);
        return view('patient.followUps', compact('appointments'));
    }

    public function checkInFollowUp(int $summaryId, QueueTicketService $tickets): RedirectResponse
    {
        if (! session('patient_id')) return redirect()->route('patient-ui');
        $ticketId = DB::transaction(function () use ($summaryId, $tickets) {
            $appointment = $this->todaysAppointments()->where('cs.summaryId', $summaryId)
                ->lockForUpdate()->first(['cs.followUpTicketId', 'qt.deptId', 'qt.patientId']);
            if (! $appointment) return null;
            if ($appointment->followUpTicketId) return $appointment->followUpTicketId;

            $ticketId = $tickets->issue($appointment->patientId, $appointment->deptId, 'Scheduled follow-up',
                'Patient checked in for a follow-up scheduled by the treating department.', null);
            DB::table('clinical_summaries')->where('summaryId', $summaryId)->update(['followUpTicketId' => $ticketId]);
            return $ticketId;
        }, 3);
        if (! $ticketId) {
            return redirect()->route('patient.follow-ups')->withErrors(['appointment' => 'This appointment is unavailable. Please select a follow-up scheduled for today.']);
        }
        session(['voice_sync_saved_ticket_id' => $ticketId]);
        return redirect()->route('ticket-printing')->with('print_follow_up_ticket', $ticketId);
    }

    private function isPlausibleMalaysiaIc(string $icNumber): bool
    {
        if (! preg_match('/^[0-9]{12}$/D', $icNumber)) {
            return false;
        }

        $year = (int) substr($icNumber, 0, 2);
        $month = (int) substr($icNumber, 2, 2);
        $day = (int) substr($icNumber, 4, 2);
        $hasPossibleBirthDate = checkdate($month, $day, 1900 + $year)
            || checkdate($month, $day, 2000 + $year);

        if (! $hasPossibleBirthDate) {
            return false;
        }

        $placeCode = substr($icNumber, 6, 2);
        $jpnStateCodes = [
            '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13', '14', '15', '16',
            '21', '22', '23', '24', '25', '26', '27', '28', '29', '30', '31', '32', '33', '34', '35', '36',
            '37', '38', '39', '40', '41', '42', '43', '44', '45', '46', '47', '48', '49', '50', '51', '52',
            '53', '54', '55', '56', '57', '58', '59', '82',
        ];
        $isStateCode = in_array($placeCode, $jpnStateCodes, true);
        $isOverseasBirthCode = (int) $placeCode >= 60 && (int) $placeCode <= 99;

        return $isStateCode || $isOverseasBirthCode;
    }

    private function findPatientByIc(string $icNumber): ?object
    {
        return DB::table('patients')
            ->whereRaw("REPLACE(REPLACE(icNumber, '-', ''), ' ', '') = ?", [$icNumber])
            ->first();
    }
}
