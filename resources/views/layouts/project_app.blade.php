<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'MMC Project Tracker') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('images/icon.png') }}">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
         @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            body {
                font-family: 'Plus Jakarta Sans', sans-serif;
                letter-spacing: -0.01em;
            }
            [x-cloak] { display: none !important; }
            
            /* Custom glassmorphism configuration refinement */
            .glass-header {
                backdrop-filter: blur(16px) saturate(180%);
                -webkit-backdrop-filter: blur(16px) saturate(180%);
            }
        </style>
    </head>
    <body class="antialiased bg-slate-50 text-slate-800 min-h-full relative selection:bg-blue-600 selection:text-white">
        
        {{-- BACKDROP DECORATIVE ORBS --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none -z-50">
            <div class="absolute -top-[40%] -left-[20%] w-[80rem] h-[80rem] rounded-full bg-gradient-to-tr from-blue-200/20 to-indigo-100/10 blur-[128px]"></div>
            <div class="absolute top-[20%] -right-[30%] w-[60rem] h-[60rem] rounded-full bg-gradient-to-br from-slate-200/40 to-blue-100/20 blur-[96px]"></div>
        </div>

        {{-- MAIN LAYOUT ENGINE CONTAINER --}}
        @php($hasMobileNavigation = $mobileNavigation || request()->routeIs('deliveries.monitoring', 'deliveries.return-monitoring', 'delivery-audit-trail.*', 'project.bidding.*', 'schools.*', 'billing.dashboard'))
        <div class="min-h-screen flex flex-col relative {{ request()->routeIs('project.bidding.*', 'schools.*') ? 'overflow-x-clip' : '' }}" @if($hasMobileNavigation) x-data="{ monitoringNavOpen: false }" @keydown.escape.window="monitoringNavOpen = false" @endif>
            
            @if($hasMobileNavigation)
                <button type="button" x-show="monitoringNavOpen" x-cloak x-transition.opacity @click="monitoringNavOpen = false" class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden" aria-label="Close navigation" tabindex="-1"></button>
            @endif
            <aside id="project-navigation" @if($hasMobileNavigation) :class="monitoringNavOpen ? 'translate-x-0' : '-translate-x-full'" @keydown.escape.window="monitoringNavOpen = false" @endif
                class="w-72 max-w-[85vw] bg-white border-r border-slate-200/80 shadow-sm fixed inset-y-0 left-0 z-50 h-screen overflow-y-auto transition-transform duration-200 ease-out lg:w-64 {{ $hasMobileNavigation ? '-translate-x-full lg:translate-x-0' : '' }}">
                @include('layouts.project-sidebar')
            </aside>

            <div class="flex-1 {{ $hasMobileNavigation ? 'lg:pl-64 min-w-0' : 'pl-64' }} flex flex-col min-h-screen min-w-0">
                @if($hasMobileNavigation)
                    <div class="sticky top-0 z-30 flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3 lg:hidden">
                        <span class="text-sm font-bold text-slate-900">Project workspace</span>
                        <button type="button" @click="monitoringNavOpen = !monitoringNavOpen" :aria-expanded="monitoringNavOpen" :aria-label="monitoringNavOpen ? 'Close navigation' : 'Open navigation'" aria-controls="project-navigation" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-sm font-semibold text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                            Menu
                        </button>
                    </div>
                @endif
                
                @isset($header)
                    <header class="glass-header bg-white/75 sticky top-0 z-40 border-b border-slate-200/60 transition-all duration-300 dynamic-header py-4">
                        <div class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between {{ request()->routeIs('project.bidding.*', 'schools.*') ? 'flex-wrap gap-3' : '' }}">
                            <div class="text-base font-bold tracking-tight text-slate-900 sm:text-lg transition-all duration-300 header-title">
                                {{ $header }}
                            </div>
                            
                            @isset($headerActions)
                                <div class="flex items-center gap-2">
                                    {{ $headerActions }}
                                </div>
                            @endisset
                        </div>
                    </header>
                @endisset

                <main class="flex-grow w-full max-w-7xl mx-auto px-4 py-6 sm:px-6 lg:px-8 transition-all duration-300">
                    <div>
                        {{ $slot }}
                    </div>
                </main>

                <footer class="mt-auto border-t border-slate-200/40 bg-white/40 backdrop-blur-sm py-4 text-center text-[11px] font-medium text-slate-400">
                    <div class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2">
                        <p>&copy; {{ date('Y') }} Metro-Mobilia Corporation. All rights reserved.</p>
                        <p class="text-slate-300 tracking-wide font-mono">MMC Tracker v2.1.0</p>
                    </div>
                </footer>

            </div>
        </div>

        {{-- LAYOUT EVENT INTERACTIONS INTERCEPTOR --}}
        <script>
            // Shrink header spacing profile dynamically on user container scroll ranges
            window.addEventListener('scroll', () => {
                const header = document.querySelector('.dynamic-header');
                if (header) {
                    if (window.scrollY > 20) {
                        header.classList.remove('py-4');
                        header.classList.add('py-2.5', 'shadow-sm', 'bg-white/90');
                    } else {
                        header.classList.remove('py-2.5', 'shadow-sm', 'bg-white/90');
                        header.classList.add('py-4');
                    }
                }
            });
        </script>
       @stack('scripts')
        <x-ai-assistant />
        @unless (isset($disableLiveUpdates))
            @include('shared.live-updates')
        @endunless
    </body>
</html>
