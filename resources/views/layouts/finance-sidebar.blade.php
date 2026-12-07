<div class="h-full flex flex-col bg-white">

    {{-- HEADER --}}
    <div class="h-16 flex items-center px-6 border-b border-slate-100 select-none">
        <div class="flex items-center gap-2.5">

            <div class="w-6 h-6 rounded-lg bg-emerald-600 flex items-center justify-center shadow-sm shadow-emerald-500/20">
                <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M12 1v22m5-18H9.5a3.5 3.5 0 000 7H14.5a3.5 3.5 0 010 7H7"/>
                </svg>
            </div>

            <div class="font-extrabold text-[13px] text-slate-900 tracking-wider uppercase">
                Finance Module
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
    {{-- NAVIGATION --}}
    <nav class="flex-1 p-4 space-y-1 overflow-y-auto">

        {{-- DASHBOARD --}}
        <a href="{{ route('finance.dashboard') }}"
           class="group flex items-center gap-3 px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-150 relative overflow-hidden
           {{ request()->routeIs('finance.dashboard') ? 'bg-emerald-50/80 text-emerald-600' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">

            @if(request()->routeIs('finance.dashboard'))
                <div class="absolute left-0 top-2 bottom-2 w-[3px] bg-emerald-600 rounded-r-md"></div>
            @endif

            <svg class="w-4 h-4 shrink-0 {{ request()->routeIs('finance.dashboard') ? 'text-emerald-600' : 'text-slate-400 group-hover:text-slate-600' }}"
                 fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M3 13h18M3 6h18M3 20h18"/>
            </svg>

            <span>Finance Dashboard</span>
        </a>

        @if (auth()->user()?->currentCompany()?->code === 'MMC')
            <div class="space-y-0.5 pt-2">
                <div class="flex items-center gap-3 px-4 py-2 text-xs font-extrabold text-slate-700">
                    <svg class="h-4 w-4 shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h16M8 15l3-4 3 2 5-7" />
                    </svg>
                    <span>Project Profitability (PPL)</span>
                </div>

                <a href="{{ route('finance.operations.lifecycle.index') }}"
                   @if (request()->routeIs('finance.operations.lifecycle.*')) aria-current="page" @endif
                   class="group flex items-center gap-3 rounded-xl py-2.5 pl-11 pr-4 text-xs font-bold transition-all duration-150 {{ request()->routeIs('finance.operations.lifecycle.*') ? 'bg-emerald-50/80 text-emerald-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                    <span>Project &amp; Bidding List</span>
                </a>

                <a href="{{ route('finance.ppl-import.index') }}"
                   @if (request()->routeIs('finance.ppl-import.*')) aria-current="page" @endif
                   class="group flex items-center gap-3 rounded-xl py-2.5 pl-11 pr-4 text-xs font-bold transition-all duration-150 {{ request()->routeIs('finance.ppl-import.*') ? 'bg-emerald-50/80 text-emerald-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                    <span>Imports &amp; Reconciliation</span>
                </a>

                @if (auth()->user()?->hasRole('finance'))
                    <a href="{{ route('finance.ppl.factory_costs.index') }}"
                       @if (request()->routeIs('finance.ppl.factory_costs.*')) aria-current="page" @endif
                       class="group flex items-center gap-3 rounded-xl py-2.5 pl-11 pr-4 text-xs font-bold transition-all duration-150 {{ request()->routeIs('finance.ppl.factory_costs.*') ? 'bg-emerald-50/80 text-emerald-600' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                        <span>Factory Costs</span>
                    </a>
                @endif
            </div>
        @endif

        <x-ai-assistant-nav-link />
    </nav>

    {{-- USER SECTION --}}
    <div class="p-3 border-t border-slate-100 bg-slate-50/30 space-y-1">

        <a href="{{ route('profile.edit') }}"
           class="group flex items-center gap-3 p-2 rounded-xl transition-all duration-150 hover:bg-slate-50">

            <div class="w-8 h-8 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-700 font-bold text-xs">
                {{ fallback_avatar_initials(Auth::user()->name ?? 'User') }}
            </div>

            <div class="flex-grow min-w-0">
                <div class="text-[11px] font-bold text-slate-800 truncate">
                    {{ Auth::user()->name }}
                </div>
                <div class="text-[10px] text-slate-400 truncate">
                    {{ Auth::user()->email }}
                </div>
            </div>

        </a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"
                    class="w-full flex items-center gap-3 px-3 py-2 text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-xl text-xs font-bold">
                <span>Logout</span>
            </button>
        </form>

    </div>

    {{-- FOOTER --}}
    <div class="p-4 border-t border-slate-100 flex items-center justify-between bg-slate-50/50">
        <span class="text-[10px] font-bold text-slate-400 uppercase">Finance System</span>
        <span class="text-[9px] font-mono bg-slate-200 px-2 py-0.5 rounded">v1.0.0</span>
    </div>

</div>
