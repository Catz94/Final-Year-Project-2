<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patient Registration with On-screen Keyboard - Smart Hospital</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <style>
        body { font-family: Inter, sans-serif; }
        .material-symbols-outlined { font-family: 'Material Symbols Outlined'; }
        .keyboard-key { min-height: 36px; height: 38px; touch-action: manipulation; user-select: none; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <header class="flex items-center gap-3 border-b border-slate-200 bg-white px-6 py-4 shadow-sm">
        <span class="material-symbols-outlined text-3xl text-blue-700">local_hospital</span>
        <h1 class="text-xl font-bold text-blue-800">Smart Hospital</h1>
    </header>

    <main class="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <div class="mb-6">
            <h2 class="text-3xl font-bold">Complete your details</h2>
            <p class="mt-2 text-slate-600">No existing record found. Please complete the form to continue.</p>
            @if ($icProfile)
                <p class="mt-3 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900">Details read from your MyKad are filled in and locked. Please provide your phone number; email is optional.</p>
            @endif
            <p class="mt-3 rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-900">
                IC number verified: <span class="font-semibold">{{ str_repeat('•', 6) }}-••-{{ substr($icNumber, -4) }}</span>
                <a href="{{ route('patient.registration') }}" class="ml-3 font-semibold text-blue-700 underline">View standard form</a>
            </p>
        </div>

        @if ($errors->any())
            <div class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
                <p class="mb-1 font-semibold">Please review the following:</p>
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('patient.register') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" id="registration-form">
            @csrf

            <div>
                <label for="fullName" class="mb-1 block text-sm font-semibold">Full name</label>
                <input id="fullName" name="fullName" value="{{ old('fullName', $icProfile['fullName'] ?? '') }}" required maxlength="100" autocomplete="name" @readonly($icProfile) class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600 read-only:bg-slate-100" placeholder="As shown on your identity card">
                @error('fullName') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="dateOfBirthDisplay" class="mb-1 block text-sm font-semibold">Date of birth (DD/MM/YYYY)</label>
                    <input id="dateOfBirthDisplay" type="text" value="{{ old('dateOfBirth', $icProfile['dateOfBirth'] ?? '') }}" required inputmode="numeric" autocomplete="bday" maxlength="10" placeholder="dd/mm/yyyy" aria-describedby="dateOfBirth-help" @readonly($icProfile) class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600 read-only:bg-slate-100">
                    <input id="dateOfBirth" name="dateOfBirth" type="hidden" value="{{ old('dateOfBirth', $icProfile['dateOfBirth'] ?? '') }}">
                    <p id="dateOfBirth-help" class="mt-1 text-xs text-slate-500">Use DD/MM/YYYY. Must match the date encoded in the IC number.</p>
                    @error('dateOfBirth') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="gender" class="mb-1 block text-sm font-semibold">Gender</label>
                    <select id="gender" name="gender" required @disabled($icProfile) class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600 disabled:bg-slate-100">
                        <option value="">Select</option>
                        @foreach (['Male', 'Female'] as $genderOption)
                            <option value="{{ $genderOption }}" @selected(old('gender', $icProfile['gender'] ?? '') === $genderOption)>{{ $genderOption }}</option>
                        @endforeach
                    </select>
                    @error('gender') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="address" class="mb-1 block text-sm font-semibold">Address</label>
                <textarea id="address" name="address" rows="3" required maxlength="5000" autocomplete="street-address" @readonly($icProfile) class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600 read-only:bg-slate-100" placeholder="Your current address">{{ old('address', $icProfile['address'] ?? '') }}</textarea>
                @error('address') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="phoneNo" class="mb-1 block text-sm font-semibold">Phone number</label>
                    <input id="phoneNo" name="phoneNo" type="tel" value="{{ old('phoneNo') }}" required maxlength="20" autocomplete="tel" class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600" placeholder="e.g. 012-345 6789">
                    @error('phoneNo') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="email" class="mb-1 block text-sm font-semibold">Email address (optional)</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="100" autocomplete="email" class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600" placeholder="Optional">
                    @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-between">
                <a href="{{ route('patient-ui') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-slate-300 px-5 font-semibold text-slate-700 hover:bg-slate-50">Back to IC entry</a>
                <button type="submit" class="min-h-12 rounded-lg bg-blue-700 px-6 font-semibold text-white hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">Save details and continue</button>
            </div>
        </form>

        <section class="mt-5 flex flex-col rounded-2xl border border-slate-300 bg-slate-200 p-2 shadow-inner sm:p-3" aria-label="On-screen keyboard">
            <div class="mb-2 flex shrink-0 items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-slate-800">On-screen keyboard</h3>
                    <p class="text-xs text-slate-600" id="keyboard-status" aria-live="polite">Select a text field to start typing.</p>
                </div>
                <button type="button" id="keyboard-toggle" class="rounded-lg border border-slate-400 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Hide</button>
            </div>
            <div id="keyboard-keys" class="flex flex-col gap-1 sm:gap-2">
                <div class="grid grid-cols-10 gap-1 sm:gap-2">
                    @foreach (str_split('1234567890') as $key)
                        <button type="button" class="keyboard-key rounded-md border border-slate-300 bg-white font-medium shadow-sm" data-key="{{ $key }}">{{ $key }}</button>
                    @endforeach
                </div>
                <div class="grid grid-cols-10 gap-1 sm:gap-2">
                    @foreach (str_split('qwertyuiop') as $key)
                        <button type="button" class="keyboard-key rounded-md border border-slate-300 bg-white font-medium shadow-sm" data-key="{{ $key }}">{{ $key }}</button>
                    @endforeach
                </div>
                <div class="grid grid-cols-9 gap-1 sm:gap-2">
                    @foreach (str_split('asdfghjkl') as $key)
                        <button type="button" class="keyboard-key rounded-md border border-slate-300 bg-white font-medium shadow-sm" data-key="{{ $key }}">{{ $key }}</button>
                    @endforeach
                </div>
                <div class="grid grid-cols-10 gap-1 sm:gap-2">
                    <button type="button" class="keyboard-key col-span-2 rounded-md border border-slate-300 bg-white px-1 text-xs font-semibold shadow-sm sm:text-sm" data-action="shift">⇧ Shift</button>
                    @foreach (str_split('zxcvbnm') as $key)
                        <button type="button" class="keyboard-key rounded-md border border-slate-300 bg-white font-medium shadow-sm" data-key="{{ $key }}">{{ $key }}</button>
                    @endforeach
                    <button type="button" class="keyboard-key col-span-1 rounded-md border border-red-300 bg-red-50 px-1 text-xs font-semibold text-red-800 shadow-sm sm:text-sm" data-action="backspace" aria-label="Backspace">⌫</button>
                </div>
                <div class="grid grid-cols-12 gap-1 sm:gap-2">
                    <button type="button" class="keyboard-key col-span-2 rounded-md border border-slate-300 bg-white font-semibold shadow-sm" data-key="@">@</button>
                    <button type="button" class="keyboard-key col-span-2 rounded-md border border-slate-300 bg-white font-semibold shadow-sm" data-key=".">.</button>
                    <button type="button" class="keyboard-key col-span-5 rounded-md border border-slate-300 bg-white text-sm font-semibold shadow-sm" data-key=" ">Space</button>
                    <button type="button" class="keyboard-key col-span-3 rounded-md border border-slate-300 bg-white px-1 text-xs font-semibold shadow-sm sm:text-sm" data-action="clear">Clear field</button>
                </div>
            </div>
        </section>
    </main>
    <script>
        const keyboardContainer = document.getElementById('keyboard-keys');
        const keyboardToggle = document.getElementById('keyboard-toggle');
        const keyboardStatus = document.getElementById('keyboard-status');
        let activeTextField = null;
        let shiftEnabled = false;

        document.querySelectorAll('#registration-form input:not([type="hidden"]):not([readonly]), #registration-form textarea:not([readonly])').forEach((field) => {
            field.addEventListener('focus', () => {
                activeTextField = field;
                keyboardStatus.textContent = `Typing in ${field.labels?.[0]?.textContent || 'selected field'}.`;
            });
        });

        keyboardContainer.addEventListener('mousedown', (event) => event.preventDefault());
        keyboardContainer.addEventListener('click', (event) => {
            const keyButton = event.target.closest('button[data-key], button[data-action]');
            if (!keyButton) return;
            if (!activeTextField) {
                keyboardStatus.textContent = 'Tap a text field first, then use these keys.';
                return;
            }

            activeTextField.focus();
            const start = activeTextField.selectionStart ?? activeTextField.value.length;
            const end = activeTextField.selectionEnd ?? start;
            const action = keyButton.dataset.action;
            if (action === 'clear') {
                activeTextField.value = '';
                activeTextField.dispatchEvent(new Event('input', { bubbles: true }));
                return;
            }
            if (action === 'backspace') {
                const deleteStart = start === end ? Math.max(0, start - 1) : start;
                activeTextField.setRangeText('', deleteStart, end, 'end');
            } else if (action === 'shift') {
                shiftEnabled = !shiftEnabled;
                keyboardContainer.querySelectorAll('[data-key]').forEach((button) => {
                    if (/^[a-z]$/.test(button.dataset.key)) button.textContent = shiftEnabled ? button.dataset.key.toUpperCase() : button.dataset.key;
                });
                return;
            } else {
                const enteredText = keyButton.dataset.key;
                const textToInsert = shiftEnabled && /^[a-z]$/.test(enteredText) ? enteredText.toUpperCase() : enteredText;
                activeTextField.setRangeText(textToInsert, start, end, 'end');
                if (shiftEnabled && /^[a-z]$/.test(enteredText)) {
                    shiftEnabled = false;
                    keyboardContainer.querySelectorAll('[data-key]').forEach((button) => {
                        if (/^[A-Z]$/.test(button.textContent)) button.textContent = button.textContent.toLowerCase();
                    });
                }
            }
            activeTextField.dispatchEvent(new Event('input', { bubbles: true }));
        });

        keyboardToggle.addEventListener('click', () => {
            const isHidden = keyboardContainer.classList.toggle('hidden');
            keyboardToggle.textContent = isHidden ? 'Show' : 'Hide';
        });

        (() => {
            const display = document.getElementById('dateOfBirthDisplay');
            const submitted = document.getElementById('dateOfBirth');
            if (!display || !submitted) return;
            if (/^\d{4}-\d{2}-\d{2}$/.test(display.value)) display.value = display.value.split('-').reverse().join('/');

            function syncDate() {
                const digits = display.value.replace(/\D/g, '').slice(0, 8);
                const day = digits.slice(0, 2);
                const month = digits.slice(2, 4);
                const year = digits.slice(4, 8);
                display.value = day + (digits.length > 2 ? '/' + month : '') + (digits.length > 4 ? '/' + year : '');
                submitted.value = '';
                display.setCustomValidity('');
                if (digits.length === 0) return;
                if (digits.length !== 8) {
                    display.setCustomValidity('Enter the date as DD/MM/YYYY.');
                    return;
                }
                const dayNumber = Number(day);
                const monthNumber = Number(month);
                const yearNumber = Number(year);
                const date = new Date(yearNumber, monthNumber - 1, dayNumber);
                const today = new Date();
                today.setHours(23, 59, 59, 999);
                if (yearNumber < 1900 || date.getFullYear() !== yearNumber || date.getMonth() !== monthNumber - 1 || date.getDate() !== dayNumber || date > today) {
                    display.setCustomValidity('Enter a valid date that is not in the future.');
                    return;
                }
                submitted.value = `${year.padStart(4, '0')}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`;
            }

            display.addEventListener('input', syncDate);
            document.getElementById('registration-form')?.addEventListener('submit', syncDate);
            syncDate();
        })();
    </script>
</body>
</html>
