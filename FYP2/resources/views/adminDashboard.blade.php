<!DOCTYPE html><html class="light" lang="en"><head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>Admin Dashboard | SmartHealth Hospital</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
    <!-- Shared Tailwind Configuration -->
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
                "spacing": {
                        "md": "1rem",
                        "sm": "0.5rem",
                        "gutter": "24px",
                        "margin-desktop": "32px",
                        "margin-mobile": "16px",
                        "xl": "2rem",
                        "xs": "0.25rem",
                        "lg": "1.5rem",
                        "base": "4px",
                        "2xl": "3rem"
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
                },
                "fontSize": {
                        "body-lg": ["18px", {"lineHeight": "28px", "fontWeight": "400"}],
                        "headline-lg": ["32px", {"lineHeight": "40px", "fontWeight": "600"}],
                        "data-mono": ["14px", {"lineHeight": "20px", "fontWeight": "500"}],
                        "body-md": ["16px", {"lineHeight": "24px", "fontWeight": "400"}],
                        "label-caps": ["12px", {"lineHeight": "16px", "letterSpacing": "0.05em", "fontWeight": "700"}],
                        "display-kiosk": ["48px", {"lineHeight": "56px", "letterSpacing": "-0.02em", "fontWeight": "700"}],
                        "body-sm-dense": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                        "headline-lg-mobile": ["24px", {"lineHeight": "32px", "fontWeight": "600"}],
                        "headline-md": ["24px", {"lineHeight": "32px", "fontWeight": "600"}]
                }
              },
            },
          }
        </script>
    <style>
            body {
                font-family: 'Inter', sans-serif;
                background-color: #f9f9ff;
            }
            .material-symbols-outlined {
                font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            }
            .glass-panel {
                background: rgba(255, 255, 255, 0.8);
                backdrop-filter: blur(8px);
                border: 1px solid rgba(226, 232, 240, 0.8);
            }
        </style>
    </head>
    <body class="flex min-h-screen">
    <!-- SideNavBar (The Anchor) -->
    <aside class="fixed inset-y-0 left-0 z-20 hidden w-64 flex-col border-r border-outline-variant bg-surface-container-low shadow-sm md:flex">
    <div class="border-b border-outline-variant px-6 py-6">
    <p class="text-lg font-bold text-on-surface">Admin Portal</p>
    <p class="mt-1 text-xs uppercase tracking-widest text-on-surface-variant">System Control</p>
    </div>
    <nav class="flex-1 space-y-2 p-4" aria-label="Admin navigation">
    <a href="{{ route('admin.dashboard') }}" aria-current="page" class="flex items-center gap-3 rounded-lg bg-primary-container px-4 py-2.5 text-sm font-bold text-on-primary-container transition-colors">
    <span class="material-symbols-outlined text-xl">dashboard</span><span>Dashboard</span>
    </a>
    <a href="{{ route('admin.patient-logs') }}" class="flex items-center gap-3 rounded-lg px-4 py-2.5 text-sm font-bold text-on-surface-variant transition-colors hover:bg-surface-variant hover:text-on-surface">
    <span class="material-symbols-outlined text-xl">assignment</span><span>Patient Logs</span>
    </a>
    <a href="{{ route('admin.staff') }}" class="flex items-center gap-3 rounded-lg px-4 py-2.5 text-sm font-bold text-on-surface-variant transition-colors hover:bg-surface-variant hover:text-on-surface">
    <span class="material-symbols-outlined text-xl">group</span><span>Staff Management</span>
    </a>
    <a href="{{ route('admin.analytics') }}" class="flex items-center gap-3 rounded-lg px-4 py-2.5 text-sm font-bold text-on-surface-variant transition-colors hover:bg-surface-variant hover:text-on-surface">
    <span class="material-symbols-outlined text-xl">analytics</span><span>Analytics</span>
    </a>
    <a href="{{ route('admin.settings') }}" class="flex items-center gap-3 rounded-lg px-4 py-2.5 text-sm font-bold text-on-surface-variant transition-colors hover:bg-surface-variant hover:text-on-surface">
    <span class="material-symbols-outlined text-xl">settings</span><span>Settings</span>
    </a>
    </nav>
    <div class="border-t border-outline-variant p-4">
    <div class="flex items-center gap-3 px-2">
    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-white"><span class="material-symbols-outlined" aria-hidden="true">admin_panel_settings</span></div>
    <div class="min-w-0">
    <p class="truncate text-sm font-bold text-on-surface">{{ session('user_name', 'Administrator') }}</p>
    <p class="text-xs text-on-surface-variant">Administrator</p>
    </div>
    </div>
    </div>
    </aside>
    <!-- Main Content Area -->
    <main class="flex-1 md:ml-64 flex flex-col min-h-screen">
    <!-- TopAppBar (The Anchor) -->
    <header class="sticky top-0 z-10 flex justify-between items-center w-full px-gutter py-sm bg-surface-container-lowest border-b border-outline-variant">
    <div class="flex items-center gap-4 flex-1">
    <div class="relative w-full max-w-md" id="admin-search-container">
    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant">search</span>
    <input id="admin-search" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="admin-search-results" autocomplete="off" class="w-full bg-surface-container-low border border-outline-variant rounded-full py-2 pl-10 pr-4 text-body-md focus:outline-none focus:ring-2 focus:ring-primary/20 transition-all" placeholder="Search patients or doctors..." type="search">
    <div id="admin-search-results" role="listbox" class="absolute left-0 right-0 top-full z-30 mt-2 hidden max-h-96 overflow-y-auto rounded-xl border border-outline-variant bg-white py-1 shadow-xl"></div>
    </div>
    </div>
    <div class="flex items-center gap-4">
    <button class="p-2 hover:bg-surface-container-high rounded-full transition-colors relative">
    <span class="material-symbols-outlined text-secondary">notifications</span>
    <span class="absolute top-2 right-2 w-2 h-2 bg-error rounded-full"></span>
    </button>
    <div class="h-8 w-[1px] bg-outline-variant mx-2"></div>
    <div class="flex items-center gap-3">
    <div class="w-10 h-10 rounded-full border-2 border-primary-container bg-primary-fixed flex items-center justify-center text-primary" title="Administrator account">
    <span class="material-symbols-outlined" aria-hidden="true">admin_panel_settings</span>
    </div>
    <a href="{{ route('staff-login') }}" class="px-3 py-2 border border-outline-variant rounded-lg text-xs font-bold text-on-surface-variant hover:bg-surface-container transition-colors">Log Out</a>
    </div>
    </div>
    </header>
    <div class="p-gutter max-w-[1600px] mx-auto w-full space-y-gutter">
    <!-- Dashboard Title -->
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
    <div>
    <h2 class="font-headline-md text-headline-md text-on-surface">Administrative Overview</h2>
    <p class="font-body-md text-body-md text-on-surface-variant">Real-time performance metrics and patient flow tracking.</p>
    </div>
    <a href="{{ route('admin.analytics') }}" class="bg-primary text-on-primary font-label-caps text-label-caps px-4 py-2 rounded-lg hover:opacity-90 transition-all flex items-center gap-2 shadow-md"><span class="material-symbols-outlined text-[18px]">analytics</span> View Analytics</a>
    </div>
    <!-- Top Stats (Bento Grid Style) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter">
    <div class="bg-white p-lg rounded-xl border border-outline-variant shadow-sm hover:shadow-md transition-shadow">
    <div class="flex items-start justify-between mb-2">
    <span class="material-symbols-outlined text-primary p-2 bg-primary-fixed rounded-lg">person_search</span>
    </div>
    <p class="text-label-caps font-label-caps text-on-surface-variant">Total Patients</p>
    <h3 class="text-headline-md font-headline-md text-on-surface">{{ number_format($totalPatients) }}</h3>
    </div>
    <div class="bg-white p-lg rounded-xl border border-outline-variant shadow-sm hover:shadow-md transition-shadow">
    <div class="flex items-start justify-between mb-2">
    <span class="material-symbols-outlined text-tertiary p-2 bg-tertiary-fixed rounded-lg">timer</span>
    </div>
    <p class="text-label-caps font-label-caps text-on-surface-variant">Visits Today</p>
    <h3 class="text-headline-md font-headline-md text-on-surface">{{ number_format($visitsToday) }}</h3>
    </div>
    <div class="bg-white p-lg rounded-xl border border-outline-variant shadow-sm hover:shadow-md transition-shadow">
    <div class="flex items-start justify-between mb-2">
    <span class="material-symbols-outlined text-secondary p-2 bg-secondary-fixed rounded-lg">psychology</span>
    </div>
    <p class="text-label-caps font-label-caps text-on-surface-variant">Waiting Queue</p>
    <h3 class="text-headline-md font-headline-md text-on-surface">{{ number_format($waitingCount) }}</h3>
    </div>
    <div class="bg-white p-lg rounded-xl border border-outline-variant shadow-sm hover:shadow-md transition-shadow">
    <div class="flex items-start justify-between mb-2">
    <span class="material-symbols-outlined text-on-primary p-2 bg-primary-container rounded-lg">monitor_heart</span>
    </div>
    <p class="text-label-caps font-label-caps text-on-surface-variant">Awaiting Doctor Review</p>
    <h3 class="text-headline-md font-headline-md text-on-surface">{{ number_format($pendingReviews) }}</h3>
    </div>
    </div>
    <!-- Middle: Department Queue Status -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm overflow-hidden">
    <div class="px-lg py-md border-b border-outline-variant flex items-center justify-between">
    <h4 class="font-headline-md text-headline-md text-[18px]">Department Queue Status</h4>
    <span class="text-body-sm-dense text-on-surface-variant">Current database counts</span>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-left border-collapse">
    <thead class="bg-surface-container-low text-label-caps font-label-caps text-on-surface-variant">
    <tr>
    <th class="px-lg py-md">Department / Unit</th>
    
    <th class="px-lg py-md">Queue Length</th>
    <th class="px-lg py-md">Available Doctors</th>
    </tr>
    </thead>
    <tbody class="divide-y divide-outline-variant">
    @forelse ($departmentQueue as $department)
    <tr class="hover:bg-surface-container transition-colors">
    <td class="px-lg py-md font-bold text-on-surface">{{ $department->deptName }}</td>
    <td class="px-lg py-md"><span class="text-body-sm-dense">{{ number_format($department->waitingCount) }} waiting</span></td>
    <td class="px-lg py-md"><span class="text-body-sm-dense">{{ number_format($department->availableDoctors) }} available</span></td>
    </tr>
    @empty
    <tr><td colspan="3" class="px-lg py-8 text-center text-on-surface-variant">No departments are configured.</td></tr>
    @endforelse
    </tbody>
    </table>
    </div>
    </div>
    <!-- Bottom: Patient Logs Data Table -->
    <div class="bg-white rounded-xl border border-outline-variant shadow-sm overflow-hidden">
    <div class="px-lg py-md border-b border-outline-variant flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
    <div>
    <h4 class="font-headline-md text-headline-md text-[18px]">Recent Patient Logs</h4>
    <p class="text-xs text-on-surface-variant">Latest 20 queue tickets from the database</p>
    </div>
    <a href="{{ route('admin.patient-logs') }}" class="text-sm font-semibold text-primary hover:underline">Open patient logs</a>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-left border-collapse">
    <thead class="bg-surface-container-low text-label-caps font-label-caps text-on-surface-variant">
    <tr>
    <th class="px-lg py-md">Ticket</th>
    <th class="px-lg py-md">Patient Name</th>
    <th class="px-lg py-md">Department / Summary</th>
    <th class="px-lg py-md">Check-in Time</th>
    <th class="px-lg py-md">Status</th>
    </tr>
    </thead>
    <tbody class="divide-y divide-outline-variant">
    @forelse ($recentLogs as $log)
    @php
        $statusLabel = str($log->status ?? 'Unknown')->replace('_', ' ')->title();
        if ((int) ($log->isVerified ?? 0) === 1) {
            $statusLabel = 'Completed';
        } elseif (($log->status ?? '') === 'WAITING' && $log->issueTime && \Illuminate\Support\Carbon::parse($log->issueTime)->lt(now()->subHours(24))) {
            $statusLabel = 'Expired';
        }
        $complaint = $log->extractedSymptoms ?: $log->structuredNarrative;
        if (is_string($complaint) && str_starts_with(trim($complaint), '{')) {
            $decodedComplaint = json_decode($complaint, true);
            $complaint = is_array($decodedComplaint) ? implode(', ', array_filter(array_map('strval', $decodedComplaint))) : $complaint;
        }
    @endphp
    <tr class="hover:bg-surface-container transition-colors">
    <td class="px-lg py-md font-mono text-sm">{{ $log->ticketNumber ?: ('#' . $log->ticketId) }}</td>
    <td class="px-lg py-md font-medium">{{ $log->fullName }} <span class="block text-xs text-on-surface-variant">Patient #{{ $log->patientId }}</span></td>
    <td class="px-lg py-md text-on-surface-variant"><span class="font-medium text-on-surface">{{ $log->deptName ?: 'Unassigned' }}</span><span class="block max-w-sm truncate text-xs">{{ filled($complaint) ? $complaint : 'No summary recorded' }}</span></td>
    <td class="px-lg py-md text-on-surface-variant">{{ $log->issueTime ? \Illuminate\Support\Carbon::parse($log->issueTime, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') : '—' }}</td>
    <td class="px-lg py-md"><span class="px-2 py-1 rounded-full bg-surface-container-highest text-on-surface-variant text-[10px] font-bold uppercase tracking-wider">{{ $statusLabel }}</span></td>
    </tr>
    @empty
    <tr><td colspan="5" class="px-lg py-8 text-center text-on-surface-variant">No patient queue records found.</td></tr>
    @endforelse
    </tbody>
    </table>
    </div>
    <div class="px-lg py-md bg-surface-container-low text-xs text-on-surface-variant">Estimated wait times and AI accuracy are not shown because the current database does not record the required measurements.</div>
    </div>
    </div>
    <!-- Footer (The Anchor) -->
    <footer class="mt-auto w-full px-margin-desktop py-md bg-surface-container-high border-t border-outline-variant flex justify-between items-center">
    <p class="font-body-sm-dense text-body-sm-dense text-on-surface-variant opacity-70">© 2024 SmartHealth Hospital System. All rights reserved.</p>
    <div class="flex items-center gap-6">
    <a class="font-body-sm-dense text-body-sm-dense text-on-surface-variant hover:underline hover:text-primary transition-colors" href="#">Help &amp; Support</a>
    <span class="text-outline-variant">|</span>
    <span class="font-body-sm-dense text-body-sm-dense text-on-surface-variant font-bold">Version 2.4.0</span>
    </div>
    </footer>
    </main>
    <!-- Floating UI Decoration / Atmosphere -->
    <div class="fixed bottom-6 right-6 z-50 pointer-events-none">
    <div class="bg-primary/5 p-4 rounded-full border border-primary/10 blur-xl w-32 h-32 absolute -z-10 -bottom-4 -right-4"></div>
    </div>
    <script>
            document.addEventListener('DOMContentLoaded', () => {
                const searchInput = document.getElementById('admin-search');
                const resultsBox = document.getElementById('admin-search-results');
                const searchContainer = document.getElementById('admin-search-container');
                let debounceTimer;
                let activeResults = [];

                function closeResults() {
                    resultsBox.classList.add('hidden');
                    searchInput.setAttribute('aria-expanded', 'false');
                }

                function renderResults(results, emptyMessage = 'No matching patients or doctors found.') {
                    resultsBox.replaceChildren();
                    activeResults = results;
                    if (results.length === 0) {
                        const empty = document.createElement('p');
                        empty.className = 'px-4 py-3 text-sm text-on-surface-variant';
                        empty.textContent = emptyMessage;
                        resultsBox.appendChild(empty);
                    } else {
                        results.forEach((result, index) => {
                            const link = document.createElement('a');
                            link.href = result.url;
                            link.setAttribute('role', 'option');
                            link.className = 'block border-b border-outline-variant/50 px-4 py-3 last:border-0 hover:bg-surface-container-low focus:bg-surface-container-low focus:outline-none';
                            link.dataset.resultIndex = String(index);
                            const type = document.createElement('span');
                            type.className = 'mb-1 block text-[10px] font-bold uppercase tracking-wider text-primary';
                            type.textContent = result.type;
                            const label = document.createElement('span');
                            label.className = 'block text-sm font-semibold text-on-surface';
                            label.textContent = result.label;
                            const detail = document.createElement('span');
                            detail.className = 'block text-xs text-on-surface-variant';
                            detail.textContent = result.detail;
                            link.append(type, label, detail);
                            resultsBox.appendChild(link);
                        });
                    }
                    resultsBox.classList.remove('hidden');
                    searchInput.setAttribute('aria-expanded', 'true');
                }

                searchInput.addEventListener('input', () => {
                    clearTimeout(debounceTimer);
                    const query = searchInput.value.trim();
                    if (query.length < 2) {
                        activeResults = [];
                        closeResults();
                        return;
                    }
                    renderResults([], 'Searching...');
                    debounceTimer = setTimeout(async () => {
                        try {
                            const response = await fetch(`{{ route('admin.search') }}?q=${encodeURIComponent(query)}`, {
                                headers: { 'Accept': 'application/json' }
                            });
                            if (!response.ok) throw new Error('Search request failed');
                            const data = await response.json();
                            if (searchInput.value.trim() === query) renderResults(data.results || []);
                        } catch (error) {
                            if (searchInput.value.trim() === query) renderResults([], 'Search is temporarily unavailable. Please try again.');
                        }
                    }, 250);
                });

                searchInput.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' && activeResults.length > 0) {
                        event.preventDefault();
                        window.location.href = activeResults[0].url;
                    } else if (event.key === 'Escape') {
                        closeResults();
                    }
                });

                document.addEventListener('click', (event) => {
                    if (!searchContainer.contains(event.target)) closeResults();
                });

                const cards = document.querySelectorAll('.grid > div');
                cards.forEach(card => {
                    card.addEventListener('mousemove', (e) => {
                        const rect = card.getBoundingClientRect();
                        const x = e.clientX - rect.left;
                        const y = e.clientY - rect.top;
                        const centerX = rect.width / 2;
                        const centerY = rect.height / 2;
                        const rotateX = (y - centerY) / 20;
                        const rotateY = (centerX - x) / 20;
                        card.style.transform = `perspective(1000px) rotateX(${rotateX}deg) rotateY(${rotateY}deg)`;
                    });
                    card.addEventListener('mouseleave', () => {
                        card.style.transform = `none`;
                    });
                });
            });
        </script>
    
    
    </body></html>
