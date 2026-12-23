<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patient Registration - Smart Hospital</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <style>body { font-family: Inter, sans-serif; } .material-symbols-outlined { font-family: 'Material Symbols Outlined'; }</style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <header class="flex items-center gap-3 border-b border-slate-200 bg-white px-6 py-4 shadow-sm">
        <span class="material-symbols-outlined text-3xl text-blue-700">local_hospital</span>
        <h1 class="text-xl font-bold text-blue-800">Smart Hospital</h1>
    </header>

    <main class="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <div class="mb-6">
            <p class="mb-2 text-sm font-semibold uppercase tracking-wide text-blue-700">New patient</p>
            <h2 class="text-3xl font-bold">Complete your details</h2>
            <p class="mt-2 text-slate-600">We could not find an existing patient record for this IC number. Please complete the form to continue.</p>
            @if ($icProfile)
                <p class="mt-3 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900">Details read from your MyKad are filled in and locked. Please provide your phone number; email is optional.</p>
            @endif
            <p class="mt-3 rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-900">
                IC number verified: <span class="font-semibold">{{ str_repeat('•', 8) }}-••-{{ substr($icNumber, -4) }}</span>
            </p>
            <a href="{{ route('patient.registration.keyboard') }}" class="mt-3 inline-flex text-sm font-semibold text-blue-700 underline">Preview this form with an on-screen keyboard</a>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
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
    </main>
<script>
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
