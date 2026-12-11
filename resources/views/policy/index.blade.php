<!-- Comment: Dynamic Company Policy & Expense Eligibility Workspace -->
<!DOCTYPE html>
<html lang="en" x-data="{ isMobileSidebarOpen: false }">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartClaim - Company Policy & Guidelines</title>
    @include('layouts.partials.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
</head>

<body class="bg-[#f8fafc] text-[#1e293b] font-sans antialiased"
    :class="isMobileSidebarOpen ? 'overflow-hidden lg:overflow-auto' : ''">
    @include('layouts.partials.demo-banner')


    <div class="min-h-screen flex flex-col lg:flex-row">

        <!-- Role-specific navigation -->
        @if(strtolower(auth()->user()->role ?? '') === 'manager')
            @include('layouts.partials.manager-sidebar')
        @else
            @include('layouts.partials.staff-sidebar')
        @endif

        <!-- Main Workspace Area -->
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">



            <main class="flex-1 w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6 space-y-6 overflow-y-auto pb-28 md:pb-8">

                <!-- Header Section -->
                <div class="border-b border-slate-200 pb-5">
                    <h1 class="text-xl md:text-2xl font-black text-slate-900 tracking-tight">Company Policy & Guidelines
                    </h1>
                    <p class="text-xs md:text-sm text-slate-500">Aero Art Sdn Bhd Corporate Expense Eligibility Rates &
                        Maximum Budget Ceilings.</p>
                </div>

                <!-- Claim date validity and handling rules -->
                <section class="bg-blue-50/70 p-5 md:p-6 rounded-3xl border border-blue-100 shadow-xs space-y-4" aria-labelledby="claim-date-rules-title">
                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 border-b border-blue-100 pb-3">
                        <div>
                            <h2 id="claim-date-rules-title" class="text-sm font-bold text-slate-800 flex items-center gap-2">
                                <i class="fa-solid fa-calendar-check text-blue-600"></i> Claim Date Validity & Handling
                            </h2>
                            <p class="mt-1 text-xs text-slate-600">The default claim window is {{ $defaultValidityDays }} days{{ $defaultValidityDays == 90 ? ' (about 3 months)' : '' }}. Claims dated in the future, missing a transaction date, or older than the applicable window follow the handling choice shown for their category.</p>
                        </div>
                        @if(strtolower(auth()->user()->role ?? '') === 'manager')
                            <a href="{{ route('manager.expense_policies') }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-blue-200 bg-white px-3 py-2 text-xs font-bold text-blue-800 hover:bg-blue-100 whitespace-nowrap">
                                <i class="fa-solid fa-sliders"></i> Configure policy settings
                            </a>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-[11px] font-semibold text-slate-600 border border-blue-100"><i class="fa-solid fa-eye text-blue-500"></i> Read-only policy</span>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        <div class="rounded-2xl bg-white border border-blue-100 p-3"><strong class="block text-slate-800">Expired date</strong><span class="text-slate-600">A transaction outside the category's validity window.</span></div>
                        <div class="rounded-2xl bg-white border border-blue-100 p-3"><strong class="block text-slate-800">Future date</strong><span class="text-slate-600">A transaction date later than today.</span></div>
                        <div class="rounded-2xl bg-white border border-blue-100 p-3"><strong class="block text-slate-800">Missing date</strong><span class="text-slate-600">A claim with no transaction date recorded.</span></div>
                    </div>

                    <div class="overflow-x-auto rounded-2xl border border-blue-100 bg-white">
                        <table class="w-full min-w-[560px] text-left text-xs">
                            <thead class="bg-blue-50 text-slate-600"><tr><th class="px-4 py-3 font-bold">Category</th><th class="px-4 py-3 font-bold">Validity period</th><th class="px-4 py-3 font-bold">When the date is expired, future or missing</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($expensePolicies as $policy)
                                    <tr>
                                        <td class="px-4 py-3 font-semibold text-slate-800">{{ $policy->category->name ?? 'Unknown Category' }}</td>
                                        <td class="px-4 py-3 font-mono font-bold text-slate-700">{{ $policy->validity_days }} days</td>
                                        <td class="px-4 py-3 text-slate-700">
                                            @if($policy->date_violation_action === 'block')
                                                Block claim submission
                                            @elseif($policy->date_violation_action === 'ignore')
                                                Accept without a date warning
                                            @else
                                                Flag for review
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="px-4 py-4 text-slate-600">Default handling: {{ $defaultDateViolationAction === 'block' ? 'block submission' : ($defaultDateViolationAction === 'ignore' ? 'accept without a warning' : 'flag for review') }}.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="text-[11px] text-slate-500">These date rules do not change the status of an existing claim by themselves. Claims set to Flag for review are sent for human review.</p>
                </section>

                <!-- 1. DYNAMIC MILEAGE CLAIM RATES (EXACT 2-CARD GRID) -->
                <div class="bg-white p-5 md:p-6 rounded-3xl border border-slate-200/60 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                            <i class="fa-solid fa-route text-blue-600"></i> Mileage Claim Rates
                        </h3>
                        <span
                            class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2.5 py-1 rounded-full uppercase tracking-wider">
                            <i class="fa-solid fa-satellite-dish mr-1"></i> Live Rates
                        </span>
                    </div>

                    <p class="text-xs text-slate-500 leading-relaxed">
                        Mileage claims are calculated dynamically based on entered destination routes. Discrepancies
                        exceeding Google Maps tolerance thresholds will be flagged for audit review.
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                        @php
                            $car = $mileageRates->firstWhere(fn($r) => strtolower($r->vehicle_type ?? '') === 'car');
                            $motor = $mileageRates->firstWhere(fn($r) => strtolower($r->vehicle_type ?? '') === 'motorcycle');

                            $carRateVal = $car->rate_per_km ?? 0.60;
                            $motorRateVal = $motor->rate_per_km ?? 0.30;
                        @endphp

                        <!-- 1. Car Rate Card -->
                        <div
                            class="p-4 rounded-2xl border border-indigo-100 bg-indigo-50/50 flex items-center justify-between gap-4 text-xs text-indigo-950">
                            <div class="truncate">
                                <span class="font-bold text-indigo-900 block mb-0.5 truncate">
                                    <i class="fa-solid fa-car text-indigo-600 mr-1.5"></i> Car Rate
                                </span>
                                <span class="text-slate-500 text-[11px] block truncate">Official business travel
                                    purposes</span>
                            </div>
                            <span class="text-base md:text-lg font-black font-mono whitespace-nowrap text-indigo-600">
                                RM {{ number_format($carRateVal, 2) }} <span
                                    class="text-[10px] text-slate-400 font-bold">/ KM</span>
                            </span>
                        </div>

                        <!-- 2. Motorcycle Rate Card -->
                        <div
                            class="p-4 rounded-2xl border border-orange-100 bg-orange-50/50 flex items-center justify-between gap-4 text-xs text-orange-950">
                            <div class="truncate">
                                <span class="font-bold text-orange-900 block mb-0.5 truncate">
                                    <i class="fa-solid fa-motorcycle text-orange-600 mr-1.5"></i> Motorcycle Rate
                                </span>
                                <span class="text-slate-500 text-[11px] block truncate">On-site logistics &
                                    dispatch</span>
                            </div>
                            <span class="text-base md:text-lg font-black font-mono whitespace-nowrap text-orange-600">
                                RM {{ number_format($motorRateVal, 2) }} <span
                                    class="text-[10px] text-slate-400 font-bold">/ KM</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- 2. DYNAMIC RECEIPT CATEGORIES & BUDGET CAPS (FROM EXPENSE POLICIES) -->
                <div class="bg-white p-5 md:p-6 rounded-3xl border border-slate-200/60 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                            <i class="fa-solid fa-shield-halved text-emerald-600"></i> Category Spending Limits & Caps
                        </h3>
                        <span class="text-[10px] font-bold text-slate-400 font-mono uppercase">
                            AI Enforced
                        </span>
                    </div>

                    <p class="text-xs text-slate-500 leading-relaxed">
                        Every receipt claim is audited against corporate policy ceilings configured by Aero Art Sdn Bhd
                        management. Claims exceeding these limits will trigger verification warnings.
                    </p>

                    <div class="divide-y divide-slate-100 text-xs font-medium">
                        @forelse($expensePolicies as $policy)
                            <div class="py-4 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                                <div>
                                    <span class="font-bold text-slate-900 block text-sm">{{ $policy->category->name ?? 'Unknown Category' }}</span>
                                    <p class="text-[11px] text-slate-400 mt-0.5">
                                        {{ $policy->description ?? 'Standard corporate reimbursement guidelines apply.' }}
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 sm:self-center shrink-0">
                                    @if($policy->max_single_claim_limit > 0)
                                        <span
                                            class="px-3 py-1 bg-slate-100 border border-slate-200 rounded-xl text-slate-800 font-mono font-bold text-xs">
                                            Single Max: RM {{ number_format($policy->max_single_claim_limit, 2) }}
                                        </span>
                                    @endif

                                    @if($policy->monthly_budget_cap > 0)
                                        <span
                                            class="px-3 py-1 bg-blue-50 border border-blue-100 text-blue-700 font-mono font-bold text-xs">
                                            Monthly Cap: RM {{ number_format($policy->monthly_budget_cap, 2) }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="py-6 text-center text-slate-400">
                                <i class="fa-solid fa-file-circle-check text-2xl mb-1 text-slate-300 block"></i>
                                Standard company expense policies apply to all claim entries.
                            </div>
                        @endforelse
                    </div>
                </div>

                <!-- Compliance Notice -->
                <div
                    class="bg-slate-900/5 p-4 rounded-2xl border border-slate-100 text-xs text-slate-500 space-y-1.5 leading-relaxed">
                    <p class="font-bold text-slate-800 uppercase text-[10px] tracking-wider flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-info text-blue-500"></i> Audit Compliance Notice
                    </p>
                    <p class="text-[11px] text-slate-500">
                        Multipliers and caps configured here are synchronized in real time with the executive portal.
                        Historical claim records logged in <strong>Approved</strong> matrices remain protected to
                        guarantee audit ledger integrity.
                    </p>
                </div>

            </main>
        </div>
    </div>
    @include('layouts.partials.bottom-nav')
</body>

</html>
