@extends('admin.layout')

@section('title', 'Patient Logs')
@section('page-heading', 'Patient Logs')

@section('content')
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h2 class="text-2xl font-bold">Awaiting doctor review</h2>
            <p class="mt-1 text-sm text-slate-600">Summaries disappear from this list after a doctor verifies them.</p>
        </div>
        <form method="GET" action="{{ route('admin.patient-logs') }}" class="flex gap-2">
            <label class="sr-only" for="search">Search patient, ticket or patient ID</label>
            <input id="search" name="search" value="{{ $search }}" class="w-full rounded-lg border-slate-300 text-sm sm:w-72" placeholder="Search name, ticket or patient ID">
            <button class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Search</button>
        </form>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Ticket / time</th>
                        <th class="px-4 py-3">Patient</th>
                        <th class="px-4 py-3">Department</th>
                        <th class="px-4 py-3">Symptoms</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($summaries as $summary)
                        <tr class="align-top hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-4">
                                <p class="font-semibold">{{ $summary->ticketNumber ?: $summary->ticketId }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ \Carbon\Carbon::parse($summary->issueTime, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p>
                            </td>
                            <td class="px-4 py-4">
                                <p class="font-semibold">{{ $summary->fullName }}</p>
                                <p class="mt-1 text-xs text-slate-500">Patient #{{ $summary->patientId }}</p>
                            </td>
                            <td class="px-4 py-4">{{ $summary->deptName ?: 'Unassigned' }}</td>
                            <td class="max-w-sm px-4 py-4 text-slate-600"><p class="line-clamp-2">{{ $summary->extractedSymptoms }}</p></td>
                            <td class="px-4 py-4"><span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $summary->status }}</span></td>
                            <td class="whitespace-nowrap px-4 py-4 text-right">
                                <a href="{{ route('admin.patient-logs.show', $summary->summaryId) }}" class="font-semibold text-blue-700 hover:underline">Review summary</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-12 text-center text-slate-500">No unverified summaries found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($summaries->hasPages())
            <div class="border-t border-slate-100 px-4 py-3">{{ $summaries->links() }}</div>
        @endif
    </div>
@endsection
