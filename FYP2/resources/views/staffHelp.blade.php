<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff login help | SmartHealth</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <style>body { font-family: Inter, sans-serif; }</style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <header class="border-b border-slate-200 bg-white px-4 py-4 sm:px-8">
        <div class="mx-auto flex max-w-4xl items-center justify-between gap-3">
            <div><p class="font-bold text-blue-800">SmartHealth</p><p class="text-xs uppercase tracking-wider text-slate-500">Staff Access Help</p></div>
            <a href="{{ route('staff-login') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Back to login</a>
        </div>
    </header>
    <main class="mx-auto max-w-4xl px-4 py-8 sm:px-8 sm:py-12">
        <div class="mb-7">
            <h1 class="text-3xl font-bold">Staff login help</h1>
            <p class="mt-2 text-slate-600">Find the right account type and resolve common sign-in problems.</p>
        </div>

        <div class="space-y-4">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 text-lg font-bold"><span class="material-symbols-outlined text-blue-700">medical_services</span>Doctor login</h2>
                <ul class="mt-3 list-inside list-disc space-y-2 text-sm leading-6 text-slate-700">
                    <li>Choose <strong>Doctor Login</strong>.</li>
                    <li>Sign in with your Doctor ID or the email registered by the administrator.</li>
                    <li>New doctor accounts receive an automatically generated Doctor ID when the administrator creates the account.</li>
                </ul>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 text-lg font-bold"><span class="material-symbols-outlined text-blue-700">admin_panel_settings</span>Admin login</h2>
                <ul class="mt-3 list-inside list-disc space-y-2 text-sm leading-6 text-slate-700">
                    <li>Choose <strong>Admin Login</strong>.</li>
                    <li>Sign in with your admin workstation ID or the email registered to your account.</li>
                    <li>Admin accounts are managed by the system owner.</li>
                </ul>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 text-lg font-bold"><span class="material-symbols-outlined text-blue-700">lock_reset</span>Forgot your password?</h2>
                <p class="mt-3 text-sm leading-6 text-slate-700">Use the <strong>Forgot?</strong> link on the login page and enter the email registered to the correct account type. The one-time link expires after 60 minutes. If no email arrives, contact your system administrator to confirm the account email and mail service setup.</p>
                <a href="{{ route('staff.password.request') }}" class="mt-4 inline-flex rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Request a reset link</a>
            </section>

            <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950">
                <h2 class="font-bold">Still cannot sign in?</h2>
                <p class="mt-2">Check that you selected the right account type and that your Doctor ID, workstation ID, or registered email is correct. If the problem continues, ask the hospital system administrator to verify your account and department access.</p>
            </section>
        </div>
    </main>
</body>
</html>
