<div id="mi-navigation" @click="if ($event.target.closest('a')) miMenuOpen = false" class="flex min-h-full flex-col bg-white border-r border-slate-100 select-none">

    <!-- Header / Brand Section -->
    <div class="h-16 flex items-center px-6 border-b border-slate-100">
        <div class="flex items-center gap-3">
            <div class="w-7 h-7 rounded-lg bg-blue-600 flex items-center justify-center shadow-md shadow-blue-500/10">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-10.5v10.5"></path>
                </svg>
            </div>
            <div class="font-extrabold text-[12px] text-slate-900 tracking-wider uppercase">
                MI App
            </div>
        </div>
    </div>
    <!-- Current Company -->
    @php
        $currentUser = Auth::user();
        $currentCompany = $currentUser?->currentCompany();
        $companyId = $currentCompany?->company_id;
    @endphp

    @if($currentUser && $currentUser->companies->count() > 0)

        <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/40">

            <div class="flex items-center gap-2 mb-2">
                <div class="w-7 h-7 rounded-lg bg-blue-50 flex items-center justify-center text-blue-600 shrink-0">
                    <svg
                        class="w-4 h-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M3 21h18M5 21V7a2 2 0 012-2h10a2 2 0 012 2v14M9 9h1m-1 4h1m4-4h1m-1 4h1M9 21v-4h6v4"
                        />
                    </svg>
                </div>

                <div class="min-w-0">
                    <div class="text-[9px] uppercase tracking-wider font-bold text-slate-400">
                        Current Company
                    </div>
                </div>
            </div>

            <form
                method="POST"
                action="{{ route('company.switch') }}"
            >
                @csrf

                <select
                    name="company_id"
                    onchange="this.form.submit()"
                    class="w-full text-xs font-bold text-slate-700 bg-white border border-slate-200 rounded-lg px-3 py-2 pr-8 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 cursor-pointer"
                >

                    @foreach($currentUser->companies->where('is_active', true) as $company)

                        <option
                            value="{{ $company->company_id }}"
                            @selected($companyId == $company->company_id)
                        >
                            {{ $company->name }}
                        </option>

                    @endforeach

                </select>
            </form>

        </div>

    @endif
    <!-- Navigation Menu Items -->
    <nav aria-label="MI App navigation" class="flex-1 p-4 space-y-1 overflow-y-auto">
        @if(auth()->user()?->canAccessMIApprovals())
            <a href="{{ route('mi.approvals') }}" class="flex items-center justify-between gap-3 rounded-xl bg-blue-50 px-4 py-3 text-xs font-bold text-blue-700"><span>Approvals</span>@if($miApprovalPendingCount > 0)<span class="rounded-full bg-blue-600 px-2 py-0.5 text-white">{{ $miApprovalPendingCount }}</span>@endif</a>
        @endif


        <!-- Dashboard Overview -->
        <a href="{{ route('mi_app.dashboard') }}"
           class="group flex items-center gap-3 px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-150 relative overflow-hidden
           {{ request()->routeIs('mi_app.dashboard') ? 'bg-blue-50/80 text-blue-600' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50 active:bg-slate-100/80' }}">
            @if(request()->routeIs('mi_app.dashboard'))
                <div class="absolute left-0 top-2 bottom-2 w-[3px] bg-blue-600 rounded-r-md"></div>
            @endif
            <svg class="w-4 h-4 shrink-0 {{ request()->routeIs('mi_app.dashboard') ? 'text-blue-600' : 'text-slate-400 group-hover:text-slate-600 transition-colors' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0020.25 18V6A2.25 2.25 0 0018 3.75H6A2.25 2.25 0 003.75 6v12A2.25 2.25 0 006 20.25z"></path>
            </svg>
            <span>Dashboard Overview</span>
        </a>

        <!-- Inventory Dropdown Module -->
        <div x-data="{ open: {{ request()->routeIs(['mi_app.index', 'mi_app.create', 'mi_app.show', 'mi_app.edit', 'mi_app.settings', 'taxonomy.*']) ? 'true' : 'false' }} }" class="block">
            <button @click="open = !open"
                    type="button"
                    :aria-expanded="open"
                    aria-controls="inventory-submenu"
                    class="group w-full flex items-center justify-between gap-3 px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-150 focus:outline-none
                    {{ request()->routeIs(['mi_app.index', 'mi_app.create', 'mi_app.show', 'mi_app.edit', 'mi_app.settings', 'taxonomy.*']) ? 'bg-slate-50 text-slate-900' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                <div class="flex items-center gap-3">
                    <svg class="w-4 h-4 shrink-0 transition-colors {{ request()->routeIs(['mi_app.index', 'mi_app.create', 'mi_app.show', 'mi_app.edit', 'mi_app.settings', 'taxonomy.*']) ? 'text-blue-600' : 'text-slate-400 group-hover:text-slate-600' }}"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                    </svg>
                    <span>Product Masterlist</span>
                </div>
                <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 shrink-0" :class="open ? 'rotate-90' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                </svg>
            </button>

            <ul id="inventory-submenu"
                x-show="open"
                x-transition
                class="relative mt-1 ml-6 pl-4 space-y-0.5 before:content-[''] before:absolute before:left-0 before:top-1 before:bottom-1 before:w-px before:bg-slate-200">

                <li>
                    <a href="{{ route('mi_app.index') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('mi_app.index') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('mi_app.index') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Product List</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('mi_app.create') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('mi_app.create') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('mi_app.create') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Upload New Product</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('mi_app.settings') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('mi_app.settings') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('mi_app.settings') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Taxonomy Management</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- Budget Request Dropdown Module -->
        <div x-data="{ open: {{ request()->routeIs('budget_requests.*') ? 'true' : 'false' }} }" class="block">
            <button @click="open = !open"
                    type="button"
                    :aria-expanded="open"
                    aria-controls="budget-requests-submenu"
                    class="group w-full flex items-center justify-between gap-3 px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-150 focus:outline-none
                    {{ request()->routeIs('budget_requests.*') ? 'bg-slate-50 text-slate-900' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                <div class="flex items-center gap-3">
                    <svg class="w-4 h-4 shrink-0 transition-colors {{ request()->routeIs('budget_requests.*') ? 'text-blue-600' : 'text-slate-400 group-hover:text-slate-600' }}"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m-6 4h6m-6 4h4M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    </svg>
                    <span>Budget Request</span>
                </div>
                <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 shrink-0" :class="open ? 'rotate-90' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                </svg>
            </button>

            <ul id="budget-requests-submenu"
                x-show="open"
                x-transition
                class="relative mt-1 ml-6 pl-4 space-y-0.5 before:content-[''] before:absolute before:left-0 before:top-1 before:bottom-1 before:w-px before:bg-slate-200">

                <li>
                    <a href="{{ route('budget_requests.index') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('budget_requests.index') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('budget_requests.index') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Budget Request List</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('budget_requests.create') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('budget_requests.create') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('budget_requests.create') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>New Budget Request</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- Travel Liquidation Dropdown Module -->
        <div x-data="{ open: {{ request()->routeIs('travel_liquidation.*') ? 'true' : 'false' }} }" class="block">
            <button @click="open = !open"
                    type="button"
                    :aria-expanded="open"
                    aria-controls="travel-liquidation-submenu"
                    class="group w-full flex items-center justify-between gap-3 px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-150 focus:outline-none
                    {{ request()->routeIs('travel_liquidation.*') ? 'bg-slate-50 text-slate-900' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                <div class="flex items-center gap-3">
                    <svg class="w-4 h-4 shrink-0 transition-colors {{ request()->routeIs('travel_liquidation.*') ? 'text-blue-600' : 'text-slate-400 group-hover:text-slate-600' }}"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 00.75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 00-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0112 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 01-.673-.38m0 0A2.18 2.18 0 013 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 013.413-.387m7.5 0V5.25A2.25 2.25 0 0013.5 3h-3a2.25 2.25 0 00-2.25 2.25v.894m7.5 0a48.667 48.667 0 00-7.5 0M12 12.75h.008v.008H12v-.008z" />
                    </svg>
                    <span>Travel Liquidation</span>
                </div>
                <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 shrink-0" :class="open ? 'rotate-90' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                </svg>
            </button>

            <ul id="travel-liquidation-submenu"
                x-show="open"
                x-transition
                class="relative mt-1 ml-6 pl-4 space-y-0.5 before:content-[''] before:absolute before:left-0 before:top-1 before:bottom-1 before:w-px before:bg-slate-200">

                <li>
                    <a href="{{ route('travel_liquidation.index') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('travel_liquidation.index') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('travel_liquidation.index') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Travel Liquidation List</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('travel_liquidation.create') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('travel_liquidation.create') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('travel_liquidation.create') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>New Travel Liquidation</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- Liquidation Dropdown Module -->
        <div x-data="{ open: {{ request()->routeIs('liquidation.*') ? 'true' : 'false' }} }" class="block">
            <button @click="open = !open"
                    type="button"
                    :aria-expanded="open"
                    aria-controls="liquidation-submenu"
                    class="group w-full flex items-center justify-between gap-3 px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-150 focus:outline-none
                    {{ request()->routeIs('liquidation.*') ? 'bg-slate-50 text-slate-900' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                <div class="flex items-center gap-3">
                    <svg class="w-4 h-4 shrink-0 transition-colors {{ request()->routeIs('liquidation.*') ? 'text-blue-600' : 'text-slate-400 group-hover:text-slate-600' }}"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Liquidation Form</span>
                </div>
                <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 shrink-0" :class="open ? 'rotate-90' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                </svg>
            </button>

            <ul id="liquidation-submenu"
                x-show="open"
                x-transition
                class="relative mt-1 ml-6 pl-4 space-y-0.5 before:content-[''] before:absolute before:left-0 before:top-1 before:bottom-1 before:w-px before:bg-slate-200">

                <li>
                    <a href="{{ route('liquidation.index') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('liquidation.index') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('liquidation.index') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Liquidation List</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('liquidation.create') }}"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold transition-colors
                    {{ request()->routeIs('liquidation.create') ? 'bg-blue-50 text-blue-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg class="w-3.5 h-3.5 shrink-0 transition-colors {{ request()->routeIs('liquidation.create') ? 'text-blue-600' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>New Liquidation</span>
                    </a>
                </li>
            </ul>
        </div>
        <x-ai-assistant-nav-link />
    </nav>

    <!-- Account Identity Panel Footer -->
    <div class="p-3 border-t border-slate-100 bg-slate-50/40 space-y-1">
        
        <a href="{{ route('profile.edit') }}" 
           class="group flex items-center gap-3 p-2 rounded-xl transition-all duration-150 hover:bg-slate-50 active:bg-slate-100">
            <div class="w-8 h-8 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-700 font-bold text-xs shrink-0 tracking-tight group-hover:border-slate-300 transition-colors">
                {{ fallback_avatar_initials(Auth::user()->name ?? 'User') }}
            </div>
            <div class="flex-grow min-w-0 select-none">
                <div class="text-[11px] font-bold text-slate-800 truncate leading-none">
                    {{ Auth::user()->name ?? 'System Identity' }}
                </div>
                <div class="text-[10px] text-slate-400 truncate mt-1 font-medium leading-none">
                    {{ Auth::user()->email ?? 'session@metro-mobilia.local' }}
                </div>
            </div>
        </a>

        <form method="POST" action="{{ route('logout') }}" class="m-0">
            @csrf
            <button type="submit" 
                    class="group w-full flex items-center gap-3 px-3 py-2 text-slate-500 hover:text-red-600 hover:bg-red-50/60 active:bg-red-100/50 rounded-xl text-xs font-bold transition-all duration-150 text-left focus:outline-none">
                <svg class="w-4 h-4 text-slate-400 group-hover:text-red-500 transition-colors shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"></path>
                </svg>
                <span>Terminate Session</span>
            </button>
        </form>
    </div>

    <!-- Core System Specifications -->
    <div class="p-4 border-t border-slate-100 flex items-center justify-between bg-slate-50/60">
        <span class="text-[9px] font-bold text-slate-400 tracking-wider uppercase">Core System</span>
        <span class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[9px] font-mono font-bold bg-slate-200/60 text-slate-600">v2.1.0</span>
    </div>

</div>
