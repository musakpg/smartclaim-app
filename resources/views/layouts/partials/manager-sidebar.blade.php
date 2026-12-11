{{-- resources/views/layouts/partials/manager-sidebar.blade.php --}}

<!-- Mobile Top Header Bar -->
<header
    class="lg:hidden bg-white border-b border-slate-200 px-3 sm:px-4 py-3 flex items-center justify-between gap-2 sticky top-0 z-40 shadow-xs w-full shrink-0">
    <div class="flex items-center gap-2 min-w-0">
        <div class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center shadow-xs shrink-0">
            <i class="fa-solid fa-wallet text-sm"></i>
        </div>
        <div class="min-w-0">
            <span class="text-sm font-black text-slate-900 tracking-tight leading-none block truncate">SmartClaim</span>
            <span class="text-[9px] font-bold text-indigo-600 tracking-wider uppercase block truncate">MANAGER PORTAL</span>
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
    class="fixed inset-0 bg-black/50 z-50 lg:hidden backdrop-blur-sm"
    @click="isMobileSidebarOpen = false"></div>

<!-- Manager Sidebar Navigation -->
<aside x-cloak
    class="fixed inset-y-0 left-0 z-50 lg:z-30 w-64 h-[100dvh] bg-white border-r border-slate-200 text-slate-600 flex flex-col justify-between shrink-0 font-sans select-none transform transition-transform duration-200 ease-in-out -translate-x-full lg:translate-x-0 lg:static lg:h-screen lg:sticky lg:top-0"
    :class="isMobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'">

    <!-- Brand Header -->
    <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between shrink-0">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                <i class="fa-solid fa-wallet text-base"></i>
            </div>
            <div>
                <h1 class="font-extrabold text-slate-900 text-base tracking-tight leading-tight">SmartClaim</h1>
                <p class="text-[10px] font-bold text-indigo-600 tracking-wider uppercase">AERO ART MANAGER PORTAL</p>
            </div>
        </div>

        <!-- Mobile Drawer Close Button -->
        <button type="button" @click="isMobileSidebarOpen = false"
            class="lg:hidden w-8 h-8 flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer"
            aria-label="Close navigation menu">
            <i class="fa-solid fa-xmark text-base"></i>
        </button>
    </div>

    <!-- Navigation Menu (Persistent Scrollbar Gutter to Prevent Width Jumps) -->
    <nav class="flex-1 px-4 py-4 space-y-1.5 overflow-y-auto text-xs font-semibold" style="scrollbar-gutter: stable;">

        <!-- 1. DASHBOARD -->
        <a href="{{ route('manager.dashboard') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('manager.dashboard') ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:bg-indigo-50/70 hover:text-indigo-700' }}">
            <i class="fa-solid fa-chart-pie text-sm w-4 text-center"></i>
            <span>Dashboard</span>
        </a>

        <!-- 2. CLAIMS VERIFICATION -->
        <a href="{{ route('manager.verification') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('manager.verification') ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:bg-indigo-50/70 hover:text-indigo-700' }}">
            <i class="fa-solid fa-file-circle-check text-sm w-4 text-center"></i>
            <span>Claims Verification</span>
        </a>

        <!-- 3. FLEET MANAGEMENT (DROPDOWN) -->
        <div x-data="{ open: {{ request()->is('manager/vehicles*') || request()->is('manager/vehicle*') || request()->routeIs('manager.vehicles*') || request()->routeIs('manager.vehicle_history*') ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open"
                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition-all duration-150 text-slate-600 hover:bg-slate-100 hover:text-slate-900 cursor-pointer"
                :class="open ? 'text-slate-900 font-bold bg-slate-100/70' : ''">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-car-side text-sm w-4 text-center"></i>
                    <span>Fleet Management</span>
                </div>
                <i class="fa-solid fa-chevron-down text-[10px] transition-transform duration-200"
                    :class="open ? 'rotate-180 text-slate-900' : 'text-slate-400'"></i>
            </button>

            <div x-show="open" x-cloak
                x-transition:enter="transition-all ease-out duration-200"
                x-transition:enter-start="opacity-0 -translate-y-1"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition-all ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 -translate-y-1">
                <div class="pl-7 pr-2 pt-1 pb-1.5 space-y-1">
                    <a href="{{ route('manager.vehicles') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.vehicles*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-id-card-clip text-[11px] mr-2"></i> Fleet & Verification
                    </a>
                    <a href="{{ route('manager.vehicle_history') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.vehicle_history*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-clock-rotate-left text-[11px] mr-2"></i> Trip & Usage History
                    </a>
                </div>
            </div>
        </div>

        <!-- 4. ADMINISTRATION (DROPDOWN) -->
        <div x-data="{ open: {{ request()->is('manager/user*') || request()->is('manager/expense*') || request()->is('manager/mileage*') || request()->is('manager/audit*') || request()->routeIs('manager.user_management*') || request()->routeIs('manager.expense_policies*') || request()->routeIs('manager.expense_categories*') || request()->routeIs('manager.mileage_rates*') || request()->routeIs('manager.audit_logs*') || request()->routeIs('manager.audit_reasons*') ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open"
                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition-all duration-150 text-slate-600 hover:bg-slate-100 hover:text-slate-900 cursor-pointer"
                :class="open ? 'text-slate-900 font-bold bg-slate-100/70' : ''">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-sliders text-sm w-4 text-center"></i>
                    <span>Administration</span>
                </div>
                <i class="fa-solid fa-chevron-down text-[10px] transition-transform duration-200"
                    :class="open ? 'rotate-180 text-slate-900' : 'text-slate-400'"></i>
            </button>

            <div x-show="open" x-cloak
                x-transition:enter="transition-all ease-out duration-200"
                x-transition:enter-start="opacity-0 -translate-y-1"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition-all ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 -translate-y-1">
                <div class="pl-7 pr-2 pt-1 pb-1.5 space-y-1">
                    <a href="{{ route('manager.user_management') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.user_management*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-users-gear text-[11px] mr-2"></i> User Management
                    </a>
                    <a href="{{ route('policy.index') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('policy.index') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-calendar-check text-[11px] mr-2"></i> Company Policy & Date Rules
                    </a>
                    <a href="{{ route('manager.expense_policies') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.expense_policies*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-shield-halved text-[11px] mr-2"></i> Expense Policies & Caps
                    </a>
                    <a href="{{ route('manager.expense_categories') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.expense_categories*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-tags text-[11px] mr-2"></i> Expense Categories
                    </a>
                    <a href="{{ route('manager.mileage_rates') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.mileage_rates*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-gauge text-[11px] mr-2"></i> Mileage Rates
                    </a>
                    <a href="{{ route('manager.audit_logs') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.audit_logs*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-list-check text-[11px] mr-2"></i> Audit Logs
                    </a>
                    <a href="{{ route('manager.audit_reasons') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.audit_reasons*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-clipboard-question text-[11px] mr-2"></i> Audit Exception Codes
                    </a>
                </div>
            </div>
        </div>

        <!-- 5. AI & SYSTEM HEALTH (DROPDOWN) -->
        <div x-data="{ open: {{ request()->is('manager/model-evaluation*') || request()->is('manager/ai-feedback*') || request()->routeIs('manager.model-evaluation*') || request()->routeIs('manager.ai_feedback*') ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open"
                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition-all duration-150 text-slate-600 hover:bg-slate-100 hover:text-slate-900 cursor-pointer"
                :class="open ? 'text-slate-900 font-bold bg-slate-100/70' : ''">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-microchip text-sm w-4 text-center"></i>
                    <span>AI & System Health</span>
                </div>
                <i class="fa-solid fa-chevron-down text-[10px] transition-transform duration-200"
                    :class="open ? 'rotate-180 text-slate-900' : 'text-slate-400'"></i>
            </button>

            <div x-show="open" x-cloak
                x-transition:enter="transition-all ease-out duration-200"
                x-transition:enter-start="opacity-0 -translate-y-1"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition-all ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 -translate-y-1">
                <div class="pl-7 pr-2 pt-1 pb-1.5 space-y-1">
                    <a href="{{ route('manager.model-evaluation') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.model-evaluation*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-chart-line text-[11px] mr-2"></i> Model Benchmark
                    </a>
                    <a href="{{ route('manager.ai_feedback') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.ai_feedback*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-brain text-[11px] mr-2"></i> Active Learning Ledger
                    </a>
                </div>
            </div>
        </div>

        <!-- 6. PRICE INTELLIGENCE -->
        <a href="{{ route('manager.price_intelligence') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-all duration-150 {{ request()->routeIs('manager.price_intelligence') ? 'bg-slate-900 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
            <i class="fa-solid fa-scale-balanced text-sm w-4 text-center"></i>
            <span>Price Intelligence</span>
        </a>

        <!-- 7. REPORTS & BI ANALYTICS (DROPDOWN) -->
        <div x-data="{ open: {{ request()->is('manager/reports*') || request()->is('manager/sla*') || request()->routeIs('manager.reports*') ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open"
                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition-all duration-150 text-slate-600 hover:bg-slate-100 hover:text-slate-900 cursor-pointer"
                :class="open ? 'text-slate-900 font-bold bg-slate-100/70' : ''">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-chart-simple text-sm w-4 text-center"></i>
                    <span>Reports & BI Analytics</span>
                </div>
                <i class="fa-solid fa-chevron-down text-[10px] transition-transform duration-200"
                    :class="open ? 'rotate-180 text-slate-900' : 'text-slate-400'"></i>
            </button>

            <div x-show="open" x-cloak
                x-transition:enter="transition-all ease-out duration-200"
                x-transition:enter-start="opacity-0 -translate-y-1"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition-all ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 -translate-y-1">
                <div class="pl-7 pr-2 pt-1 pb-1.5 space-y-1">
                    <a href="{{ route('manager.reports') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.reports') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-chart-pie text-[11px] mr-2"></i> Overview
                    </a>
                    <a href="{{ route('manager.reports.sla_analytics') }}"
                        class="block px-3 py-2 rounded-lg transition-colors {{ request()->routeIs('manager.reports.sla_analytics*') ? 'text-slate-900 font-bold bg-slate-100' : 'text-slate-500 hover:text-slate-900 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-stopwatch text-[11px] mr-2"></i> SLA & Approval Velocity
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Bottom Actions -->
    <div class="p-4 pb-6 border-t border-slate-100 space-y-1.5 text-xs font-semibold shrink-0">
        @include('layouts.partials.pwa-install-button')

        <a href="{{ route('manager.profile') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition-colors {{ request()->routeIs('manager.profile') ? 'bg-emerald-50 text-emerald-800 font-bold border border-emerald-200' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
            <i class="fa-solid fa-user-gear text-sm w-4 text-center"></i>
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
