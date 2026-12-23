@extends('admin.layout')

@section('title', 'Summary Review')
@section('page-heading', 'Patient Logs')

@section('content')
    <a href="{{ route('admin.patient-logs') }}" class="mb-5 inline-flex items-center gap-1 text-sm font-semibold text-blue-700 hover:underline"><span class="material-symbols-outlined text-lg">arrow_back</span>Back to patient logs</a>
    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold">Summary for {{ $summary->fullName }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ $summary->ticketNumber ?: $summary->ticketId }} · {{ $summary->deptName ?: 'Department unassigned' }} · {{ \Carbon\Carbon::parse($summary->issueTime, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p>
        </div>
        <span class="rounded-full bg-amber-100 px-3 py-1.5 text-xs font-bold uppercase tracking-wide text-amber-800">Awaiting doctor review</span>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="mb-3 text-lg font-bold">Patient details</h3>
            <dl class="grid grid-cols-2 gap-y-3 text-sm">
                <dt class="text-slate-500">Patient ID</dt><dd class="font-medium">{{ $summary->patientId }}</dd>
                <dt class="text-slate-500">Gender</dt><dd class="font-medium">{{ $summary->gender }}</dd>
                <dt class="text-slate-500">Date of birth</dt><dd class="font-medium">{{ $summary->dateOfBirth }}</dd>
                <dt class="text-slate-500">Queue status</dt><dd class="font-medium">{{ $summary->status }}</dd>
            </dl>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="mb-3 text-lg font-bold">Symptoms reported</h3>
            <p class="whitespace-pre-wrap text-sm leading-6 text-slate-700">{{ $summary->extractedSymptoms }}</p>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
            <h3 class="mb-3 text-lg font-bold">Structured narrative</h3>
            <p class="whitespace-pre-wrap text-sm leading-6 text-slate-700">{{ $summary->structuredNarrative }}</p>
        </section>
        @if ($summary->preliminaryImpression)
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
                <h3 class="mb-3 text-lg font-bold">AI preliminary impression</h3>
                <p class="whitespace-pre-wrap text-sm leading-6 text-slate-700">{{ $summary->preliminaryImpression }}</p>
            </section>
        @endif
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
            <h3 class="mb-3 text-lg font-bold">Recorded observations</h3>
            <dl class="grid gap-3 text-sm sm:grid-cols-4">
                <div><dt class="text-slate-500">Blood pressure</dt><dd class="font-semibold">{{ $summary->bloodPressure ?: '—' }}</dd></div>
                <div><dt class="text-slate-500">Heart rate</dt><dd class="font-semibold">{{ $summary->heartRate ? $summary->heartRate . ' bpm' : '—' }}</dd></div>
                <div><dt class="text-slate-500">Temperature</dt><dd class="font-semibold">{{ $summary->temperature ? $summary->temperature . ' °C' : '—' }}</dd></div>
                <div><dt class="text-slate-500">Oxygen saturation</dt><dd class="font-semibold">{{ $summary->o2Saturation ? $summary->o2Saturation . '%' : '—' }}</dd></div>
            </dl>
        </section>
    </div>
    <p class="mt-5 rounded-lg bg-blue-50 p-4 text-sm text-blue-900">This page is a read-only administrative view. Clinical verification remains in the doctor workstation.</p>
@endsection
