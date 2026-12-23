<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a new password | SmartHealth</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <style>body { font-family: Inter, sans-serif; }</style>
</head>
<body class="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-10 text-slate-900">
    <main class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-lg sm:p-8">
        <div class="mb-6 flex h-14 w-14 items-center justify-center rounded-xl bg-blue-700 text-white"><span class="material-symbols-outlined text-3xl">password</span></div>
        <h1 class="text-2xl font-bold">Choose a new password</h1>
        <p class="mt-2 text-sm text-slate-600">Resetting the {{ $role }} account for <strong>{{ $email }}</strong>.</p>

        @if ($errors->any())
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('staff.password.reset') }}" class="mt-6 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">
            <input type="hidden" name="role" value="{{ $role }}">
            <div>
                <label for="password" class="mb-1 block text-sm font-semibold">New password</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600">
            </div>
            <div>
                <label for="password_confirmation" class="mb-1 block text-sm font-semibold">Confirm new password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="w-full rounded-lg border-slate-300 focus:border-blue-600 focus:ring-blue-600">
            </div>
            <button type="submit" class="w-full rounded-lg bg-blue-700 px-5 py-3 text-sm font-bold text-white hover:bg-blue-800">Update password</button>
        </form>
    </main>
</body>
</html>
