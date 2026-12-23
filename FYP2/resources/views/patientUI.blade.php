<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SmartHealth Hospital - Patient Verification</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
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
                }
              },
            },
          }
        </script>
    <style>
            body {
                background-color: #f9f9ff;
                font-family: 'Inter', sans-serif;
                overflow: hidden;
            }
            .numpad-key {
                transition: all 0.1s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .numpad-key:active {
                transform: scale(0.95);
                background-color: #d8e3fb;
            }
        </style>
</head>
<body class="text-on-surface flex flex-col h-screen overflow-hidden">

    <!-- TopAppBar -->
    <header class="bg-surface shadow-md w-full px-8 py-4 max-w-[1600px] mx-auto z-40 flex justify-between items-center shrink-0">
        <div class="flex items-center gap-4">
            <span class="material-symbols-outlined text-primary text-3xl" data-icon="local_hospital">local_hospital</span>
            <h1 class="text-2xl font-bold text-primary">Smart Hospital</h1>
        </div>
        <div class="flex items-center gap-4">
            <button class="flex items-center gap-2 px-5 py-2 rounded-full bg-surface-container-high text-primary font-bold border border-outline-variant hover:bg-surface-container-low transition-colors active:scale-95">
                <span class="material-symbols-outlined" data-icon="language">language</span>
                <span class="text-sm">EN/BM/ZH</span>
            </button>
        </div>
    </header>

    <!-- Main Content Canvas  -->
    <main class="flex-1 flex flex-col items-center justify-center px-6 pb-20 pt-4 overflow-y-auto w-full">
        <!-- Instructional Section -->
        <div class="text-center max-w-xl w-full mb-6">
            <h2 class="text-3xl font-bold text-on-surface mb-2">Welcome, please verify your identity</h2>
            <p class="text-base text-on-surface-variant">Enter your 12-digit Malaysian IC number to continue.</p>
        </div>

        <!-- Manual Entry Section -->
        <div class="w-full max-w-md flex flex-col gap-5">
            <!-- IC Number Input -->
            <div class="relative group">
                <label class="absolute -top-3 left-5 px-2 bg-background text-xs font-bold text-primary z-10" for="ic-input">12-Digit IC Number</label>
                <input class="w-full h-16 px-6 text-center text-2xl font-bold bg-surface-container-lowest border-2 border-outline-variant rounded-xl focus:border-primary focus:ring-0 transition-all text-on-surface tracking-[0.15em]" id="ic-input" placeholder="000000 - 00 - 0000" readonly type="text">
            </div>
            <p class="-mt-3 min-h-5 text-sm text-error" id="ic-client-error" aria-live="polite"></p>
            @if ($errors->has('icNumber'))
                <p class="-mt-3 text-sm text-error" role="alert">{{ $errors->first('icNumber') }}</p>
            @endif

            <div class="grid grid-cols-3 gap-3">
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('1')">1</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('2')">2</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('3')">3</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('4')">4</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('5')">5</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('6')">6</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('7')">7</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('8')">8</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('9')">9</button>
                <button class="numpad-key h-14 rounded-xl bg-error-container text-on-error-container flex items-center justify-center" onclick="clearLast()">
                    <span class="material-symbols-outlined" data-icon="backspace">backspace</span>
                </button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container-high text-xl font-bold text-on-surface-variant border border-outline-variant" onclick="appendNum('0')">0</button>
                <button class="numpad-key h-14 rounded-xl bg-surface-container text-on-surface-variant text-xs font-bold border border-outline-variant" onclick="clearAll()">CLEAR</button>
            </div>
        </div>
    </main>

    <div class="fixed bottom-20 left-6 z-40 flex max-w-[240px] flex-col items-center gap-1 sm:left-8" aria-live="polite">
        <button id="mykad-reader-button" type="button" class="flex h-14 w-14 flex-col items-center justify-center rounded-full border border-outline-variant bg-white text-primary shadow-lg transition hover:bg-surface-container-low" aria-label="Insert MyKad to read">
            <span class="material-symbols-outlined text-[25px]">credit_card</span>
            <span class="material-symbols-outlined -mt-2 text-base">south</span>
        </button>
        <span id="mykad-reader-status" class="rounded-full bg-white/95 px-3 py-1 text-center text-xs font-semibold text-on-surface-variant shadow">Insert MyKad</span>
    </div>
    <div id="mykad-reader-toast" class="fixed inset-0 z-[60] hidden items-center justify-center bg-primary/20 px-6 backdrop-blur-[2px]" role="alert" aria-live="assertive">
        <div class="w-full max-w-lg rounded-3xl border border-outline-variant border-t-8 border-t-primary bg-surface p-8 text-center shadow-2xl sm:p-10">
            <div class="mx-auto mb-5 flex h-20 w-20 items-center justify-center rounded-full bg-primary-fixed text-primary">
                <span class="material-symbols-outlined text-5xl">credit_card_off</span>
            </div>
            <h2 class="text-2xl font-bold text-on-surface sm:text-3xl" data-toast-title>Card not recognised</h2>
            <p class="mt-3 text-lg leading-7 text-on-surface-variant sm:text-xl" data-toast-message>Please insert your IC card</p>
        </div>
    </div>

    <!-- Compact Footer Action Bar  -->
    <footer class="fixed bottom-0 left-0 w-full bg-surface-container-high/95 backdrop-blur-md border-t border-outline-variant px-8 py-3 z-50">
        <div class="max-w-[1600px] mx-auto flex justify-between items-center">
            <div class="flex flex-col">
                <span class="text-sm text-primary font-bold">Identity Verification</span>
                <span class="text-xs text-secondary hidden sm:inline">© 2026 Smart Hospital System. Version 0.1.0</span>
            </div>
            <button class="group h-12 px-8 bg-primary-container text-on-primary-container rounded-full flex items-center gap-3 font-semibold shadow-md opacity-50 cursor-not-allowed transition-all active:scale-95 text-base" disabled id="verify-btn" type="submit" form="verify-form">
                <span>Verify Identity</span>
                <span class="material-symbols-outlined transition-transform group-hover:translate-x-1" data-icon="arrow_forward">arrow_forward</span>
            </button>
        </div>
    </footer>

    <form id="verify-form" method="POST" action="{{ route('patient.verify') }}" class="hidden">
        @csrf
        <input id="ic-value" type="hidden" name="icNumber" value="{{ old('icNumber', '') }}">
    </form>

    <script>
        const icInput = document.getElementById('ic-input');
        const icValueInput = document.getElementById('ic-value');
        const verifyBtn = document.getElementById('verify-btn');
        const icClientError = document.getElementById('ic-client-error');
        const readerStatus = document.getElementById('mykad-reader-status');
        const readerToast = document.getElementById('mykad-reader-toast');
        const readerButton = document.getElementById('mykad-reader-button');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const readerBaseUrl = 'http://127.0.0.1:5102';
        let rawValue = String(@json(old('icNumber', ''))).replace(/[^0-9]/g, '').slice(0, 12);
        let lastScanId = null;
        let toastTimeout = null;
        let submittingScan = false;

        function showReaderToast(message, title = 'Card not recognised') {
            readerToast.querySelector('[data-toast-title]').textContent = title;
            const messageElement = readerToast.querySelector('[data-toast-message]');
            messageElement.textContent = message;
            readerToast.classList.remove('hidden');
            readerToast.classList.add('flex');
            clearTimeout(toastTimeout);
            toastTimeout = setTimeout(() => {
                readerToast.classList.add('hidden');
                readerToast.classList.remove('flex');
            }, 3000);
        }

        async function submitScannedProfile(scanId) {
            if (submittingScan || scanId === lastScanId) return;
            lastScanId = scanId;
            try {
                const resultResponse = await fetch(`${readerBaseUrl}/result?id=${encodeURIComponent(scanId)}`, { cache: 'no-store' });
                if (!resultResponse.ok) throw new Error('No scan result');
                const result = await resultResponse.json();
                if (result.status !== 'success' || !result.profile) {
                    showReaderToast('Please insert your IC card');
                    readerStatus.textContent = 'IC card not recognised';
                    return;
                }

                submittingScan = true;
                readerStatus.textContent = 'IC recognised — checking registration…';
                const response = await fetch(@json(route('patient.scan-result')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(result.profile),
                });
                const destination = await response.json();
                if (!response.ok || !destination.success || !destination.redirect) {
                    throw new Error(destination.message || 'The scanned information could not be verified.');
                }
                window.location.assign(destination.redirect);
            } catch (error) {
                submittingScan = false;
                readerStatus.textContent = 'Reader needs attention';
                showReaderToast(error.message || 'Unable to read the card. Please try again.', 'Reader needs attention');
            }
        }

        async function pollCardReader() {
            try {
                const response = await fetch(`${readerBaseUrl}/status`, { cache: 'no-store' });
                if (!response.ok) throw new Error('Reader service unavailable');
                const state = await response.json();
                if (!state.readerReady) {
                    readerStatus.textContent = 'Reader not detected';
                } else if (state.scanning) {
                    readerStatus.textContent = 'Reading IC card…';
                } else if (state.latestScanId && state.latestScanId !== lastScanId) {
                    readerStatus.textContent = 'Checking IC card…';
                    await submitScannedProfile(state.latestScanId);
                } else {
                    readerStatus.textContent = state.cardPresent ? 'Card detected' : 'Insert MyKad';
                }
            } catch {
                readerStatus.textContent = 'Reader service offline';
            }
        }

        readerButton.addEventListener('click', () => {
            readerStatus.textContent = 'Waiting for MyKad…';
        });
        pollCardReader();
        setInterval(pollCardReader, 900);

        function isPlausibleMalaysiaIc(value) {
            if (!/^\d{12}$/.test(value)) return false;

            const yearPart = Number(value.slice(0, 2));
            const month = Number(value.slice(2, 4));
            const day = Number(value.slice(4, 6));
            const hasValidDate = [1900 + yearPart, 2000 + yearPart].some(year => {
                const date = new Date(year, month - 1, day);
                return date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day;
            });
            if (!hasValidDate) return false;

            const placeCode = value.slice(6, 8);
            const stateCodes = new Set([
                '01','02','03','04','05','06','07','08','09','10','11','12','13','14','15','16',
                '21','22','23','24','25','26','27','28','29','30','31','32','33','34','35','36',
                '37','38','39','40','41','42','43','44','45','46','47','48','49','50','51','52',
                '53','54','55','56','57','58','59','82'
            ]);
            const numericPlaceCode = Number(placeCode);
            return stateCodes.has(placeCode) || (numericPlaceCode >= 60 && numericPlaceCode <= 99);
        }

        function updateDisplay() {
            let formatted = rawValue;
            if (rawValue.length > 6) {
                formatted = rawValue.slice(0, 6) + " - " + rawValue.slice(6);
            }
            if (rawValue.length > 8) {
                formatted = rawValue.slice(0, 6) + " - " + rawValue.slice(6, 8) + " - " + rawValue.slice(8);
            }
            icInput.value = formatted;
            icValueInput.value = rawValue;

            const isValid = isPlausibleMalaysiaIc(rawValue);
            verifyBtn.disabled = !isValid;
            icClientError.textContent = rawValue.length === 12 && !isValid
                ? 'Check the date and place code in this IC number.'
                : '';

            if (isValid) {
                verifyBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                verifyBtn.classList.add('bg-primary', 'text-white');
            } else {
                verifyBtn.classList.add('opacity-50', 'cursor-not-allowed');
                verifyBtn.classList.remove('bg-primary', 'text-white');
            }
        }

        function appendNum(num) {
            if (rawValue.length < 12) {
                rawValue += num;
                updateDisplay();
            }
        }

        function clearLast() {
            rawValue = rawValue.slice(0, -1);
            updateDisplay();
        }

        function clearAll() {
            rawValue = "";
            updateDisplay();
        }

        document.getElementById('verify-form').addEventListener('submit', () => {
            verifyBtn.disabled = true;
            verifyBtn.innerHTML = '<span class="material-symbols-outlined animate-spin">sync</span><span>Verifying...</span>';
        });

        updateDisplay();
    </script>
</body>
</html>
