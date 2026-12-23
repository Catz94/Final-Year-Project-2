<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>Smart Hospital - Queue Ticket Dispenser</title>
    <!-- Material Symbols -->
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <!-- Google Fonts: Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&amp;display=swap" rel="stylesheet">
    <style>
        .material-symbols-outlined {
          font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        
        /* Thermal Receipt Jagged Edge Simulation */
        .receipt-edge {
          mask-image: radial-gradient(circle at 10px 0, transparent 10px, white 0);
          mask-size: 20px 100%;
          mask-position: -10px 0;
        }
        
        .receipt-bottom {
          mask-image: radial-gradient(circle at 10px 100%, transparent 10px, white 0);
          mask-size: 20px 100%;
          mask-position: -10px 0;
        }
    
        @keyframes fadeInScale {
          from { opacity: 0; transform: scale(0.95) translateY(10px); }
          to { opacity: 1; transform: scale(1) translateY(0); }
        }
    
        .animate-receipt {
          animation: fadeInScale 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
    
        .shimmer-bg {
          background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
          background-size: 200% 100%;
          animation: shimmer 3s infinite;
        }
    
        @keyframes shimmer {
          0% { background-position: -200% 0; }
          100% { background-position: 200% 0; }
        }

        .print-only { display: none; }
        @media print {
          @page { size: 58mm auto; margin: 0; }
          html, body { width: 58mm !important; height: auto !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; background: #fff !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
          body * { visibility: hidden !important; }
          #printable-ticket, #printable-ticket * { visibility: visible !important; }
          header, footer, .ticket-actions { display: none !important; }
          main { display: block !important; width: 58mm !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; }
          main > div { width: 58mm !important; max-width: 58mm !important; margin: 0 !important; gap: 0 !important; animation: none !important; }
          main > div > :not(#printable-ticket) { display: none !important; }
          #printable-ticket { position: absolute; left: 0; top: 0; display: flex !important; width: 58mm !important; max-width: 58mm !important; margin: 0 !important; overflow: visible !important; background: #fff !important; box-shadow: none !important; border: 0 !important; border-radius: 0 !important; }
          #printable-ticket .screen-only:not(.flex):not(.inline-flex) { display: block !important; color: #111c2d !important; }
          #printable-ticket .screen-only.flex { display: flex !important; color: #111c2d !important; }
          #printable-ticket .screen-only.inline-flex { display: inline-flex !important; color: #111c2d !important; }
          #printable-ticket .print-only { display: none !important; }
          #printable-ticket .receipt-edge, #printable-ticket .receipt-bottom { display: none !important; }
          #printable-ticket .print-content { box-sizing: border-box !important; display: flex !important; width: 58mm !important; padding: 4mm 5mm !important; gap: 3mm !important; }
          #printable-ticket .print-content > * { margin: 0 !important; }
          #printable-ticket .screen-only > * { margin-top: 0 !important; }
          #printable-ticket .screen-only.flex.flex-col > :not(:first-child) { margin-top: 1mm !important; }
          #printable-ticket .screen-only.space-y-xs > :not(:first-child) { margin-top: 1.5mm !important; }
          #printable-ticket .screen-only .material-symbols-outlined { color: #1a56db !important; }
          #printable-ticket .screen-only .text-label-caps { font-size: 8pt !important; letter-spacing: 0.12em !important; }
          #printable-ticket .screen-only.border-y { padding: 3mm 0 !important; border-color: #c3c5d7 !important; }
          #printable-ticket .screen-only.border-y > div:first-child { margin-bottom: 1mm !important; font-size: 8pt !important; }
          #printable-ticket .screen-only.border-y > div:last-child { font-size: 42pt !important; line-height: 1 !important; }
          #printable-ticket .screen-only .text-headline-md { min-width: 0 !important; max-width: 43mm !important; font-size: 10.5pt !important; line-height: 1.2 !important; white-space: nowrap !important; overflow-wrap: normal !important; }
          #printable-ticket .screen-only .rounded-full { background: #eef2ff !important; color: #434654 !important; }
          #printable-ticket .screen-only .rounded-full .bg-secondary { background: #358f87 !important; }
          #printable-ticket #issueTime { padding: 3mm 1mm !important; background: #eef2ff !important; color: #737686 !important; font-size: 7pt !important; white-space: nowrap !important; }
        }
      </style>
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
</head>
<body class="bg-surface text-on-surface font-body-md flex flex-col h-screen overflow-hidden">
    
    <!-- TopAppBar (Fixed Height / Shrink-0) -->
    <header class="bg-surface shadow-sm w-full z-40 shrink-0">
        <div class="flex justify-between items-center w-full px-margin-desktop py-lg max-w-[1600px] mx-auto">
            <div class="text-headline-lg font-headline-lg font-bold text-primary">Smart Hospital</div>
            <div class="flex items-center gap-md">
                <span class="text-on-surface-variant font-body-md">EN/BM/ZH</span>
                <button class="material-symbols-outlined text-primary text-2xl hover:bg-surface-container-low transition-colors rounded-full p-2" title="Help">help_outline</button>
            </div>
        </div>
    </header>

    <!-- Main Content Canvas (Scrollable Area with Bottom Padding to Clear Footer) -->
    <main class="flex-1 overflow-y-auto flex flex-col items-center justify-center relative px-margin-desktop py-lg pb-24">
        <!-- Atmospheric Background Shader Placeholder -->
        <div class="absolute inset-0 z-0 opacity-40 pointer-events-none"></div>
        
        <!-- Central Kiosk Interface -->
        <div class="relative z-10 w-full max-w-[500px] flex flex-col items-center gap-lg animate-receipt my-auto">
            <!-- Section Headline -->
            <div class="text-center space-y-xs">
                <h1 class="font-display-kiosk text-headline-lg sm:text-display-kiosk text-primary tracking-tight">Your Queue Ticket</h1>
                <p class="text-on-surface-variant text-body-md">{{ $urgentMessage ?? 'Please take your ticket and wait for your number to be called.' }}</p>
            </div>
            
            <!-- Thermal Receipt Component -->
            <div id="printable-ticket" class="relative w-full max-w-sm bg-white shadow-xl flex flex-col overflow-hidden rounded-md">
                <!-- Top Jagged Edge -->
                <div class="h-3 bg-white receipt-edge"></div>
                <div class="print-content px-xl py-md flex flex-col items-center text-center space-y-md">
                    <div class="print-only flex-col items-center text-center gap-3 w-full">
                        <div class="print-department font-extrabold uppercase tracking-wide">PRINT {{ $ticket->deptName }}</div>
                        <div class="print-number font-extrabold tracking-tight">{{ $ticket->ticketNumber }}</div>
                    </div>
                    <!-- Hospital Logo/Identity on Ticket -->
                    <div class="screen-only flex flex-col items-center space-y-base">
                        <span class="material-symbols-outlined text-primary-container text-3xl" style="font-variation-settings: 'FILL' 1;">medical_services</span>
                        <span class="font-label-caps text-label-caps text-outline tracking-widest">SMART HOSPITAL SYSTEM</span>
                    </div>
                    <!-- The Ticket Number -->
                    <div class="screen-only py-md border-y border-dashed border-outline-variant w-full">
                        <div class="text-on-surface-variant font-label-caps text-label-caps mb-xs uppercase tracking-tighter">Queue Number</div>
                        <div class="text-[64px] sm:text-[72px] leading-none font-extrabold text-on-surface tracking-tighter">{{ $ticket->ticketNumber }}</div>
                    </div>
                    <!-- Department Info -->
                    <div class="screen-only space-y-xs">
                        <div class="flex items-center justify-center gap-sm">
                            <span class="material-symbols-outlined text-secondary" style="font-variation-settings: 'FILL' 1;">meeting_room</span>
                            <span class="font-headline-md text-headline-md text-on-surface">{{ $ticket->deptName }}</span>
                        </div>
                        <div class="inline-flex items-center bg-surface-container-low px-md py-xs rounded-full gap-sm">
                            <span class="w-2 h-2 bg-secondary rounded-full animate-pulse"></span>
                            <span class="text-body-sm-dense font-medium text-on-surface-variant">{{ ! empty($urgentMessage) ? 'Proceed directly to Emergency' : $patientsAhead . ' patients ahead' }}</span>
                        </div>
                    </div>
                </div>
                <!-- Footer Receipt Detail -->
                <div class="screen-only px-xl py-sm bg-surface-container-low text-center space-y-xs">
                    <div class="text-[11px] font-data-mono text-outline uppercase tracking-wider" id="issueTime">Issue Time: {{ \Carbon\Carbon::parse($ticket->issueTime, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d M Y - H:i') }}</div>
                </div>
                <!-- Bottom Jagged Edge -->
                <div class="h-3 bg-white receipt-bottom transform rotate-180"></div>
            </div>

            <!-- Action Cluster -->
            <div class="ticket-actions w-full flex flex-col gap-sm">
                <button class="w-full min-h-[50px] bg-primary text-white rounded-xl font-headline-md flex items-center justify-center gap-md active:scale-[0.98] transition-all hover:bg-primary-container shadow-md" id="printBtn" type="button">
                    <span class="material-symbols-outlined">print</span> Print ticket
                </button>
                <button class="w-full min-h-[50px] bg-white text-primary border border-outline-variant rounded-xl font-headline-md flex items-center justify-center gap-md hover:bg-surface-container-low" id="finishBtn" type="button">Finish</button>
            </div>
        </div>
    </main>

    <!-- Footer (Fixed at Bottom / Shrink-0) -->
    <footer class="fixed bottom-0 left-0 w-full z-40 bg-surface-container-high border-t border-outline-variant shrink-0">
        <div class="flex justify-between items-center w-full px-margin-desktop py-sm">
            <div class="font-body-sm-dense text-body-sm-dense text-secondary">
                © 2024 Smart Hospital System. All rights reserved.
            </div>
            <div class="flex items-center gap-xl text-body-sm-dense text-on-surface-variant">
                <a class="hover:underline hover:text-primary transition-colors" href="#">Help &amp; Support</a>
                <span class="font-medium">Version 2.4.0</span>
            </div>
        </div>
    </footer>

    <script>
        @if (session('print_follow_up_ticket') === $ticket->ticketId)
            window.addEventListener('load', () => window.print(), { once: true });
        @endif
        document.getElementById('printBtn')?.addEventListener('click', () => window.print());
        document.getElementById('finishBtn')?.addEventListener('click', () => {
            window.location.href = @json(route('patient-ui'));
        });
    </script>
</body>
</html>
