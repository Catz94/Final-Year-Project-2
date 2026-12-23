<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Doctor Portal - Patient Clinical Summary</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
    <script id="tailwind-config">
          tailwind.config = {
            darkMode: "class",
            theme: {
              extend: {
                "colors": {
                        "inverse-on-surface": "#ecf1ff",
                        "background": "#f9f9ff",
                        "on-tertiary": "#ffffff",
                        "tertiary-fixed": "#c9e6ff",
                        "on-secondary-fixed": "#00201d",
                        "surface": "#f9f9ff",
                        "on-tertiary-fixed-variant": "#004c6e",
                        "surface-container-highest": "#d8e3fb",
                        "on-primary-container": "#d4dcff",
                        "primary-container": "#1a56db",
                        "on-error": "#ffffff",
                        "tertiary-fixed-dim": "#89ceff",
                        "secondary-fixed-dim": "#6bd8cb",
                        "on-error-container": "#93000a",
                        "on-tertiary-container": "#bee2ff",
                        "on-primary-fixed-variant": "#003dab",
                        "outline": "#737686",
                        "primary": "#003fb1",
                        "surface-variant": "#d8e3fb",
                        "error-container": "#ffdad6",
                        "on-secondary-container": "#006f66",
                        "tertiary": "#004f72",
                        "surface-container-lowest": "#ffffff",
                        "on-primary-fixed": "#00174d",
                        "outline-variant": "#c3c5d7",
                        "error": "#ba1a1a",
                        "primary-fixed": "#dbe1ff",
                        "surface-container": "#e7eeff",
                        "surface-container-high": "#dee8ff",
                        "primary-fixed-dim": "#b5c4ff",
                        "tertiary-container": "#006895",
                        "surface-container-low": "#f0f3ff",
                        "inverse-primary": "#b5c4ff",
                        "on-secondary-fixed-variant": "#005049",
                        "surface-tint": "#1353d8",
                        "on-surface": "#111c2d",
                        "on-secondary": "#ffffff",
                        "on-surface-variant": "#434654",
                        "secondary-container": "#86f2e4",
                        "on-tertiary-fixed": "#001e2f",
                        "surface-bright": "#f9f9ff",
                        "inverse-surface": "#263143",
                        "surface-dim": "#cfdaf2",
                        "on-primary": "#ffffff",
                        "secondary": "#006a61",
                        "on-background": "#111c2d",
                        "secondary-fixed": "#89f5e7"
                },
                "borderRadius": {
                        "DEFAULT": "0.25rem",
                        "lg": "0.5rem",
                        "xl": "0.75rem",
                        "full": "9999px"
                },
                "spacing": {
                        "md": "1rem",
                        "sm": "0.5rem",
                        "gutter": "24px",
                        "margin-desktop": "32px",
                        "margin-mobile": "16px",
                        "xl": "2rem",
                        "xs": "0.25rem",
                        "lg": "1.5rem",
                        "base": "4px",
                        "2xl": "3rem"
                },
                "fontFamily": {
                        "body-lg": ["Inter"],
                        "headline-lg": ["Inter"],
                        "data-mono": ["Inter"],
                        "body-md": ["Inter"],
                        "label-caps": ["Inter"],
                        "display-kiosk": ["Inter"],
                        "body-sm-dense": ["Inter"],
                        "headline-lg-mobile": ["Inter"],
                        "headline-md": ["Inter"]
                },
                "fontSize": {
                        "body-lg": ["18px", {"lineHeight": "28px", "fontWeight": "400"}],
                        "headline-lg": ["32px", {"lineHeight": "40px", "fontWeight": "600"}],
                        "data-mono": ["14px", {"lineHeight": "20px", "fontWeight": "500"}],
                        "body-md": ["16px", {"lineHeight": "24px", "fontWeight": "400"}],
                        "label-caps": ["12px", {"lineHeight": "16px", "letterSpacing": "0.05em", "fontWeight": "700"}],
                        "display-kiosk": ["48px", {"lineHeight": "56px", "letterSpacing": "-0.02em", "fontWeight": "700"}],
                        "body-sm-dense": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                        "headline-lg-mobile": ["24px", {"lineHeight": "32px", "fontWeight": "600"}],
                        "headline-md": ["24px", {"lineHeight": "32px", "fontWeight": "600"}]
                }
              },
            },
          }
        </script>
    <style>
          .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
          }
          .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
          }
          .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
          }
          .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #c3c5d7;
            border-radius: 10px;
          }
          .history-content {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-out, padding 0.3s ease-out;
          }
          .history-item.active .history-content {
            max-height: 500px;
            padding-top: 1rem;
          }
          .history-item.active .expand-icon {
            transform: rotate(180deg);
          }
        </style>
    </head>
    <body class="bg-background text-on-background font-body-md overflow-hidden h-screen flex flex-col">
    <!-- Top Navigation Bar -->
    <nav class="flex justify-between items-center w-full px-gutter py-sm bg-surface-container-lowest border-b border-outline-variant z-30">
        <div class="flex items-center gap-md">
            <span class="text-headline-md font-headline-md font-semibold text-primary">Smart Hospital</span>
            <div class="h-6 w-px bg-outline-variant mx-sm"></div>
            <span class="font-body-md text-on-surface-variant">Doctor Portal</span>
        </div>
        <div class="flex items-center gap-lg">
            <div class="relative">
                <span class="material-symbols-outlined text-secondary p-sm rounded-full hover:bg-surface-container-high cursor-pointer transition-colors">notifications</span>
                <span class="absolute top-1 right-1 w-2 h-2 bg-error rounded-full border-2 border-surface-container-lowest"></span>
            </div>
            <span class="font-label-caps text-on-surface-variant uppercase">DR. {{ strtoupper($doctorName ?? session('user_name', 'Doctor')) }}</span>
            <button onclick="window.location.href='{{ url('/staff-login') }}'" class="px-3 py-1 border border-outline-variant rounded-lg text-xs font-bold text-on-surface-variant hover:bg-surface-container transition-colors">Log Out</button>
        </div>
    </nav>
    <div class="flex flex-1 overflow-hidden">
    
    <!-- Left Sidebar: Patient Queue (动态联动科室) -->
    <aside class="flex flex-col h-full w-72 bg-surface-container-low border-r border-outline-variant shadow-sm z-20">
    <div class="p-md border-b border-outline-variant">
    <div class="flex items-start justify-between gap-sm">
        <div>
            <h2 class="font-label-caps text-on-surface-variant tracking-widest mb-xs">PATIENT QUEUE</h2>
            <p id="queue-count" class="text-xs text-on-surface-variant opacity-70">{{ count($queueList) }} Patients Waiting in Department</p>
        </div>
        <button id="refresh-queue" type="button" class="inline-flex items-center gap-1 rounded-lg border border-outline-variant px-2 py-1 text-xs font-semibold text-primary hover:bg-primary-fixed" title="Refresh patient queue">
            <span class="material-symbols-outlined text-base">refresh</span>Refresh
        </button>
    </div>
    <p id="queue-refresh-status" class="mt-2 text-[10px] text-outline" aria-live="polite">Queue updates automatically.</p>
    </div>
    <div id="patient-queue-list" class="flex-1 overflow-y-auto custom-scrollbar">
    @forelse($queueList as $queue)
        @php
            $isActive = ($summary->ticketId == $queue->ticketId);
        @endphp
        <div onclick="window.location.href='{{ url('/doctor-dashboard?ticketId=' . $queue->ticketId) }}'" 
             class="p-md border-b border-outline-variant transition-all cursor-pointer {{ $isActive ? 'bg-primary-container text-on-primary-container border-l-4 border-primary' : 'hover:bg-surface-container-high' }}">
            <div class="flex justify-between items-start mb-xs">
                <span class="font-body-md {{ $isActive ? 'font-bold' : 'text-on-surface font-semibold' }}">{{ $queue->fullName }}</span>
                @if($isActive)
                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-on-primary-container text-primary-container font-bold">CURRENT</span>
                @else
                    <span class="text-[10px] text-on-surface-variant opacity-60">{{ \Carbon\Carbon::parse($queue->issueTime, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('H:i') }}</span>
                @endif
            </div>
            <p class="text-sm {{ $isActive ? 'opacity-90' : 'text-on-surface-variant' }}">ID: #{{ $queue->patientId }} (Ticket: {{ $queue->ticketNumber }})</p>
            @if($queue->transferHistory->isNotEmpty())
                <details class="mt-2 rounded-md bg-white/70 p-2 text-xs" onclick="event.stopPropagation()">
                    <summary class="cursor-pointer font-semibold text-primary">Transfer history ({{ $queue->transferHistory->count() }})</summary>
                    <div class="mt-2 space-y-2">
                        @foreach($queue->transferHistory as $transfer)
                            <div class="border-t border-outline-variant pt-2">
                                <p class="font-semibold">{{ $transfer->fromDepartment ?: 'Unknown' }} → {{ $transfer->toDepartment ?: 'Unknown' }}</p>
                                <p>{{ $transfer->reason }}</p>
                                <p class="text-outline">{{ $transfer->doctorName ?: $transfer->doctorId }} · {{ \Carbon\Carbon::parse($transfer->transferredAt, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}</p>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        </div>
    @empty
        <div class="p-md text-xs text-center text-outline">No patients in queue</div>
    @endforelse
    </div>
    <div class="p-md bg-surface-container-lowest border-t border-outline-variant">
    <button class="w-full flex items-center justify-center gap-sm p-sm rounded-lg text-primary hover:bg-primary-fixed transition-colors">
    <span class="material-symbols-outlined">analytics</span>
    <span class="font-label-caps">VIEW ANALYTICS</span>
    </button>
    </div>
    </aside>

    <!-- Main Content Area -->
    <main class="flex-1 overflow-y-auto custom-scrollbar bg-background p-lg relative pb-24">
    <input type="hidden" id="summary-id" value="{{ $summary->summaryId ?? '' }}">

    <!-- Patient Demographic Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-md mb-lg bg-white p-lg rounded-xl border border-outline-variant shadow-sm">
    <div class="flex items-center gap-lg">
    <div class="bg-surface-container-high rounded-xl p-md">
    <span class="material-symbols-outlined text-[48px] text-secondary">person</span>
    </div>
    <div>
    <h1 class="font-headline-lg text-on-surface">{{ $summary->fullName ?? 'Jonathan Doe' }}</h1>
    <div class="flex gap-md text-on-surface-variant font-body-md">
    <span class="">Age: {{ $age ?? 42 }}</span>
    <span class="text-outline-variant">|</span>
    <span class="">Gender: {{ $summary->gender ?? 'Male' }}</span>
    <span class="text-outline-variant">|</span>
    <span class="">DOB: {{ $summary->dateOfBirth ? \Carbon\Carbon::parse($summary->dateOfBirth)->format('d/m/Y') : '12/04/1982' }}</span>
    </div>
    </div>
    </div>
    </div>

    <div class="grid grid-cols-12 gap-gutter">
    <!-- Left & Center: Clinical Entry -->
    <div class="col-span-12 lg:col-span-8 flex flex-col gap-gutter overflow-y-auto" style="max-height: calc(100vh - 300px);">
    
    <!-- Vitals Input Section -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm p-lg">
    <h3 class="font-label-caps text-on-surface-variant mb-md flex items-center gap-sm">
    <span class="material-symbols-outlined">vitals</span>
        CURRENT VITALS
    </h3>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-md">
    <div class="space-y-xs">
    <label class="text-xs font-bold text-on-surface-variant">Blood Pressure</label>
    <div class="flex items-center gap-xs">
    <input id="input-bp" class="w-full bg-surface-container-low border-outline-variant rounded-lg p-sm text-center font-bold focus:ring-primary focus:border-primary" type="text" value="{{ $summary->bloodPressure ?? '' }}" placeholder="e.g. 120/80" aria-label="Blood pressure in millimeters of mercury">
    <span class="text-xs text-outline">mmHg</span>
    </div>
    </div>
    <div class="space-y-xs">
    <label class="text-xs font-bold text-on-surface-variant">Heart Rate</label>
    <div class="flex items-center gap-xs">
    <input id="input-hr" class="w-full bg-surface-container-low border-outline-variant rounded-lg p-sm text-center font-bold focus:ring-primary focus:border-primary" type="text" value="{{ $summary->heartRate ?? '' }}" placeholder="e.g. 72" aria-label="Heart rate in beats per minute">
    <span class="text-xs text-outline">bpm</span>
    </div>
    </div>
    <div class="space-y-xs">
    <label class="text-xs font-bold text-on-surface-variant">Temperature</label>
    <div class="flex items-center gap-xs">
    <input id="input-temp" class="w-full bg-surface-container-low border-outline-variant rounded-lg p-sm text-center font-bold focus:ring-primary focus:border-primary" type="text" value="{{ $summary->temperature ?? '' }}" placeholder="e.g. 36.8" aria-label="Temperature in degrees Celsius">
    <span class="text-xs text-outline">°C</span>
    </div>
    </div>
    <div class="space-y-xs">
    <label class="text-xs font-bold text-on-surface-variant">O2 Saturation</label>
    <div class="flex items-center gap-xs">
    <input id="input-o2" class="w-full bg-surface-container-low border-outline-variant rounded-lg p-sm text-center font-bold focus:ring-primary focus:border-primary" type="text" value="{{ $summary->o2Saturation ?? '' }}" placeholder="e.g. 98" aria-label="Oxygen saturation percentage">
    <span class="text-xs text-outline">%</span>
    </div>
    </div>
    </div>
    </div>

    <!-- Chief Complaint -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm p-lg">
    <div class="flex justify-between items-center mb-sm">
    <h3 class="font-label-caps text-on-surface flex items-center gap-sm">
    <span class="material-symbols-outlined text-primary">psychology</span>
        CHIEF COMPLAINT
    </h3>
    </div>
    <textarea id="input-complaint" class="w-full min-h-[100px] bg-surface-container-low border-outline-variant rounded-lg p-md text-body-md focus:ring-primary focus:border-primary" placeholder="Enter patient's reported symptoms...">{{ $summary->extractedSymptoms ?? '' }}</textarea>
    </div>

    <!-- Present Illness -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm p-lg">
    <div class="flex justify-between items-center mb-sm">
    <h3 class="font-label-caps text-on-surface flex items-center gap-sm">
    <span class="material-symbols-outlined text-primary">visibility</span>
        PRESENT ILLNESS
    </h3>
    </div>
    <textarea id="input-illness" class="w-full min-h-[100px] bg-surface-container-low border-outline-variant rounded-lg p-md text-body-md focus:ring-primary focus:border-primary" placeholder="Enter physical examination findings...">{{ $summary->structuredNarrative ?? '' }}</textarea>
    </div>

    <!-- AI Preliminary Impression -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm p-lg">
    <h3 class="font-label-caps text-on-surface mb-sm flex items-center gap-sm">
    <span class="material-symbols-outlined text-primary">psychology_alt</span>
        AI PRELIMINARY IMPRESSION · VERIFY BEFORE USE
    </h3>
    <textarea id="input-impression" class="w-full min-h-[90px] bg-surface-container-low border-outline-variant rounded-lg p-md text-body-md focus:ring-primary focus:border-primary" placeholder="AI-generated preliminary impression will appear here...">{{ $summary->preliminaryImpression ?? '' }}</textarea>
    </div>

    <!-- Doctor-confirmed Diagnosis -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm p-lg">
    <h3 class="font-label-caps text-on-surface mb-sm flex items-center gap-sm">
    <span class="material-symbols-outlined text-primary">fact_check</span>
        DOCTOR DIAGNOSIS
    </h3>
    <textarea id="input-diagnosis" class="w-full min-h-[90px] bg-surface-container-low border-outline-variant rounded-lg p-md text-body-md focus:ring-primary focus:border-primary" placeholder="Enter the diagnosis after your clinical review...">{{ $summary->preliminaryImpression ?? '' }}</textarea>
    <label class="mt-md flex items-center gap-sm font-semibold">
        <input type="checkbox" id="schedule-follow-up" @disabled(empty($summary))> Schedule a follow-up in this department
    </label>
    <label id="follow-up-date-label" class="mt-sm" hidden>
        Follow-up date
        <input id="follow-up-date" type="date" class="rounded-lg border-outline-variant" min="{{ now('Asia/Kuala_Lumpur')->toDateString() }}" disabled>
    </label>
    </div>

    <!-- Plan -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm p-lg">
    <h3 class="font-label-caps text-on-surface mb-sm flex items-center gap-sm">
    <span class="material-symbols-outlined text-primary">event_note</span>
        PLAN
    </h3>
    <textarea id="input-plan" class="w-full min-h-[100px] bg-surface-container-low border-outline-variant rounded-lg p-md text-body-md focus:ring-primary focus:border-primary" placeholder="Enter follow-up steps and orders..."></textarea>
    </div>
    </div>

    <!-- Right Column: Medical History Panel (动态加载该患者的往期病历) -->
    <div class="col-span-12 lg:col-span-4 flex flex-col gap-gutter overflow-y-auto" style="max-height: calc(100vh - 300px);">
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm flex flex-col h-full">
    <div class="p-lg border-b border-outline-variant">
    <h3 class="font-label-caps text-on-surface-variant flex items-center gap-sm">
    <span class="material-symbols-outlined">history</span>
        MEDICAL HISTORY
    </h3>
    </div>
    <div class="flex-1 overflow-y-auto custom-scrollbar p-md space-y-md">
    @forelse($medicalHistories as $history)
        <div class="history-item border border-outline-variant rounded-lg bg-surface-container-lowest hover:border-primary transition-all cursor-pointer group">
            <div class="p-md flex justify-between items-center" onclick="this.parentElement.classList.toggle('active')">
                <div>
                    <p class="text-xs font-bold text-primary">{{ \Carbon\Carbon::parse($history->lastUpdated, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}</p>
                    <p class="font-body-md text-on-surface font-semibold">Visit ID: {{ $history->historyId }}</p>
                    <p class="text-xs text-on-surface-variant">Department: {{ $history->departmentName ?: 'Not recorded' }}</p>
                </div>
                <span class="material-symbols-outlined expand-icon transition-transform text-outline group-hover:text-primary">expand_more</span>
            </div>
            <div class="history-content px-md pb-md">
                <div class="space-y-sm pt-sm border-t border-outline-variant">
                    <div>
                        <p class="text-[10px] font-bold text-on-surface-variant uppercase">Vital Signs</p>
                        <p class="text-sm">{{ $history->vitalSigns }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-on-surface-variant uppercase">Chief Complaint</p>
                        <p class="text-sm">{{ $history->chiefComplaint }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-on-surface-variant uppercase">Present Illness</p>
                        <p class="text-sm">{{ $history->presentIllness }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-on-surface-variant uppercase">Diagnosis</p>
                        <p class="text-sm">{{ $history->diagnosis }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-on-surface-variant uppercase">Plan</p>
                        <p class="text-sm">{{ $history->plan ?? '—' }}</p>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="p-md text-center text-sm text-outline">No prior medical history available</div>
    @endforelse
    </div>
    </div>
    </div>
    </div>
    </main>

    <!-- Bottom Action Bar -->
    <footer class="absolute bottom-0 left-0 right-0 h-20 bg-surface-container-high border-t border-outline-variant z-40 px-margin-desktop flex items-center justify-between shadow-[0_-4px_20px_rgba(0,0,0,0.05)]">
    <div class="flex gap-md">
    <button id="transfer-btn" type="button" class="px-lg py-sm rounded-lg border border-primary text-primary font-bold hover:bg-primary-fixed transition-colors active:opacity-70">
        Transfer
    </button>
    <button id="discard-draft-btn" type="button" class="px-lg py-sm rounded-lg border border-outline text-on-surface-variant font-bold hover:bg-surface-variant transition-colors active:opacity-70">
        Discard Draft
    </button>
    </div>
    <div class="flex items-center gap-lg">
    <button class="flex items-center gap-sm px-xl py-sm bg-primary text-white rounded-lg font-bold shadow-lg hover:brightness-110 transition-all active:scale-95" id="verify-btn">
    <span class="material-symbols-outlined">verified</span>
        Save &amp; Verify
    </button>
    </div>
    </footer>

    <div id="transfer-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" aria-labelledby="transfer-modal-title">
        <form id="transfer-form" class="w-full max-w-lg rounded-xl bg-white p-6 shadow-2xl">
            <h2 id="transfer-modal-title" class="text-lg font-bold">Transfer patient</h2>
            <p class="mt-1 text-sm text-slate-600">Choose the destination and record why this ticket needs transfer.</p>
            <label for="transfer-department" class="mt-5 block text-sm font-semibold">Destination department</label>
            <select id="transfer-department" name="toDeptId" required class="mt-1 w-full rounded-lg border-slate-300">
                <option value="">Choose department</option>
                @foreach($transferDepartments as $department)
                    <option value="{{ $department->deptId }}">{{ $department->deptName }}</option>
                @endforeach
            </select>
            <label for="transfer-reason" class="mt-4 block text-sm font-semibold">Transfer reason</label>
            <textarea id="transfer-reason" name="reason" required maxlength="2000" rows="4" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Explain the clinical or operational reason"></textarea>
            <p id="transfer-error" class="mt-2 hidden text-sm text-red-700" role="alert"></p>
            <div class="mt-5 flex justify-end gap-3">
                <button id="transfer-cancel" type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Cancel</button>
                <button id="transfer-submit" type="submit" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Confirm transfer</button>
            </div>
        </form>
    </div>
    </div>

    <!-- Notification Toast -->
    <div class="fixed top-24 right-8 bg-inverse-surface text-inverse-on-surface px-lg py-md rounded-xl shadow-2xl flex items-center gap-md translate-x-[150%] transition-transform duration-500 z-50" id="save-toast">
    <span class="material-symbols-outlined text-secondary-fixed">check_circle</span>
    <div class="flex flex-col">
    <span class="font-bold text-sm" id="toast-title">Note Verified</span>
    <span class="text-xs opacity-70" id="toast-desc">Patient record updated successfully.</span>
    </div>
    </div>

    <script>
        const scheduleFollowUp = document.getElementById('schedule-follow-up');
        const followUpDate = document.getElementById('follow-up-date');
        function updateFollowUpField() {
            followUpDate.disabled = !scheduleFollowUp.checked;
            followUpDate.required = scheduleFollowUp.checked;
            document.getElementById('follow-up-date-label').hidden = !scheduleFollowUp.checked;
            if (!scheduleFollowUp.checked) followUpDate.value = '';
        }
        scheduleFollowUp?.addEventListener('change', updateFollowUpField);
        const editableDraftFields = ['input-bp', 'input-hr', 'input-temp', 'input-o2', 'input-complaint', 'input-illness', 'input-impression', 'input-diagnosis', 'input-plan'];
        const originalDraftValues = Object.fromEntries(editableDraftFields.map(id => [id, document.getElementById(id)?.value ?? '']));
        document.getElementById('discard-draft-btn')?.addEventListener('click', () => {
            if (!window.confirm('Discard your unsaved edits and restore the values loaded when this patient was opened?')) return;
            if (scheduleFollowUp) { scheduleFollowUp.checked = false; updateFollowUpField(); }
            editableDraftFields.forEach(id => {
                const field = document.getElementById(id);
                if (field) field.value = originalDraftValues[id];
            });
        });

        const transferModal = document.getElementById('transfer-modal');
        const transferForm = document.getElementById('transfer-form');
        const transferError = document.getElementById('transfer-error');
        const transferButton = document.getElementById('transfer-submit');
        document.getElementById('transfer-btn')?.addEventListener('click', () => {
            if (!@json($summary->ticketId ?? null)) {
                alert('Select an active patient from the queue first.');
                return;
            }
            transferError.classList.add('hidden');
            transferModal.classList.remove('hidden');
            transferModal.classList.add('flex');
        });
        const closeTransferModal = () => {
            transferModal.classList.add('hidden');
            transferModal.classList.remove('flex');
        };
        document.getElementById('transfer-cancel')?.addEventListener('click', closeTransferModal);
        transferModal?.addEventListener('click', event => { if (event.target === transferModal) closeTransferModal(); });
        transferForm?.addEventListener('submit', async event => {
            event.preventDefault();
            const destination = document.getElementById('transfer-department').value;
            const destinationName = document.getElementById('transfer-department').selectedOptions[0]?.textContent.trim();
            const reason = document.getElementById('transfer-reason').value.trim();
            if (!destination || !reason) return;

            transferButton.disabled = true;
            try {
                const response = await fetch(@json(route('doctor.transfer')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ ticketId: @json($summary->ticketId ?? null), toDeptId: destination, reason })
                });
                const data = await response.json();
                if (!response.ok || !data.success) throw new Error(data.message || 'Transfer could not be saved.');
                window.location.href = @json(url('/doctor-dashboard'));
            } catch (error) {
                transferError.textContent = error.message;
                transferError.classList.remove('hidden');
            } finally {
                transferButton.disabled = false;
            }
        });

        const saveBtn = document.getElementById('verify-btn');
        const toast = document.getElementById('save-toast');
        const toastTitle = document.getElementById('toast-title');
        const toastDesc = document.getElementById('toast-desc');

        if (saveBtn) {
            saveBtn.addEventListener('click', () => {
                const summaryId = document.getElementById('summary-id').value;
                if (!summaryId) {
                    alert('当前没有可保存的临床总结记录！');
                    return;
                }

                if (scheduleFollowUp.checked && !followUpDate.reportValidity()) return;
                const payload = {
                    scheduleFollowUp: scheduleFollowUp.checked,
                    followUpDate: scheduleFollowUp.checked ? followUpDate.value : null,
                    summaryId: summaryId,
                    bloodPressure: document.getElementById('input-bp').value,
                    heartRate: document.getElementById('input-hr').value,
                    temperature: document.getElementById('input-temp').value,
                    o2Saturation: document.getElementById('input-o2').value,
                    extractedSymptoms: document.getElementById('input-complaint').value,
                    structuredNarrative: document.getElementById('input-illness').value,
                    preliminaryImpression: document.getElementById('input-impression').value,
                    diagnosis: document.getElementById('input-diagnosis').value,
                    plan: document.getElementById('input-plan').value
                };

                saveBtn.disabled = true;
                saveBtn.innerHTML = '<span class="material-symbols-outlined animate-spin">progress_activity</span> Saving...';

                fetch('{{ url("/doctor/save-verify") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                })
                .then(response => response.json())
                .then(data => {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = '<span class="material-symbols-outlined">verified</span> Save &amp; Verify';

                    if (data.success) {
                        toastTitle.textContent = "Success";
                        toastDesc.textContent = data.message;
                        toast.classList.remove('translate-x-[150%]');
                        setTimeout(() => {
                            toast.classList.add('translate-x-[150%]');
                        }, 3000);
                        setTimeout(() => {
                            window.location.href = @json(url('/doctor-dashboard'));
                        }, 900);
                    } else {
                        alert('保存失败: ' + (data.message || '未知错误'));
                    }
                })
                .catch(err => {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = '<span class="material-symbols-outlined">verified</span> Save &amp; Verify';
                    alert('网络连接错误，请稍后再试！');
                });
            });
        }

        const queueContainer = document.getElementById('patient-queue-list');
        const queueCount = document.getElementById('queue-count');
        const queueRefreshStatus = document.getElementById('queue-refresh-status');
        const queueRefreshButton = document.getElementById('refresh-queue');
        const queueRefreshIcon = queueRefreshButton?.querySelector('.material-symbols-outlined');
        const queueEndpoint = @json(route('doctor.queue'));
        const doctorDashboardUrl = @json(url('/doctor-dashboard'));
        const activeTicketId = @json($summary->ticketId ?? null);
        let queueRequestInProgress = false;

        function renderPatientQueue(queue) {
            queueCount.textContent = `${queue.length} Patients Waiting in Department`;
            queueContainer.replaceChildren();

            if (queue.length === 0) {
                const emptyMessage = document.createElement('div');
                emptyMessage.className = 'p-md text-xs text-center text-outline';
                emptyMessage.textContent = 'No patients in queue';
                queueContainer.appendChild(emptyMessage);
                return;
            }

            queue.forEach((ticket) => {
                const isActive = String(activeTicketId || '') === String(ticket.ticketId);
                const card = document.createElement('div');
                card.className = 'border-b border-outline-variant';
                const link = document.createElement('a');
                const url = new URL(doctorDashboardUrl, window.location.origin);
                url.searchParams.set('ticketId', ticket.ticketId);
                link.href = url.toString();
                link.className = `block w-full p-md transition-all cursor-pointer ${isActive ? 'bg-primary-container text-on-primary-container border-l-4 border-primary' : 'hover:bg-surface-container-high'}`;

                const titleRow = document.createElement('div');
                titleRow.className = 'flex justify-between items-start mb-xs';
                const patientName = document.createElement('span');
                patientName.className = `font-body-md ${isActive ? 'font-bold' : 'text-on-surface font-semibold'}`;
                patientName.textContent = ticket.fullName || 'Unknown patient';
                const badge = document.createElement('span');
                if (isActive) {
                    badge.className = 'text-[10px] px-1.5 py-0.5 rounded bg-on-primary-container text-primary-container font-bold';
                    badge.textContent = 'CURRENT';
                } else {
                    badge.className = 'text-[10px] text-on-surface-variant opacity-60';
                    badge.textContent = ticket.timeLabel || '';
                }
                titleRow.append(patientName, badge);

                const detail = document.createElement('p');
                detail.className = `text-sm ${isActive ? 'opacity-90' : 'text-on-surface-variant'}`;
                detail.textContent = `ID: #${ticket.patientId} (Ticket: ${ticket.ticketNumber})`;
                link.append(titleRow, detail);
                card.appendChild(link);

                if (Array.isArray(ticket.transferHistory) && ticket.transferHistory.length) {
                    const details = document.createElement('details');
                    details.className = 'mx-md mb-2 rounded-md bg-white/70 p-2 text-xs';
                    details.addEventListener('click', event => event.stopPropagation());
                    const summary = document.createElement('summary');
                    summary.className = 'cursor-pointer font-semibold text-primary';
                    summary.textContent = `Transfer history (${ticket.transferHistory.length})`;
                    details.appendChild(summary);
                    const historyList = document.createElement('div');
                    historyList.className = 'mt-2 space-y-2';
                    ticket.transferHistory.forEach(transfer => {
                        const item = document.createElement('div');
                        item.className = 'border-t border-outline-variant pt-2';
                        const departments = document.createElement('p');
                        departments.className = 'font-semibold';
                        departments.textContent = `${transfer.fromDepartment || 'Unknown'} → ${transfer.toDepartment || 'Unknown'}`;
                        const reason = document.createElement('p');
                        reason.textContent = transfer.reason || '';
                        const meta = document.createElement('p');
                        meta.className = 'text-outline';
                        meta.textContent = `${transfer.doctorName || 'Doctor'} · ${transfer.transferredAt || ''}`;
                        item.append(departments, reason, meta);
                        historyList.appendChild(item);
                    });
                    details.append(summary, historyList);
                    card.appendChild(details);
                }
                queueContainer.appendChild(card);
            });
        }

        async function refreshPatientQueue(showFailure = true) {
            if (queueRequestInProgress || !queueContainer) return;
            queueRequestInProgress = true;
            if (queueRefreshButton) queueRefreshButton.disabled = true;
            if (queueRefreshIcon) queueRefreshIcon.classList.add('animate-spin');

            try {
                const response = await fetch(queueEndpoint, {
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store'
                });
                if (!response.ok) throw new Error('Queue refresh failed');
                const data = await response.json();
                renderPatientQueue(Array.isArray(data.queue) ? data.queue : []);
                queueRefreshStatus.textContent = `Updated at ${new Date().toLocaleTimeString()}`;
            } catch (error) {
                if (showFailure) queueRefreshStatus.textContent = 'Could not refresh automatically. Use Refresh to try again.';
            } finally {
                queueRequestInProgress = false;
                if (queueRefreshButton) queueRefreshButton.disabled = false;
                if (queueRefreshIcon) queueRefreshIcon.classList.remove('animate-spin');
            }
        }

        queueRefreshButton?.addEventListener('click', () => refreshPatientQueue(true));
        refreshPatientQueue(false);
        window.setInterval(() => {
            if (document.visibilityState === 'visible') refreshPatientQueue(false);
        }, 15000);
    </script>
</body>
</html>
