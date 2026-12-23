@extends('patient.checkInLayout')
@section('title', 'Choose your follow-up department')
@section('content')
    <p>Appointments for {{ now('Asia/Kuala_Lumpur')->format('d M Y') }}</p>
    @forelse ($appointments as $appointment)
        <form method="POST" action="{{ route('patient.follow-ups.check-in', $appointment->summaryId) }}">
            @csrf
            <button class="option" type="submit">{{ $appointment->deptName }}
                <small>Print ticket for appointment #{{ $appointment->summaryId }}</small>
            </button>
        </form>
    @empty
        <p>No follow-ups are waiting for check-in today.</p>
    @endforelse
    <a href="{{ route('patient.visit-choice') }}">Back</a> · <a href="{{ route('patient-ui') }}">Start over</a>
@endsection
