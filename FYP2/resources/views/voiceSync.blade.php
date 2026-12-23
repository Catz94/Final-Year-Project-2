<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Symptom Interview | SmartHealth</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <style>
        :root { color-scheme: light; }
        body { font-family: Inter, sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 500, 'GRAD' 0, 'opsz' 24; }
        [hidden] { display: none !important; }
        .voice-bg { background: radial-gradient(ellipse at 50% 46%, #fff 0%, #f9faff 46%, #f4f6ff 100%); }
        .mic-orbit { box-shadow: 0 22px 55px rgba(30, 86, 220, .2), 0 0 0 16px rgba(61, 112, 239, .07); transition: transform .2s ease, box-shadow .25s ease, background .25s ease; }
        .mic-orbit:hover { transform: translateY(-2px); box-shadow: 0 26px 60px rgba(30, 86, 220, .27), 0 0 0 19px rgba(61, 112, 239, .09); }
        .mic-orbit.listening { background: linear-gradient(145deg, #7c3aed, #2563eb 48%, #06b6d4); box-shadow: 0 20px 60px rgba(80, 73, 220, .28), 0 0 0 18px rgba(113, 91, 235, .1); animation: mic-pulse 1.8s ease-in-out infinite; }
        .mic-orbit.busy { background: linear-gradient(145deg, #2563eb, #7c3aed, #ec4899); animation: mic-thinking 1.3s ease-in-out infinite; }
        @keyframes mic-pulse { 50% { box-shadow: 0 20px 60px rgba(80, 73, 220, .36), 0 0 0 27px rgba(113, 91, 235, .04); } }
        @keyframes mic-thinking { 50% { transform: scale(.96); filter: hue-rotate(35deg); } }
        .sound-bar { transform-origin: center; background: linear-gradient(180deg, #22d3ee, #4f46e5 58%, #a855f7); opacity: .45; transition: height 80ms linear, opacity 120ms linear; }
        .sound-bar.active { opacity: 1; }
        .question-card { animation: question-in .35s ease-out both; }
        @keyframes question-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; } }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <div class="flex min-h-screen flex-col">
        <header class="border-b border-slate-200 bg-white shadow-sm">
            <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-4 px-5 py-4 sm:px-8">
                <div class="flex items-center gap-3">
                    <span class="material-symbols-outlined text-4xl text-blue-800">health_and_safety</span>
                    <div><p class="text-2xl font-extrabold tracking-tight text-blue-900">Smart Hospital</p><p class="text-xs font-semibold uppercase tracking-[.2em] text-slate-500">Self-Service Diagnostic Terminal</p></div>
                </div>
                <div class="rounded-full bg-blue-50 px-5 py-2.5 text-sm text-blue-950">
                    <span class="font-semibold">Welcome, {{ $patient->fullName }}</span>
                    <span class="ml-1 text-slate-500">(Patient #{{ $patient->patientId }})</span>
                </div>
                <label class="sr-only" for="language">Spoken language</label>
                <select id="language" class="rounded-xl border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-blue-600 focus:ring-blue-600">
                    <option value="auto">Auto detect</option><option value="en">English</option><option value="ms">Bahasa Melayu</option><option value="zh">中文</option>
                </select>
            </div>
        </header>

        <main class="voice-bg flex flex-1 flex-col">
            <section class="mx-auto flex w-full max-w-5xl flex-1 flex-col items-center justify-center px-5 py-12 text-center sm:px-8 sm:py-16">
                @if (session('patient_registered'))
                    <div class="mb-8 rounded-full border border-emerald-200 bg-emerald-50 px-5 py-2 text-sm font-medium text-emerald-900">Your details are saved. You can begin the symptom interview.</div>
                @endif

                @if (count($medicalHistory))
                    <details class="mb-8 w-full max-w-3xl rounded-2xl border border-blue-100 bg-white/80 p-4 text-left text-sm text-blue-950 shadow-sm">
                        <summary class="cursor-pointer font-semibold">Previous medical history found ({{ count($medicalHistory) }} entries)</summary>
                        <p class="mt-2 text-xs leading-5 text-slate-600">Relevant history is supplied to the interview assistant as context. It will not be treated as a confirmed current symptom.</p>
                        <ul class="mt-2 list-inside list-disc space-y-1 text-xs">
                            @foreach ($medicalHistory as $history)
                                <li>{{ \Carbon\Carbon::parse($history['lastUpdated'], 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }} · {{ $history['chiefComplaint'] }} · {{ $history['diagnosis'] }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                <div id="intro-copy" class="mb-10 max-w-4xl">
                    <p id="voice-kicker" class="mb-3 text-sm font-bold uppercase tracking-[.22em] text-blue-700">Private voice consultation</p>
                    <h1 id="intro-title" class="text-3xl font-extrabold leading-tight tracking-tight text-slate-900 sm:text-5xl" aria-live="polite">Good day. Please describe your main concern.</h1>
                    <p id="voice-instructions" class="mt-4 text-lg text-slate-600">Speak naturally in English, Bahasa Melayu, or Chinese.</p>
                </div>

                <div class="relative flex h-36 w-full max-w-lg items-center justify-center" aria-hidden="true">
                    <div id="visualizer" class="flex h-24 items-center justify-center gap-1.5 sm:gap-2.5">
                        @for ($i = 0; $i < 25; $i++)
                            <span class="sound-bar w-1.5 rounded-full sm:w-2" style="height: {{ 8 + (($i * 7) % 17) }}px"></span>
                        @endfor
                    </div>
                    <button id="mic-button" type="button" aria-label="Start voice interview" class="mic-orbit absolute z-10 flex h-28 w-28 items-center justify-center rounded-full bg-gradient-to-br from-blue-600 to-blue-800 text-white focus:outline-none focus:ring-4 focus:ring-blue-200 disabled:cursor-wait sm:h-32 sm:w-32">
                        <span id="mic-icon" class="material-symbols-outlined text-5xl">mic</span>
                    </button>
                </div>

                <h2 id="state-title" class="mt-8 text-2xl font-extrabold text-blue-800 sm:text-3xl">Tap the microphone to begin</h2>
                <p id="status" class="mt-2 min-h-7 max-w-2xl text-base text-slate-600 sm:text-lg" role="status" aria-live="polite">Your microphone will listen for speech and stop after a short pause.</p>
                <p id="timer" class="mt-3 font-mono text-sm font-semibold text-blue-800" aria-live="polite"></p>

                <div class="mt-8 flex flex-wrap justify-center gap-3">
                    <button id="finish-recording" type="button" hidden class="rounded-xl border border-blue-300 bg-white px-5 py-3 font-semibold text-blue-800 shadow-sm hover:bg-blue-50">Finish speaking</button>
                    <button id="retry-button" type="button" hidden class="rounded-xl border border-blue-300 bg-white px-5 py-3 font-semibold text-blue-800 shadow-sm hover:bg-blue-50">Record that again</button>
                    <button id="text-toggle" type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-500 underline decoration-slate-300 underline-offset-4 hover:text-blue-700">Use keyboard instead</button>
                    <button id="restart-button" type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-500 underline decoration-slate-300 underline-offset-4 hover:text-blue-700">Start over</button>
                    <button id="leave-button" type="button" class="rounded-xl bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Back to patient check-in</button>
                </div>
                <dialog id="leave-dialog" aria-labelledby="leave-title" class="m-auto w-full max-w-sm rounded-xl bg-white p-6 shadow-xl backdrop:bg-black/50">
                    <h2 id="leave-title" class="text-lg font-bold">Exit this consultation?</h2>
                    <p class="mt-2 text-sm text-slate-600">Your current conversation will be cleared when you start a new consultation.</p>
                    <form method="dialog" class="mt-5 flex justify-end gap-3">
                        <button autofocus class="rounded-lg border px-4 py-2">Keep speaking</button>
                        <a href="{{ route('patient-ui') }}" class="rounded-lg bg-red-700 px-4 py-2 font-semibold text-white hover:bg-red-800">Exit consultation</a>
                    </form>
                </dialog>

                <div id="text-fallback" hidden class="mt-5 w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm">
                    <label for="text-reply" class="block text-sm font-semibold text-slate-700">Type your concern or answer</label>
                    <textarea id="text-reply" maxlength="4000" rows="3" class="mt-2 w-full rounded-xl border-slate-300 focus:border-blue-600 focus:ring-blue-600" placeholder="Type here…"></textarea>
                    <button id="send-text" type="button" class="mt-3 rounded-xl bg-blue-700 px-5 py-3 font-bold text-white hover:bg-blue-800 disabled:opacity-50">Send reply</button>
                </div>

                <details class="mt-8 w-full max-w-3xl text-left">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-500 hover:text-blue-700">View recognized conversation</summary>
                    <pre id="transcript" class="mt-3 max-h-64 overflow-auto whitespace-pre-wrap break-words rounded-xl bg-white/80 p-4 text-sm leading-6 text-slate-700 shadow-sm">Your recognized conversation will appear here.</pre>
                </details>

                <div id="error-box" hidden class="mt-6 max-w-2xl rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-left text-sm text-rose-900" role="alert"></div>
                <div id="department-card" hidden class="mt-8 w-full max-w-xl rounded-2xl border border-emerald-200 bg-emerald-50 px-6 py-5 text-center shadow-sm" aria-live="polite">
                    <p class="text-xs font-bold uppercase tracking-[.18em] text-emerald-800">Your assigned department</p>
                    <p id="department-name" class="mt-2 text-2xl font-extrabold text-emerald-950"></p>
                    <p id="ticket-progress" class="mt-2 text-sm text-emerald-900">Preparing your queue ticket…</p>
                </div>
            </section>
        </main>

        <footer class="border-t border-blue-100 bg-blue-50 px-4 py-4 text-center text-xs text-slate-500">© 2024 SmartHealth Hospital System. All rights reserved.</footer>
    </div>

    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const interviewId = @json($interviewId);
        const interviewTiming = @json($interviewTiming);
        const interviewDurationMs = interviewTiming.interview_seconds * 1000;
        const graceDurationMs = interviewTiming.interview_grace_seconds * 1000;
        const endpoints = {
            transcribe: @json(route('voice-sync.transcribe')),
            interview: @json(route('voice-sync.interview')),
            submit: @json(route('voice-sync.submit'))
        };
        const turns = [];
        const micButton = document.getElementById('mic-button');
        const micIcon = document.getElementById('mic-icon');
        const stateTitle = document.getElementById('state-title');
        const statusEl = document.getElementById('status');
        const timerEl = document.getElementById('timer');
        const introCopy = document.getElementById('intro-copy');
        const introTitle = document.getElementById('intro-title');
        const transcriptEl = document.getElementById('transcript');
        const retryButton = document.getElementById('retry-button');
        const finishRecordingButton = document.getElementById('finish-recording');
        const errorBox = document.getElementById('error-box');
        const textFallback = document.getElementById('text-fallback');
        const textReply = document.getElementById('text-reply');
        const sendTextButton = document.getElementById('send-text');
        const bars = [...document.querySelectorAll('.sound-bar')];
        const visualizer = document.getElementById('visualizer');
        const departmentCard = document.getElementById('department-card');
        let mediaRecorder = null;
        let mediaStream = null;
        let audioContext = null;
        let analyser = null;
        let sourceNode = null;
        let chunks = [];
        let busy = false;
        let restarting = false;
        let savingTicket = false;
        const interviewRequests = new AbortController();
        const restartButton = document.getElementById('restart-button');
        document.getElementById('leave-button').addEventListener('click', () => {
            document.getElementById('leave-dialog').showModal();
        });
        let finished = false;
        let started = false;
        let speechDetected = false;
        let speechStartedAt = 0;
        let silenceStartedAt = null;
        let noiseFloor = 0.004;
        let recordingFrame = null;
        let interviewStartedAt = null;
        let deadlineReached = false;
        let graceExpired = false;
        let deadlineTimer = null;
        let graceTimer = null;
        let countdownTimer = null;
        let autoStartTimer = null;
        let transcriptionSlowTimer = null;
        let latestFinal = null;

        function setState(title, message, mode = 'idle') {
            stateTitle.textContent = title;
            statusEl.textContent = message;
            micButton.classList.toggle('listening', mode === 'listening');
            micButton.classList.toggle('busy', ['transcribing', 'thinking'].includes(mode));
            micButton.disabled = ['transcribing', 'thinking', 'done'].includes(mode);
            micIcon.textContent = mode === 'listening' ? 'graphic_eq' : mode === 'thinking' || mode === 'transcribing' ? 'autorenew' : mode === 'done' ? 'check_circle' : 'mic';
            visualizer.classList.toggle('opacity-40', mode === 'idle' || mode === 'done');
        }
        function renderTranscript() {
            transcriptEl.textContent = turns.map(turn => `${turn.role === 'patient' ? 'You' : 'AI'}: ${turn.text}`).join('\n\n') || 'Your recognized conversation will appear here.';
        }
        function beginClock() {
            if (interviewStartedAt !== null) return;
            interviewStartedAt = Date.now();
            const deadline = interviewStartedAt + interviewDurationMs;
            countdownTimer = setInterval(() => {
                const remaining = Math.max(0, deadline - Date.now());
                timerEl.textContent = `Time remaining: ${String(Math.floor(remaining / 60000)).padStart(2, '0')}:${String(Math.floor(remaining % 60000 / 1000)).padStart(2, '0')}`;
            }, 500);
            deadlineTimer = setTimeout(onDeadline, interviewDurationMs);
        }
        function stopAudioAnalysis() {
            if (recordingFrame) cancelAnimationFrame(recordingFrame);
            recordingFrame = null;
            try { sourceNode?.disconnect(); } catch (_) {}
            sourceNode = null;
            analyser = null;
            audioContext?.close().catch(() => {});
            audioContext = null;
        }
        function stopTracks() {
            mediaStream?.getTracks().forEach(track => track.stop());
            mediaStream = null;
        }
        function stopRecording(reason = 'silence') {
            if (!mediaRecorder || mediaRecorder.state === 'inactive') return;
            finishRecordingButton.hidden = true;
            micButton.disabled = true;
            if (reason === 'silence') setState('Transcribing your voice…', 'Your answer is being converted to text.', 'transcribing');
            else if (reason === 'limit') setState('Transcribing your answer…', 'Recording time limit reached.', 'transcribing');
            mediaRecorder.stop();
            stopAudioAnalysis();
        }
        function analyzeAudio() {
            if (!analyser || !mediaRecorder || mediaRecorder.state === 'inactive') return;
            const samples = new Uint8Array(analyser.fftSize);
            analyser.getByteTimeDomainData(samples);
            let sum = 0;
            for (const sample of samples) { const value = (sample - 128) / 128; sum += value * value; }
            const rms = Math.sqrt(sum / samples.length);
            const elapsed = Date.now() - speechStartedAt;
            if (elapsed < 650) noiseFloor = noiseFloor * .85 + rms * .15;
            const threshold = Math.max(.012, noiseFloor * 2.8);
            const voice = rms > threshold;
            const scale = Math.min(1, Math.max(0, (rms - noiseFloor) / .14));
            bars.forEach((bar, index) => {
                const wave = Math.abs(Math.sin((index + 1) * .72 + Date.now() / 115));
                const height = 9 + scale * (22 + wave * 43);
                bar.style.height = `${height}px`;
                bar.classList.toggle('active', voice && scale > .1);
            });
            if (voice) {
                if (!speechDetected && rms > Math.max(.018, noiseFloor * 3.5)) speechDetected = true;
                if (speechDetected) silenceStartedAt = null;
            } else if (speechDetected) {
                if (silenceStartedAt === null) silenceStartedAt = Date.now();
                if (Date.now() - silenceStartedAt >= 2500 && Date.now() - speechStartedAt >= 1200) {
                    stopRecording('silence');
                    return;
                }
            } else if (Date.now() - speechStartedAt >= 14000) {
                stopRecording('no-speech');
                return;
            }
            if (Date.now() - speechStartedAt >= 45000) {
                stopRecording('limit');
                return;
            }
            recordingFrame = requestAnimationFrame(analyzeAudio);
        }
        async function startRecording() {
            if (busy || finished || graceExpired || !textFallback.hidden) return;
            errorBox.hidden = true;
            retryButton.hidden = true;
            try {
                if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) throw new Error('Microphone recording is unavailable in this browser. Use a recent Chrome or Edge browser.');
                mediaStream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
                if (busy || finished || !textFallback.hidden) {
                    stopTracks();
                    return;
                }
                audioContext = new (window.AudioContext || window.webkitAudioContext)();
                analyser = audioContext.createAnalyser();
                analyser.fftSize = 2048;
                sourceNode = audioContext.createMediaStreamSource(mediaStream);
                sourceNode.connect(analyser);
                chunks = [];
                speechDetected = false;
                silenceStartedAt = null;
                noiseFloor = .004;
                speechStartedAt = Date.now();
                const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'].find(type => MediaRecorder.isTypeSupported(type)) || '';
                mediaRecorder = new MediaRecorder(mediaStream, mime ? { mimeType: mime } : undefined);
                mediaRecorder.ondataavailable = event => { if (event.data?.size) chunks.push(event.data); };
                mediaRecorder.onerror = event => showRecoveryError(event.error?.message || 'Recording failed. Please try again.');
                mediaRecorder.onstop = transcribeRecording;
                mediaRecorder.start(250);
                const isInitialRecording = !started;
                started = true;
                if (isInitialRecording) introCopy.hidden = true;
                finishRecordingButton.hidden = false;
                setState('Listening…', 'Speak naturally. I will stop recording after a short pause.', 'listening');
                recordingFrame = requestAnimationFrame(analyzeAudio);
            } catch (error) {
                stopTracks(); stopAudioAnalysis();
                showRecoveryError(error.message || String(error));
            }
        }
        function showRecoveryError(message) {
            busy = false;
            errorBox.textContent = message;
            errorBox.hidden = false;
            retryButton.hidden = false;
            setState('Ready when you are', 'Tap the microphone to try again.', 'idle');
        }
        async function transcribeRecording() {
            stopTracks();
            if (restarting) return;
            if (!speechDetected) {
                if (graceExpired && turns.length) { busy = false; await requestInterview(true); return; }
                showRecoveryError('I did not hear clear speech. Please move closer to the microphone and try again.');
                return;
            }
            const mime = mediaRecorder?.mimeType || 'audio/webm';
            const extension = mime.includes('mp4') ? 'mp4' : mime.includes('ogg') ? 'ogg' : 'webm';
            const blob = new Blob(chunks, { type: mime });
            if (!blob.size) { showRecoveryError('No audio was captured. Please try again.'); return; }
            beginClock();
            const formData = new FormData();
            formData.append('audio', blob, `recording.${extension}`);
            const selectedLanguage = document.getElementById('language').value;
            formData.append('language', selectedLanguage);
            formData.append('interviewId', interviewId);
            busy = true;
            setState('Transcribing…', 'Converting your speech to text.', 'transcribing');
            clearTimeout(transcriptionSlowTimer);
            transcriptionSlowTimer = setTimeout(() => {
                if (busy && !finished) statusEl.textContent = 'Whisper is still processing this recording. Please keep this page open; longer recordings can take a little time.';
            }, 18000);
            try {
                const response = await fetch(endpoints.transcribe, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }, body: formData, signal: interviewRequests.signal });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || data.detail || 'Transcription request failed.');
                clearTimeout(transcriptionSlowTimer);
                const recognized = data.text?.trim();
                if (!recognized) throw new Error('No speech was recognized. Please try speaking closer to the microphone.');
                const languageHint = ['auto', 'en', 'ms', 'zh'].includes(data.language) ? data.language : 'auto';
                turns.push({ role: 'patient', text: recognized, language: languageHint });
                renderTranscript();
                setState('AI is thinking…', 'Reviewing your answer and preparing the next step.', 'thinking');
                busy = false;
                await requestInterview(deadlineReached);
            } catch (error) {
                clearTimeout(transcriptionSlowTimer);
                showRecoveryError(error.message || String(error));
            }
        }
        async function requestInterview(finalize) {
            if (restarting || busy || !turns.some(turn => turn.role === 'patient')) return;
            busy = true;
            retryButton.hidden = true;
            errorBox.hidden = true;
            const requestController = new AbortController();
            const cancelRequest = () => requestController.abort();
            interviewRequests.signal.addEventListener('abort', cancelRequest, { once: true });
            const requestTimeout = setTimeout(cancelRequest, 35000);
            setState(finalize ? 'Preparing your consultation…' : 'AI is thinking…', finalize ? 'Preparing your consultation record and department assignment.' : 'Reviewing your answer and preparing the next question.', 'thinking');
            try {
                const response = await fetch(endpoints.interview, {
                    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ interviewId, turns, finalize }),
                    signal: requestController.signal
                });
                const data = await response.json();
                clearTimeout(requestTimeout);
                if (!response.ok) throw new Error(data.message || 'The interview request failed.');
                if (data.action === 'ask' && !data.finalize) {
                    turns.push({ role: 'assistant', text: data.question });
                    renderTranscript();
                    introTitle.textContent = data.question;
                    introCopy.hidden = false;
                    document.getElementById('voice-kicker').hidden = true;
                    document.getElementById('voice-instructions').hidden = true;
                    busy = false;
                    if (deadlineReached) {
                        if (graceExpired) { await requestInterview(true); return; }
                        showGraceMessage();
                    } else {
                        setState(textFallback.hidden ? 'Listening for your answer…' : 'Type your answer below',
                            textFallback.hidden ? 'The microphone will start automatically.' : 'Review your answer, then select Send reply.', 'idle');
                    }
                    autoStartTimer = setTimeout(() => startRecording(), 700);
                    return;
                }
                busy = false;
                await submitAutomatically(data);
            } catch (error) {
                busy = false;
                if (restarting) return;
                if (deadlineReached && !finalize && !restarting) {
                    await requestInterview(true);
                    return;
                }
                showRecoveryError(error.name === 'AbortError'
                    ? 'The response took too long. Your answers are preserved. Select Retry this step to continue.'
                    : error.message || String(error));
                stateTitle.textContent = 'We could not continue';
                statusEl.textContent = 'Your answers are saved on this page. Retry the AI step or use the keyboard option.';
                retryButton.textContent = 'Retry this step';
                retryButton.hidden = false;
                retryButton.onclick = () => requestInterview(deadlineReached);
            } finally {
                clearTimeout(requestTimeout);
                interviewRequests.signal.removeEventListener('abort', cancelRequest);
            }
        }
        async function submitAutomatically(data) {
            if (restarting || savingTicket) return;
            latestFinal = data;
            finished = true;
            clearTimeout(deadlineTimer); clearTimeout(graceTimer); clearInterval(countdownTimer); clearTimeout(autoStartTimer);
            introCopy.hidden = true;
            document.getElementById('department-name').textContent = data.department || 'General Outpatient';
            departmentCard.hidden = false;
            if (data.action === 'urgent' && data.department_available === false) {
                document.getElementById('ticket-progress').textContent = data.urgent_message;
                setState('Emergency assessment', 'Please contact emergency staff now.', 'done');
                timerEl.textContent = '';
                micButton.disabled = true;
                return;
            }
            setState('Consultation complete', 'Your department has been selected. Saving your queue ticket now…', 'thinking');
            timerEl.textContent = '';
            savingTicket = true;
            restartButton.disabled = true;
            restartButton.textContent = 'Saving ticket…';
            try {
                const response = await fetch(endpoints.submit, {
                    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ interviewId })
                });
                if (response.status === 429) {
                    const error = new Error('The server is receiving too many requests. Please wait before retrying.');
                    error.retryAfter = Math.max(1, Number(response.headers.get('Retry-After')) || 60);
                    throw error;
                }
                const ticket = await response.json();
                if (!response.ok) throw new Error(ticket.message || 'Could not save the queue record.');
                document.getElementById('ticket-progress').textContent = `Ticket ${ticket.ticketNumber} is ready. Opening the ticket page…`;
                setState('Ticket ready', 'Opening your ticket for printing.', 'done');
                window.location.assign(ticket.ticketUrl);
            } catch (error) {
                savingTicket = false;
                restartButton.disabled = false;
                restartButton.textContent = 'Start over';
                errorBox.textContent = `${error.message || String(error)} You can retry saving your ticket.`;
                errorBox.hidden = false;
                const retrySave = document.createElement('button');
                retrySave.type = 'button';
                retrySave.className = 'ml-2 rounded-lg bg-rose-700 px-3 py-1.5 font-semibold text-white';
                retrySave.textContent = 'Retry save';
                retrySave.onclick = () => submitAutomatically(latestFinal);
                errorBox.appendChild(retrySave);
                if (error.retryAfter) {
                    const retryAt = Date.now() + error.retryAfter * 1000;
                    const updateRetry = () => {
                        const seconds = Math.max(0, Math.ceil((retryAt - Date.now()) / 1000));
                        retrySave.disabled = seconds > 0;
                        retrySave.textContent = seconds ? `Retry in ${seconds}s` : 'Retry save';
                        return seconds;
                    };
                    updateRetry();
                    const retryTimer = setInterval(() => {
                        if (!updateRetry() || !retrySave.isConnected) clearInterval(retryTimer);
                    }, 1000);
                }
                document.getElementById('ticket-progress').textContent = 'Ticket not confirmed yet. Please retry; no ticket page was opened.';
                setState('Ticket save needs retry', 'Your consultation is ready, but the queue ticket was not confirmed.', 'idle');
                finished = true;
                micButton.disabled = true;
            }
        }
        async function onGraceDeadline() {
            graceExpired = true;
            if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                stopRecording('limit');
                return;
            }
            if (!busy && turns.length) await requestInterview(true);
        }
        async function onDeadline() {
            deadlineReached = true;
            clearInterval(countdownTimer);
            if (graceDurationMs === 0) {
                await onGraceDeadline();
                return;
            }
            graceTimer = setTimeout(onGraceDeadline, graceDurationMs);
            if (!busy && turns.length && turns.at(-1)?.role === 'patient') await requestInterview(true);
            else if (!busy && !turns.length) showRecoveryError('The interview time ended before a concern was recorded. Please start again.');
            else if (!busy) showGraceMessage();
        }

        function showGraceMessage() {
            const remaining = Math.max(0, Math.ceil((interviewStartedAt + interviewDurationMs + graceDurationMs - Date.now()) / 1000));
            setState('Please answer this last question', `The interview time is up. You have up to ${remaining} seconds for this final answer.`, 'idle');
        }

        micButton.addEventListener('click', () => {
            textFallback.hidden = true;
            document.getElementById('text-toggle').textContent = 'Use keyboard instead';
            startRecording();
        });
        finishRecordingButton.addEventListener('click', () => stopRecording('manual'));
        retryButton.onclick = () => startRecording();
        document.getElementById('text-toggle').addEventListener('click', () => {
            textFallback.hidden = !textFallback.hidden;
            document.getElementById('text-toggle').textContent = textFallback.hidden ? 'Use keyboard instead' : 'Hide keyboard input';
            if (!textFallback.hidden) {
                clearTimeout(autoStartTimer);
                if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                    mediaRecorder.onstop = null;
                    mediaRecorder.stop();
                }
                stopAudioAnalysis();
                stopTracks();
                if (!busy && !finished) setState('Type your answer below', 'Review your answer, then select Send reply.', 'idle');
                textReply.focus();
            }
        });
        sendTextButton.addEventListener('click', async () => {
            const text = textReply.value.trim();
            if (!text || busy || finished || graceExpired) return;
            clearTimeout(autoStartTimer);
            beginClock(); started = true; textReply.value = '';
            turns.push({ role: 'patient', text, language: document.getElementById('language').value });
            renderTranscript();
            setState('AI is thinking…', 'Reviewing your answer and preparing the next step.', 'thinking');
            await requestInterview(deadlineReached);
        });
        restartButton.addEventListener('click', () => {
            if (restarting || savingTicket) return;
            restarting = true;
            restartButton.disabled = true;
            restartButton.textContent = 'Restarting…';
            clearTimeout(deadlineTimer); clearTimeout(graceTimer); clearInterval(countdownTimer); clearTimeout(autoStartTimer);
            interviewRequests.abort();
            stopAudioAnalysis(); stopTracks(); window.location.reload();
        });
        window.addEventListener('beforeunload', () => { clearTimeout(autoStartTimer); stopAudioAnalysis(); stopTracks(); });
    </script>
</body>
</html>
