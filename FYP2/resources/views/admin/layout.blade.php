<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin Portal') | SmartHealth Hospital</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <style>
        body { font-family: Inter, sans-serif; background-color: #f9f9ff; }
        .material-symbols-outlined { font-family: 'Material Symbols Outlined'; font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
    </style>
</head>
<body class="min-h-screen text-[#111c2d]">
    @php($navigation = [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'dashboard'],
        ['label' => 'Patient Logs', 'route' => 'admin.patient-logs', 'icon' => 'assignment'],
        ['label' => 'Staff Management', 'route' => 'admin.staff', 'icon' => 'group'],
        ['label' => 'Analytics', 'route' => 'admin.analytics', 'icon' => 'analytics'],
        ['label' => 'Settings', 'route' => 'admin.settings', 'icon' => 'settings'],
    ])

    <aside class="fixed inset-y-0 left-0 z-20 hidden w-64 flex-col border-r border-[#c3c5d7] bg-[#f0f3ff] shadow-sm md:flex">
        <div class="border-b border-[#c3c5d7] px-6 py-6">
            <p class="text-lg font-bold text-[#111c2d]">Admin Portal</p>
            <p class="mt-1 text-xs uppercase tracking-widest text-[#434654]">System Control</p>
        </div>
        <nav class="flex-1 space-y-2 p-4" aria-label="Admin navigation">
            @foreach ($navigation as $item)
                @php($isActive = request()->routeIs($item['route'] . '*'))
                <a href="{{ route($item['route']) }}" @if ($isActive) aria-current="page" @endif class="flex items-center gap-3 rounded-lg px-4 py-2.5 text-sm font-bold transition-colors {{ $isActive ? 'bg-[#1a56db] text-[#d4dcff]' : 'text-[#434654] hover:bg-[#d8e3fb] hover:text-[#111c2d]' }}">
                    <span class="material-symbols-outlined text-xl">{{ $item['icon'] }}</span>
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>
        <div class="border-t border-[#c3c5d7] p-4">
            <div class="flex items-center gap-3 px-2">
                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-[#1a56db] text-white">
                    <span class="material-symbols-outlined" aria-hidden="true">admin_panel_settings</span>
                </div>
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold">{{ session('user_name', 'Administrator') }}</p>
                    <p class="text-xs text-[#434654]">Administrator</p>
                </div>
            </div>
        </div>
    </aside>

    <div class="flex min-h-screen flex-col md:ml-64">
        <header class="sticky top-0 z-10 border-b border-[#c3c5d7] bg-white/95 px-4 py-3 backdrop-blur sm:px-6">
            <div class="flex items-center justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-bold text-[#111c2d]">@yield('page-heading', 'Admin Portal')</h1>
                    <p class="text-xs text-[#434654]">{{ session('user_name', 'Administrator') }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-3">
                    @yield('header-tools')
                    <div class="flex h-10 w-10 items-center justify-center rounded-full border-2 border-[#1a56db] bg-[#dbe1ff] text-[#003fb1]" title="Administrator account">
                        <span class="material-symbols-outlined" aria-hidden="true">admin_panel_settings</span>
                    </div>
                    <a href="{{ route('admin.logout') }}" class="rounded-lg border border-[#c3c5d7] px-3 py-2 text-xs font-bold text-[#434654] transition-colors hover:bg-[#f0f3ff]">Log Out</a>
                </div>
            </div>
            <nav class="mt-3 flex gap-2 overflow-x-auto pb-1 md:hidden" aria-label="Admin navigation">
                @foreach ($navigation as $item)
                    @php($isActive = request()->routeIs($item['route'] . '*'))
                    <a href="{{ route($item['route']) }}" @if ($isActive) aria-current="page" @endif class="flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-bold transition-colors {{ $isActive ? 'bg-[#1a56db] text-[#d4dcff]' : 'bg-[#f0f3ff] text-[#434654]' }}">
                        <span class="material-symbols-outlined text-base">{{ $item['icon'] }}</span>{{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </header>

        <main class="mx-auto w-full max-w-[1600px] flex-1 p-4 sm:p-6 lg:p-8">
            @if (session('status'))
                <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</div>
            @endif
            @yield('content')
        </main>

        <footer class="border-t border-[#c3c5d7] bg-[#f0f3ff] px-4 py-4 text-xs text-[#434654] sm:px-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span>© {{ now()->year }} SmartHealth Hospital System</span>
                <span class="font-semibold">Admin Portal</span>
            </div>
        </footer>
    </div>
</body>
</html>
