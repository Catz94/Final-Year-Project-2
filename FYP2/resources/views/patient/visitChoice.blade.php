@extends('patient.checkInLayout')
@section('title', 'What brings you in today?')
@section('content')
    <a class="option" href="{{ route('voice-sync') }}">New consultation
        <small>Describe the symptoms you want to discuss today.</small>
    </a>
    <a class="option" href="{{ route('patient.follow-ups') }}">Scheduled follow-up
        <small>Choose your department and print your queue ticket.</small>
    </a>
    <a href="{{ route('patient-ui') }}">Start over</a>
@endsection
