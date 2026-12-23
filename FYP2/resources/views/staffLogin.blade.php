<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SmartHealth Hospital - Staff Portal Login</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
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
            .clinical-glass {
                background: rgba(255, 255, 255, 0.85);
                backdrop-filter: blur(12px);
                border: 1px solid rgba(226, 232, 240, 0.8);
            }
            .shadow-clinical {
                box-shadow: 0px 4px 20px rgba(30, 41, 59, 0.05);
            }
        </style>
</head>
<body class="bg-background text-on-background min-h-screen flex flex-col">
    <!-- Subtle Background Ambient Effect -->
    <div class="fixed inset-0 pointer-events-none z-0 overflow-hidden">
        <div class="absolute -top-[10%] -left-[10%] w-[40%] h-[40%] bg-primary/5 rounded-full blur-[120px]"></div>
        <div class="absolute -bottom-[10%] -right-[10%] w-[30%] h-[30%] bg-secondary/5 rounded-full blur-[100px]"></div>
    </div>

    <!-- Main Content Canvas -->
    <main class="flex-grow flex items-center justify-center p-gutter relative z-10">
        <!-- Login Container -->
        <div class="w-full max-w-[480px] space-y-lg">
            <!-- Logo Section -->
            <div class="flex flex-col items-center mb-xl">
                <div class="w-16 h-16 bg-primary rounded-xl flex items-center justify-center mb-md shadow-clinical">
                    <span class="material-symbols-outlined text-on-primary text-[40px]" style="font-variation-settings: 'FILL' 1;">health_and_safety</span>
                </div>
                <h1 class="font-headline-lg text-headline-lg text-primary tracking-tight">Smart Hospital</h1>
                <p class="font-body-sm-dense text-body-sm-dense text-on-surface-variant uppercase tracking-widest mt-1">Staff Access Portal</p>
            </div>

            <!-- Login Card -->
            <div class="clinical-glass rounded-2xl p-xl shadow-clinical">
                <!-- Tab Switching -->
                <div class="flex p-1 bg-surface-container rounded-lg mb-xl">
                    <button type="button" class="flex-1 py-2 rounded-md font-label-caps text-label-caps transition-all bg-surface-container-lowest text-primary shadow-sm" id="tab-doctor" onclick="switchTab('doctor')">
                        Doctor Login
                    </button>
                    <button type="button" class="flex-1 py-2 rounded-md font-label-caps text-label-caps transition-all text-on-surface-variant hover:text-on-surface" id="tab-admin" onclick="switchTab('admin')">
                        Admin Login
                    </button>
                </div>

                <!-- 错误消息提示框 -->
                @if (session('status'))
                    <div class="mb-4 rounded-lg border border-secondary/20 bg-secondary-container/40 p-3 text-sm font-medium text-on-surface" role="status">{{ session('status') }}</div>
                @endif
                <div id="error-msg" class="hidden mb-4 p-3 bg-error-container text-on-error-container rounded-lg text-sm font-medium"></div>

                <!-- Form Fields -->
                <form id="login-form" class="space-y-lg">
                    @csrf
                    <input type="hidden" name="role" id="role-input" value="doctor">

                    <div class="space-y-sm">
                        <label class="font-label-caps text-label-caps text-on-surface-variant ml-1">Staff ID / Official Email</label>
                        <div class="relative group">
                            <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-outline group-focus-within:text-primary transition-colors">person</span>
                            <input name="login_id" id="login_id" class="w-full h-[56px] pl-12 pr-4 bg-surface-container-lowest border border-outline-variant rounded-xl focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all font-body-md text-body-md" placeholder="SH-000-000" type="text" required>
                        </div>
                    </div>
                    <div class="space-y-sm">
                        <div class="flex justify-between items-center ml-1">
                            <label class="font-label-caps text-label-caps text-on-surface-variant">Password</label>
                            <a id="forgot-password-link" class="font-label-caps text-label-caps text-primary hover:underline" href="{{ route('staff.password.request', ['role' => 'doctor']) }}">Forgot?</a>
                        </div>
                        <div class="relative group">
                            <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-outline group-focus-within:text-primary transition-colors">lock</span>
                            <input name="password" id="password" class="w-full h-[56px] pl-12 pr-12 bg-surface-container-lowest border border-outline-variant rounded-xl focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all font-body-md text-body-md" placeholder="••••••••••••" type="password" required>
                            <button type="button" id="toggle-password" class="absolute right-3 top-1/2 -translate-y-1/2 p-1 text-outline hover:text-on-surface rounded-md focus:outline-none focus:ring-2 focus:ring-primary" aria-label="Show password" aria-pressed="false">
                                <span id="password-visibility-icon" class="material-symbols-outlined" aria-hidden="true">visibility</span>
                            </button>
                        </div>
                    </div>

                    <!-- Primary Action -->
                    <button class="w-full h-[56px] bg-primary text-on-primary rounded-xl font-body-lg text-body-lg font-bold hover:bg-primary-container hover:shadow-lg active:scale-[0.98] transition-all flex items-center justify-center gap-2" type="submit">
                        <span>Authorize Login</span>
                        <span class="material-symbols-outlined">arrow_forward</span>
                    </button>
                </form>

                <!-- Footer Info -->
                <div class="mt-xl flex items-start gap-3 p-4 bg-primary-container/10 rounded-lg border border-primary/10">
                    <span class="material-symbols-outlined text-primary text-sm mt-0.5">info</span>
                    <p class="font-body-sm-dense text-body-sm-dense text-on-surface-variant leading-relaxed">
                        Access to this system is restricted to authorized medical staff. All sessions are logged for patient safety and compliance.
                    </p>
                </div>
            </div>

            <!-- Versioning / Links -->
            <div class="flex justify-between items-center px-2">
                <span class="font-body-sm-dense text-body-sm-dense text-outline">v2.4.0 Clinical-Build</span>
                <div class="flex gap-4">
                    <a class="font-body-sm-dense text-body-sm-dense text-primary hover:underline" href="{{ route('staff.help') }}">Help Center</a>
                    <a class="font-body-sm-dense text-body-sm-dense text-primary hover:underline" href="#">IT Support</a>
                </div>
            </div>
        </div>
    </main>

    <!-- Success Message Overlay -->
    <div class="fixed inset-0 z-50 bg-background/90 backdrop-blur-md flex items-center justify-center opacity-0 pointer-events-none transition-opacity duration-500" id="success-overlay">
        <div class="text-center animate-bounce">
            <div class="w-20 h-20 bg-secondary rounded-full flex items-center justify-center mx-auto mb-md shadow-lg">
                <span class="material-symbols-outlined text-on-secondary text-[48px]" style="font-variation-settings: 'FILL' 1;">check_circle</span>
            </div>
            <h2 class="font-headline-md text-headline-md text-secondary">Authorization Success</h2>
            <p class="font-body-md text-body-md text-on-surface-variant" id="redirect-text">Redirecting to Dashboard...</p>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        let currentRole = 'doctor';

        function switchTab(type) {
            currentRole = type;
            document.getElementById('role-input').value = type;
            document.getElementById('forgot-password-link').href = `{{ route('staff.password.request') }}?role=${encodeURIComponent(type)}`;
            const docTab = document.getElementById('tab-doctor');
            const adminTab = document.getElementById('tab-admin');
            const errorMsg = document.getElementById('error-msg');
            
            errorMsg.classList.add('hidden'); // 切换 Tab 时隐去之前的报错

            if (type === 'doctor') {
                docTab.classList.add('bg-surface-container-lowest', 'text-primary', 'shadow-sm');
                docTab.classList.remove('text-on-surface-variant');
                adminTab.classList.remove('bg-surface-container-lowest', 'text-primary', 'shadow-sm');
                adminTab.classList.add('text-on-surface-variant');
            } else {
                adminTab.classList.add('bg-surface-container-lowest', 'text-primary', 'shadow-sm');
                adminTab.classList.remove('text-on-surface-variant');
                docTab.classList.remove('bg-surface-container-lowest', 'text-primary', 'shadow-sm');
                docTab.classList.add('text-on-surface-variant');
            }
        }

        const passwordInput = document.getElementById('password');
        const passwordToggle = document.getElementById('toggle-password');
        const passwordVisibilityIcon = document.getElementById('password-visibility-icon');

        passwordToggle.addEventListener('click', function() {
            const showPassword = passwordInput.type === 'password';
            passwordInput.type = showPassword ? 'text' : 'password';
            passwordToggle.setAttribute('aria-pressed', String(showPassword));
            passwordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
            passwordVisibilityIcon.textContent = showPassword ? 'visibility_off' : 'visibility';
        });

        document.getElementById('login-form').addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = this.querySelector('button[type="submit"]');
            const errorMsg = document.getElementById('error-msg');
            errorMsg.classList.add('hidden');

            btn.disabled = true;
            btn.innerHTML = '<span class="material-symbols-outlined animate-spin">progress_activity</span> Authenticating...';
            
            const formData = new FormData(this);

            fetch('{{ url("/login") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(response => response.json().then(data => ({ status: response.status, body: data })))
            .then(res => {
                if (res.status === 200 && res.body.success) {
                    const overlay = document.getElementById('success-overlay');
                    const redirectText = document.getElementById('redirect-text');
                    
                    redirectText.textContent = currentRole === 'doctor' ? "Redirecting to Doctor Dashboard..." : "Redirecting to Admin Dashboard...";

                    overlay.classList.remove('opacity-0', 'pointer-events-none');
                    overlay.classList.add('opacity-100');

                    setTimeout(() => {
                        window.location.href = res.body.redirect;
                    }, 1000);
                } else {
                    btn.disabled = false;
                    btn.innerHTML = '<span>Authorize Login</span><span class="material-symbols-outlined">arrow_forward</span>';
                    errorMsg.textContent = res.body.message || '登录失败，请重试！';
                    errorMsg.classList.remove('hidden');
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = '<span>Authorize Login</span><span class="material-symbols-outlined">arrow_forward</span>';
                errorMsg.textContent = '网络错误，请稍后再试！';
                errorMsg.classList.remove('hidden');
            });
        });
    </script>
</body>
</html>
