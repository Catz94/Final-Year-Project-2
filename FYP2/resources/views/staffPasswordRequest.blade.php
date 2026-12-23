<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset staff password | SmartHealth</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <style>body { font-family: Inter, sans-serif; }</style>
</head>
<body class="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-10 text-slate-900">
    <main class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-lg sm:p-8">
        <div class="mb-6 flex h-14 w-14 items-center justify-center rounded-xl bg-blue-700 text-white"><span class="material-symbols-outlined text-3xl">lock_reset</span></div>
        <h1 class="text-2xl font-bold">Reset your password</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">Enter the email registered to your staff account. We will send a one-time reset link that expires after 60 minutes.</p>

        @if (session('status'))
            <div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('staff.password.email') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="role" class="mb-1 block text-sm font-semibold">Account type</label>
                <select id="role" name="role" required class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600">
                    <option value="doctor" @selected(old('role', $role) === 'doctor')>Doctor</option>
                    <option value="admin" @selected(old('role', $role) === 'admin')>Admin</option>
                </select>
            </div>
            <div>
                <label for="email" class="mb-1 block text-sm font-semibold">Staff email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="100" autocomplete="email" class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600" placeholder="name@hospital.com">
            </div>
            <button type="submit" class="w-full rounded-lg bg-blue-700 px-5 py-3 text-sm font-bold text-white hover:bg-blue-800">Send reset link</button>
        </form>

        <p class="mt-5 rounded-lg bg-amber-50 p-3 text-xs leading-5 text-amber-900">Local setup note: this project currently uses <code>MAIL_MAILER=log</code>. For testing, the reset email is written to <code>storage/logs/laravel.log</code>. Configure SMTP in <code>.env</code> to deliver it to an inbox.</p>
        <a href="{{ route('staff-login') }}" class="mt-6 inline-flex items-center gap-1 text-sm font-semibold text-blue-700 hover:underline"><span class="material-symbols-outlined text-lg">arrow_back</span>Back to staff login</a>
    </main>
</body>
</html>
