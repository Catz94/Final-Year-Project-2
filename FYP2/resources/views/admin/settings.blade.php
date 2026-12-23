@extends('admin.layout')

@section('title', 'Settings')
@section('page-heading', 'Settings')

@section('content')
    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="max-w-4xl rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">Speech recognition</h2>
                <p class="mt-1 text-sm text-slate-600">Choose the Faster-Whisper model used by the local UserFront service.</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $serviceOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $serviceOnline ? 'Service online' : 'Service offline' }}</span>
        </div>

        <dl class="mb-6 grid gap-3 rounded-lg bg-slate-50 p-4 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">Saved selection</dt><dd class="mt-1 font-semibold">{{ $savedModel ?: 'Not saved yet' }}</dd></div>
            <div><dt class="text-slate-500">Model currently loaded</dt><dd class="mt-1 font-semibold">{{ $runningModel ?: 'Unknown' }}</dd></div>
        </dl>

        @unless ($settingsTableReady)
            <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                The model-selection table has not been created yet. Apply migration <code class="rounded bg-white px-1 py-0.5">2026_11_16_000001_create_ai_model_settings_table</code> before saving this setting.
            </div>
        @endunless

        <form method="POST" action="{{ route('admin.settings.whisper.update') }}" class="space-y-4">
            @csrf @method('PUT')
            <div>
                <label for="whisperModel" class="mb-1 block text-sm font-semibold">Whisper model</label>
                <select id="whisperModel" name="whisperModel" required class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600">
                    @foreach ($models as $modelId => $model)
                        <option value="{{ $modelId }}" @selected(old('whisperModel', $savedModel ?: ($runningModel ?: 'small')) === $modelId)>{{ $model['label'] }} — {{ $model['resource'] }}</option>
                    @endforeach
                </select>
            </div>
            <p class="text-sm leading-6 text-slate-600">The first change to a model may download its weights. Larger models can use substantially more memory and take longer to load; if loading fails, the currently running model stays active.</p>
            <button type="submit" @disabled(! $serviceOnline || ! $settingsTableReady) class="rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50">Apply model</button>
        </form>
    </section>

    <section class="mt-5 max-w-4xl rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-xl font-bold">Consultation timing</h2>
        <p class="mt-1 text-sm text-slate-600">Applies to new consultations. Set the final answer grace period to 0 to end at the time limit.</p>
        <form method="POST" action="{{ route('admin.settings.interview-timing.update') }}" class="mt-5 space-y-4">
            @csrf @method('PUT')
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="interview_seconds" class="mb-1 block text-sm font-semibold">Interview time limit (seconds)</label>
                    <input id="interview_seconds" name="interview_seconds" type="number" min="15" max="600" required value="{{ old('interview_seconds', $interviewTiming['interview_seconds']) }}" class="w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label for="interview_grace_seconds" class="mb-1 block text-sm font-semibold">Final answer grace period (seconds)</label>
                    <input id="interview_grace_seconds" name="interview_grace_seconds" type="number" min="0" max="120" required value="{{ old('interview_grace_seconds', $interviewTiming['interview_grace_seconds']) }}" class="w-full rounded-lg border-slate-300">
                </div>
            </div>
            <button type="submit" @disabled(! $settingsTableReady) class="rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Save consultation timing</button>
        </form>
    </section>

    <section class="mt-5 max-w-4xl rounded-xl border border-blue-100 bg-blue-50 p-5 text-sm leading-6 text-blue-950">
        <h3 class="font-bold">About language and dialect recognition</h3>
        <p class="mt-1">Selecting a larger model may change recognition quality and speed, but does not guarantee better recognition of Malaysian regional dialects. The service is now stored under UserFront; the Laravel voice kiosk still needs to send recorded audio to its transcription endpoint before it can use Whisper.</p>
    </section>
@endsection
