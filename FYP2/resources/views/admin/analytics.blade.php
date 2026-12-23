@extends('admin.layout')

@section('title', 'Analytics')
@section('page-heading', 'Analytics')

@section('content')
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h2 class="text-2xl font-bold">Patient flow</h2>
            <p class="mt-1 text-sm text-slate-600">Operational counts from queue tickets and doctor review status.</p>
        </div>
        <form method="GET" action="{{ route('admin.analytics') }}" class="flex flex-wrap items-end gap-2">
            <div><label for="from" class="mb-1 block text-xs font-semibold text-slate-600">From</label><input id="from" name="from" type="date" value="{{ $startDate->toDateString() }}" class="rounded-lg border-slate-300 text-sm"></div>
            <div><label for="to" class="mb-1 block text-xs font-semibold text-slate-600">To</label><input id="to" name="to" type="date" value="{{ $endDate->toDateString() }}" class="rounded-lg border-slate-300 text-sm"></div>
            <button class="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white">Apply</button>
        </form>
    </div>

    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([['Daily visits', $selectedDayVisits, 'On ' . $endDate->format('d M Y')], ['Currently waiting', $currentQueue, 'status = WAITING'], ['Awaiting doctor review', $pendingSummaries, 'Waiting tickets with unverified summaries within 24 hours'], ['Doctor-verified summaries', $verifiedSummaries, 'verified in selected period']] as [$label, $value, $note])
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-semibold text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($value) }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $note }}</p>
            </article>
        @endforeach
    </div>

    <div class="grid gap-5 xl:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-lg font-bold">Daily visits</h3>
            <p class="mb-5 text-xs text-slate-500">Per-day breakdown for the selected date range, based on ticket issue time</p>
            <div class="space-y-3">
                @php($maxDailyVisits = max(array_column($dailyVisits, 'total') ?: [0]))
                @foreach ($dailyVisits as $visit)
                    <div class="grid grid-cols-[90px_1fr_38px] items-center gap-3 text-sm">
                        <span class="text-slate-600">{{ \Carbon\Carbon::parse($visit['date'])->format('d M') }}</span>
                        <div class="h-3 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-blue-600" style="width: {{ $maxDailyVisits > 0 ? max(3, ($visit['total'] / $maxDailyVisits) * 100) : 0 }}%"></div></div>
                        <span class="text-right font-semibold">{{ $visit['total'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-lg font-bold">Visits by department</h3>
            <p class="mb-5 text-xs text-slate-500">Based on department assigned to each queue ticket</p>
            <div class="space-y-4">
                @php($maxDepartmentVisits = max($departmentVolumes->pluck('total')->map(fn ($value) => (int) $value)->all() ?: [0]))
                @forelse ($departmentVolumes as $department)
                    <div>
                        <div class="mb-1 flex justify-between gap-3 text-sm"><span class="font-medium">{{ $department->deptName }}</span><span class="font-semibold">{{ $department->total }}</span></div>
                        <div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-teal-600" style="width: {{ $maxDepartmentVisits > 0 ? max(3, ($department->total / $maxDepartmentVisits) * 100) : 0 }}%"></div></div>
                    </div>
                @empty
                    <p class="py-8 text-center text-sm text-slate-500">No queue tickets in this period.</p>
                @endforelse
            </div>
        </section>
    </div>
    <p class="mt-5 rounded-lg bg-amber-50 p-4 text-sm text-amber-900">Waiting duration, AI accuracy, and department efficiency are not shown because the current database does not record the required timing or comparison events.</p>
@endsection
