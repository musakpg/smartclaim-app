@extends('layouts.finance')

@section('title', 'SmartClaim - Finance Dashboard')

@section('content')
<div class="space-y-6">

    <!-- Page Title Header -->
    <div class="border-b border-slate-200 pb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl md:text-2xl font-black text-slate-900 tracking-tight">Finance Management Executive Dashboard</h1>
            <p class="text-xs md:text-sm text-slate-500">Executive summary of global financial claim operations for Aero Art Sdn Bhd.</p>
        </div>
        <div class="hidden lg:flex items-center gap-3">
            <x-system-clock />
        </div>
    </div>

    <!-- 4 KPI Metrics Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 md:gap-5">
        <!-- 1. Pending Audit Verification -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-1 truncate min-w-0 flex-1">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Pending Verification</span>
                <h3 class="text-xl md:text-2xl font-black text-amber-600 font-mono tracking-tight truncate">
                    {{ $pendingCount ?? 0 }} Claims
                </h3>
            </div>
            <div class="w-11 h-11 bg-amber-50 rounded-xl flex items-center justify-center border border-amber-100 shrink-0 ml-2">
                <i class="fa-solid fa-hourglass-half text-amber-600"></i>
            </div>
        </div>

        <!-- 2. Awaiting Payout -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-1 truncate min-w-0 flex-1">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Awaiting Payout</span>
                <h3 class="text-xl md:text-2xl font-black text-teal-600 font-mono tracking-tight truncate">
                    {{ $approvedCount ?? 0 }} Claims
                </h3>
            </div>
            <div class="w-11 h-11 bg-teal-50 rounded-xl flex items-center justify-center border border-teal-100 shrink-0 ml-2">
                <i class="fa-solid fa-clock-rotate-left text-teal-600"></i>
            </div>
        </div>

        <!-- 3. Total Reimbursed / Settled -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-1 truncate min-w-0 flex-1">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Reimbursed / Paid</span>
                <h3 class="text-xl md:text-2xl font-black text-emerald-600 font-mono tracking-tight truncate">
                    {{ $reimbursedCount ?? 0 }} Claims
                </h3>
            </div>
            <div class="w-11 h-11 bg-emerald-50 rounded-xl flex items-center justify-center border border-emerald-100 shrink-0 ml-2">
                <i class="fa-solid fa-circle-check text-emerald-600"></i>
            </div>
        </div>

        <!-- 4. Total Rejected Logs -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-1 truncate min-w-0 flex-1">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Total Rejected</span>
                <h3 class="text-xl md:text-2xl font-black text-rose-600 font-mono tracking-tight truncate">
                    {{ $rejectedCount ?? 0 }} Logs
                </h3>
            </div>
            <div class="w-11 h-11 bg-rose-50 rounded-xl flex items-center justify-center border border-rose-100 shrink-0 ml-2">
                <i class="fa-solid fa-circle-xmark text-rose-600"></i>
            </div>
        </div>
    </div>

    <!-- Monthly Trends Chart -->
    <div class="bg-white p-4 sm:p-6 rounded-2xl border border-slate-100 shadow-sm">
        <h3 class="text-xs md:text-sm font-bold text-slate-800 mb-4 flex items-center gap-2">
            <i class="fa-solid fa-wave-square text-emerald-600"></i> Monthly Approved & Disbursed Expense Trends (2026)
        </h3>
        <div class="relative w-full h-[220px] md:h-[260px]">
            <canvas id="dashboardQuickLineChart"></canvas>
        </div>
    </div>

    <!-- 3-Card Finance Module Overview Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 md:gap-5">
        <!-- 1. Claims Auditing Queue -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="min-w-0">
                    <h3 class="text-xs md:text-sm font-bold text-slate-900 truncate">Claims Auditing</h3>
                    <p class="text-[11px] text-slate-400">{{ $auditingCount ?? 0 }} pending review</p>
                </div>
                <a href="{{ route('finance.auditing', ['status' => 'Pending']) }}" class="text-xs font-bold text-emerald-600 hover:text-emerald-700 hover:underline shrink-0">See more &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($auditingPreview ?? [] as $item)
                    <div class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-bold text-slate-800 truncate">CLM-{{ $item->claim_id }} &middot; {{ $item->user->name ?? 'Staff' }}</p>
                            <p class="text-[11px] text-slate-400 truncate">{{ $item->claim_type === 'Mileage' ? ($item->title ?? 'Mileage Claim') : ($item->merchant_name ?? 'Receipt') }}</p>
                        </div>
                        <span class="font-mono font-bold text-slate-900 shrink-0">RM {{ number_format((float)$item->amount, 2) }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-400">Auditing queue is clear.</p>
                @endforelse
            </div>
        </div>

        <!-- 2. Payment Disbursement Ready -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="min-w-0">
                    <h3 class="text-xs md:text-sm font-bold text-slate-900 truncate">Disbursement Ready</h3>
                    <p class="text-[11px] text-emerald-700 font-semibold font-mono">{{ $disbursementReadyCount ?? 0 }} ready &middot; RM {{ number_format((float)($disbursementReadyTotal ?? 0), 2) }}</p>
                </div>
                <a href="{{ route('finance.disbursement') }}" class="text-xs font-bold text-emerald-600 hover:text-emerald-700 hover:underline shrink-0">See more &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($disbursementReadyPreview ?? [] as $item)
                    <div class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-bold text-slate-800 truncate">CLM-{{ $item->claim_id }} &middot; {{ $item->user->name ?? 'Staff' }}</p>
                            <p class="text-[11px] text-slate-400 truncate">{{ $item->claim_type === 'Mileage' ? ($item->title ?? 'Mileage Claim') : ($item->merchant_name ?? 'Receipt') }}</p>
                        </div>
                        <span class="font-mono font-bold text-emerald-700 shrink-0">RM {{ number_format((float)$item->amount, 2) }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-400">No approved claims awaiting payout.</p>
                @endforelse
            </div>
        </div>

        <!-- 3. Cash Advance Reconciliation -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="min-w-0">
                    <h3 class="text-xs md:text-sm font-bold text-slate-900 truncate">Cash Advance Reconciliation</h3>
                    <p class="text-[11px] text-amber-700 font-semibold font-mono">{{ $cashAdvanceReconciliationCount ?? 0 }} open &middot; RM {{ number_format((float)($cashAdvanceOutstandingTotal ?? 0), 2) }}</p>
                </div>
                <a href="{{ route('finance.cash-advances.index') }}" class="text-xs font-bold text-emerald-600 hover:text-emerald-700 hover:underline shrink-0">See more &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($cashAdvancePreview ?? [] as $adv)
                    <div class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-bold text-slate-800 truncate">ADV-{{ $adv->advance_id }} &middot; {{ $adv->user->name ?? 'Staff' }}</p>
                            <p class="text-[11px] text-slate-400 truncate">{{ $adv->title ?? $adv->purpose }}</p>
                        </div>
                        <span class="font-mono font-bold text-amber-700 shrink-0">RM {{ number_format((float)$adv->remaining_balance, 2) }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-400">No unsettled staff floats.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Latest Submitted Claims Queue -->
    <div class="bg-white p-4 sm:p-6 rounded-2xl border border-slate-100 shadow-sm space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3 gap-2">
            <div class="space-y-0.5">
                <h3 class="text-xs md:text-sm font-bold text-slate-800">
                    <i class="fa-solid fa-list-ol text-slate-400 mr-1"></i> Latest Submitted Claims Queue
                </h3>
                <p class="text-[11px] text-slate-400 hidden sm:block">Queue records fetched natively across local data repositories.</p>
            </div>
            <a href="{{ route('finance.auditing') }}?status=Pending"
                class="text-[11px] md:text-xs font-bold text-emerald-600 hover:underline shrink-0">Open Auditing Workspace →</a>
        </div>

        <div class="overflow-x-auto -mx-4 px-4 md:mx-0 md:px-0">
            <table class="w-full text-left border-collapse text-xs min-w-[600px] sm:min-w-full">
                <thead>
                    <tr class="border-b border-slate-100 text-slate-400 font-bold tracking-wide uppercase bg-slate-50/50 rounded-xl">
                        <th class="py-3 px-4">Employee</th>
                        <th class="py-3 px-4">Claim ID</th>
                        <th class="py-3 px-4">Particulars</th>
                        <th class="py-3 px-4 text-right">Amount</th>
                        <th class="py-3 px-4 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50 text-slate-700 font-medium">
                    @forelse(($claims ?? [])->take(5) as $claim)
                        <tr class="hover:bg-slate-50/60 transition-all">
                            <td class="py-3.5 px-4 font-bold text-slate-900 whitespace-nowrap">
                                {{ $claim->user->name ?? 'Staff' }}
                            </td>
                            <td class="py-3.5 px-4 font-mono text-slate-400 whitespace-nowrap">
                                CLM-{{ $claim->claim_id }}
                            </td>
                            <td class="py-3.5 px-4 font-bold text-slate-950 truncate max-w-[160px]"
                                title="{{ $claim->merchant_name }}">
                                {{ $claim->claim_type === 'Mileage' ? ($claim->title ?? 'Travel Allowance Claim') : $claim->merchant_name }}
                            </td>
                            <td class="py-3.5 px-4 text-right font-black text-slate-900 whitespace-nowrap font-mono">
                                RM {{ number_format($claim->amount, 2) }}
                            </td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-full font-bold text-[10px] uppercase tracking-wide
                                    {{ $claim->status === 'Reimbursed' ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' : '' }}
                                    {{ $claim->status === 'Approved' ? 'bg-teal-50 text-teal-700 border border-teal-200' : '' }}
                                    {{ $claim->status === 'Pre-Approved' ? 'bg-blue-50 text-blue-700 border border-blue-200' : '' }}
                                    {{ $claim->status === 'Pending' ? 'bg-amber-50 text-amber-700 border border-amber-200' : '' }}
                                    {{ $claim->status === 'Rejected' ? 'bg-rose-50 text-rose-700 border border-rose-200' : '' }}">
                                    {{ $claim->status }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center">
                                <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                                    <div class="w-14 h-14 bg-slate-100 rounded-2xl flex items-center justify-center text-slate-400 mb-3 border border-slate-200/60 shadow-inner">
                                        <i class="fa-solid fa-inbox text-2xl"></i>
                                    </div>
                                    <h4 class="text-sm font-bold text-slate-800">Queue Empty</h4>
                                    <p class="text-xs text-slate-400 mt-1 text-center">No recent claims awaiting audit in the queue.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener("DOMContentLoaded", function () {
        const realDashboardLineData = @json($dashboardLineData ?? array_fill(0, 12, 0));

        const ctxDashboardLine = document.getElementById('dashboardQuickLineChart').getContext('2d');
        new Chart(ctxDashboardLine, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Approved & Disbursed Expenses (RM)',
                    data: realDashboardLineData,
                    borderColor: '#059669',
                    backgroundColor: 'rgba(5, 150, 105, 0.06)',
                    borderWidth: 2.5,
                    tension: 0.35,
                    pointBackgroundColor: '#059669',
                    pointHoverRadius: 6,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { size: 9 } } },
                    x: { grid: { display: false }, ticks: { font: { size: 9 } } }
                }
            }
        });
    });
</script>
@endpush
@endsection
