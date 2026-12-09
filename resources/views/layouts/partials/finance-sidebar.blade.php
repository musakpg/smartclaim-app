{{-- resources/views/layouts/partials/finance-sidebar.blade.php --}}

<!-- Mobile Top Header Bar -->
<header
    class="lg:hidden bg-white border-b border-slate-200 px-3 sm:px-4 py-3 flex items-center justify-between gap-2 sticky top-0 z-40 shadow-xs w-full shrink-0">
    <div class="flex items-center gap-2 min-w-0">
        <div class="w-8 h-8 rounded-lg bg-emerald-600 text-white flex items-center justify-center shadow-xs shrink-0">
            <i class="fa-solid fa-wallet text-sm"></i>
        </div>
        <div class="min-w-0">
            <span class="text-sm font-black text-slate-900 tracking-tight leading-none block truncate">SmartClaim</span>
            <span class="text-[9px] font-bold text-emerald-600 tracking-wider uppercase block truncate">FINANCE PORTAL</span>
        </div>
    </div>

    <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
        <div class="lg:hidden">
            <x-system-clock />
        </div>
        @include('layouts.partials.notification-bell')
        <button type="button" @click="isMobileSidebarOpen = true"
            class="w-9 h-9 flex items-center justify-center bg-slate-100 hover:bg-slate-200 rounded-xl text-slate-700 cursor-pointer transition shrink-0"
            aria-label="Open navigation menu">
            <i class="fa-solid fa-bars text-sm"></i>
        </button>
    </div>
</header>

<!-- Mobile Backdrop -->
<div x-show="isMobileSidebarOpen" x-cloak
    x-transition:enter="transition-opacity ease-linear duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition-opacity ease-linear duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    @click="isMobileSidebarOpen = false"
    class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 lg:hidden">
</div>

<aside x-cloak :class="isMobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
    class="fixed inset-y-0 left-0 z-50 lg:z-30 w-64 h-[100dvh] bg-white border-r border-slate-200 text-slate-600 flex flex-col justify-between transition-transform duration-200 ease-in-out shrink-0 font-sans select-none -translate-x-full lg:translate-x-0 lg:static lg:h-screen lg:sticky lg:top-0"
    x-data="{
        activeDropdown: '{{ request()->routeIs('finance.auditing*') ? 'auditing' : '' }}',
        toggle(menu) {
            this.activeDropdown = this.activeDropdown === menu ? '' : menu;
        }
    }">

    <!-- Brand Header -->
    <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between shrink-0">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                <i class="fa-solid fa-wallet text-base"></i>
            </div>
            <div>
                <h1 class="font-extrabold text-slate-900 text-base tracking-tight leading-tight">SmartClaim</h1>
                <p class="text-[10px] font-bold text-emerald-600 tracking-wider uppercase">AERO ART FINANCE PORTAL</p>
            </div>
        </div>

        <button type="button" @click="isMobileSidebarOpen = false"
            class="lg:hidden w-8 h-8 flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer"
            aria-label="Close navigation menu">
            <i class="fa-solid fa-xmark text-base"></i>
        </button>
    </div>

    <nav class="flex-1 px-4 py-4 space-y-1.5 overflow-y-auto text-xs font-semibold" style="scrollbar-gutter: stable;">

        <a href="{{ route('finance.dashboard') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('finance.dashboard') ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700' }}">
            <i class="fa-solid fa-chart-pie text-sm w-4 text-center"></i>
            <span>Finance Dashboard</span>
        </a>

        <div x-data="{ open: {{ request()->is('finance/auditing*') || request()->routeIs('finance.auditing*') ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open"
                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition-all duration-150 text-slate-600 hover:bg-slate-100 hover:text-slate-900 cursor-pointer"
                :class="open ? 'text-slate-900 font-bold bg-slate-100/70' : ''">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-magnifying-glass-chart text-sm w-4 text-center"></i>
                    <span>Claims Auditing</span>
                </div>
                <i class="fa-solid fa-chevron-down text-[10px] transition-transform duration-200"
                    :class="open ? 'rotate-180 text-slate-900' : 'text-slate-400'"></i>
            </button>

            <div class="grid transition-[grid-template-rows,opacity] duration-200 ease-out"
                :class="open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'"
                x-cloak>
                <div class="overflow-hidden">
                    <div class="pl-7 pr-2 pt-1 pb-1.5 space-y-1">
                        <a href="{{ route('finance.auditing', ['status' => 'Pending']) }}"
                            class="flex items-center justify-between px-3 py-2 rounded-lg transition-colors {{ request('status') === 'Pending' || (request()->routeIs('finance.auditing') && !request('status')) ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                            <div class="flex items-center gap-2">
                                <i class="fa-solid fa-hourglass-half text-[11px] text-amber-500"></i>
                                <span>Pending Verification</span>
                            </div>
                            @if(($pendingCount ?? 0) > 0)
                                <span
                                    class="px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 font-black text-[9px] font-mono">
                                    {{ $pendingCount }}
                                </span>
                            @endif
                        </a>

                        <a href="{{ route('finance.auditing', ['status' => 'Approved']) }}"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg transition-colors {{ request('status') === 'Approved' ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                            <i class="fa-solid fa-circle-check text-[11px] text-emerald-600"></i>
                            <span>Approved Claims</span>
                        </a>

                        <a href="{{ route('finance.auditing', ['status' => 'Rejected']) }}"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg transition-colors {{ request('status') === 'Rejected' ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                            <i class="fa-solid fa-circle-xmark text-[11px] text-rose-600"></i>
                            <span>Rejected Claims</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <a href="{{ route('finance.disbursement') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('finance.disbursement*') ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700' }}">
            <i class="fa-solid fa-money-bill-transfer text-sm w-4 text-center"></i>
            <span>Payment Disbursement</span>
        </a>

        <a href="{{ route('finance.cash-advances.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('finance.cash-advances.index') ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700' }}">
            <i class="fa-solid fa-wallet text-sm w-4 text-center"></i>
            <span>Cash Advance Reconciliation</span>
        </a>

        <!-- 4. BENEFICIARY STAFF DIRECTORY -->
        <a href="{{ route('finance.staff_directory') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('finance.staff_directory*') ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700' }}">
            <i class="fa-solid fa-users-viewfinder text-sm w-4 text-center"></i>
            <span>Staff Directory</span>
        </a>

        <a href="{{ route('finance.reports') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('finance.reports') ? 'bg-slate-900 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
            <i class="fa-solid fa-chart-simple text-sm w-4 text-center"></i>
            <span>Reports & BI Analytics</span>
        </a>
    </nav>

    <div class="p-4 pb-6 border-t border-slate-100 space-y-1.5 text-xs font-semibold shrink-0">
        @include('layouts.partials.pwa-install-button')

        <a href="{{ route('finance.profile') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-colors {{ request()->routeIs('finance.profile') ? 'bg-emerald-50 text-emerald-800 font-bold border border-emerald-200' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
            <i class="fa-solid fa-user-shield text-sm w-4 text-center"></i>
            <span>My Profile</span>
        </a>

        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <button type="submit"
                class="w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-rose-600 bg-rose-50/70 hover:bg-rose-100 hover:text-rose-700 border border-rose-200/60 transition-colors text-left font-semibold text-xs cursor-pointer active:scale-[0.99]">
                <i class="fa-solid fa-right-from-bracket text-sm w-4 text-center text-rose-500"></i>
                <span>Logout</span>
            </button>
        </form>
    </div>
</aside>
