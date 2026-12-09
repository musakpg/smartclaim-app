@extends('layouts.manager')

@section('title', 'SmartClaim - Manager Analytics Command')

@section('content')
<div class="space-y-6">

    <div class="border-b border-slate-200 pb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl md:text-2xl font-black text-slate-900 tracking-tight">Manager BI Dashboard</h1>
            <p class="text-xs md:text-sm text-slate-500">Real-time organizational expenditure metrics,
                operational data charts, and institutional sign-off summaries.</p>
        </div>
        <div class="hidden lg:flex items-center gap-3">
            <x-system-clock />
        </div>
    </div>

    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between text-xs text-slate-500 pb-2 font-medium border-b border-slate-100">
        <div>Welcome back, <span class="font-bold text-slate-800">Executive Manager</span></div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 md:gap-5">
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-0.5 min-w-0 flex-1 truncate">
                <span class="text-[9px] md:text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Pending Sign-off</span>
                <h3 class="text-base md:text-xl font-bold text-amber-600 tracking-tight truncate font-mono">
                    {{ $preApprovedCount ?? 0 }} Claims
                </h3>
            </div>
            <div class="w-9 h-9 md:w-11 md:h-11 bg-amber-50 rounded-xl flex items-center justify-center border border-amber-100 text-amber-600 shrink-0 ml-2">
                <i class="fa-solid fa-hourglass-half text-xs md:text-base"></i>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-0.5 min-w-0 flex-1 truncate">
                <span class="text-[9px] md:text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Accepted Review</span>
                <h3 class="text-base md:text-xl font-bold text-emerald-600 tracking-tight truncate font-mono">
                    {{ $approvedCount ?? 0 }} Claims
                </h3>
            </div>
            <div class="w-9 h-9 md:w-11 md:h-11 bg-emerald-50 rounded-xl flex items-center justify-center border border-emerald-100 text-emerald-600 shrink-0 ml-2">
                <i class="fa-solid fa-circle-check text-xs md:text-base"></i>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-0.5 min-w-0 flex-1 truncate">
                <span class="text-[9px] md:text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Rejected Review</span>
                <h3 class="text-base md:text-xl font-bold text-rose-600 tracking-tight truncate font-mono">
                    {{ $rejectedCount ?? 0 }} Claims
                </h3>
            </div>
            <div class="w-9 h-9 md:w-11 md:h-11 bg-rose-50 rounded-xl flex items-center justify-center border border-rose-100 text-rose-600 shrink-0 ml-2">
                <i class="fa-solid fa-circle-xmark text-xs md:text-base"></i>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 w-full flex items-center justify-between">
            <div class="space-y-0.5 min-w-0 flex-1 truncate">
                <span class="text-[9px] md:text-[11px] font-bold uppercase tracking-wider text-slate-400 block truncate">Total System Logs</span>
                <h3 class="text-base md:text-xl font-bold text-indigo-600 tracking-tight truncate font-mono">
                    {{ $totalReviewCount ?? 0 }} Records
                </h3>
            </div>
            <div class="w-9 h-9 md:w-11 md:h-11 bg-indigo-50 rounded-xl flex items-center justify-center border border-indigo-100 text-indigo-600 shrink-0 ml-2">
                <i class="fa-solid fa-database text-xs md:text-base"></i>
            </div>
        </div>
    </div>

    <div class="bg-white p-4 sm:p-6 rounded-2xl border border-slate-100 shadow-sm">
        <h3 class="text-xs md:text-sm font-bold text-slate-800 tracking-tight mb-4 flex items-center gap-2">
            <i class="fa-solid fa-chart-line text-indigo-600"></i> Monthly Approved Expense Trends (2026)
        </h3>
        <div class="relative w-full h-[240px] md:h-[300px]">
            <canvas id="managerBIChart"></canvas>
        </div>
    </div>

    <!-- 2x2 Executive Module Overview Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 md:gap-5">
        <!-- 1. Claims Verification Preview -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-file-circle-check text-xs"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs md:text-sm font-bold text-slate-900 truncate">Claims Verification</h3>
                        <p class="text-[11px] text-slate-400">{{ $verificationCount ?? 0 }} awaiting review</p>
                    </div>
                </div>
                <a href="{{ route('manager.verification') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 hover:underline shrink-0">See more &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($verificationPreview ?? [] as $item)
                    <div class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-bold text-slate-800 truncate">CLM-{{ $item->claim_id }} &middot; {{ $item->user->name ?? 'Staff' }}</p>
                            <p class="text-[11px] text-slate-400 truncate">{{ $item->claim_type === 'Mileage' ? ($item->title ?? 'Mileage Claim') : ($item->merchant_name ?? 'Receipt Claim') }}</p>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="font-mono font-bold text-slate-900 block">RM {{ number_format((float)$item->amount, 2) }}</span>
                            <span class="text-[10px] font-bold text-amber-600">{{ $item->status }}</span>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-400">No pending claims awaiting verification.</p>
                @endforelse
            </div>
        </div>

        <!-- 2. Fleet Management Preview -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-car-side text-xs"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs md:text-sm font-bold text-slate-900 truncate">Fleet Management</h3>
                        <p class="text-[11px] text-slate-400">{{ $fleetCount ?? 0 }} pending vehicle approval(s)</p>
                    </div>
                </div>
                <a href="{{ route('manager.vehicles') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 hover:underline shrink-0">See more &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($fleetPreview ?? [] as $veh)
                    <div class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-mono font-bold text-slate-900 truncate">{{ $veh->plate_number }} &middot; {{ $veh->brand_model }}</p>
                            <p class="text-[11px] text-slate-400 truncate">Owner: {{ $veh->user->name ?? 'Staff' }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 shrink-0">{{ $veh->approval_status }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-400">All personal fleet registrations are reviewed.</p>
                @endforelse
            </div>
        </div>

        <!-- 3. Cash Advances Preview -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-hand-holding-dollar text-xs"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs md:text-sm font-bold text-slate-900 truncate">Cash Advances</h3>
                        <p class="text-[11px] text-slate-400">{{ $cashAdvanceCount ?? 0 }} pending requisition(s)</p>
                    </div>
                </div>
                <a href="{{ route('manager.advances') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 hover:underline shrink-0">See more &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($cashAdvancePreview ?? [] as $adv)
                    <div class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-bold text-slate-800 truncate">ADV-{{ $adv->advance_id }} &middot; {{ $adv->user->name ?? 'Staff' }}</p>
                            <p class="text-[11px] text-slate-400 truncate">{{ $adv->title }}</p>
                        </div>
                        <span class="font-mono font-bold text-slate-900 shrink-0">RM {{ number_format((float)$adv->requested_amount, 2) }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-400">No pending cash advance requisitions.</p>
                @endforelse
            </div>
        </div>

        <!-- 4. AI Model Health Preview -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-brain text-xs"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs md:text-sm font-bold text-slate-900 truncate">AI Model Health</h3>
                        <p class="text-[11px] text-slate-400">Live unedited-field acceptance proxy</p>
                    </div>
                </div>
                <a href="{{ route('manager.model-evaluation') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 hover:underline shrink-0">See more &rarr;</a>
            </div>
            <div class="grid grid-cols-3 gap-2.5 text-center">
                <div class="p-3 rounded-xl bg-indigo-50/60 border border-indigo-100">
                    <span class="text-[10px] font-bold uppercase text-indigo-600 block">Unedited Proxy</span>
                    <strong class="text-base font-black font-mono text-indigo-900 block mt-0.5">{{ number_format((float)($aiHealthMetrics['unedited_field_acceptance_proxy'] ?? 0), 1) }}%</strong>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <span class="text-[10px] font-bold uppercase text-slate-500 block">Receipt Claims</span>
                    <strong class="text-base font-black font-mono text-slate-800 block mt-0.5">{{ $aiHealthMetrics['receipt_claim_count'] ?? 0 }}</strong>
                </div>
                <div class="p-3 rounded-xl bg-amber-50/60 border border-amber-100">
                    <span class="text-[10px] font-bold uppercase text-amber-700 block">Corrections</span>
                    <strong class="text-base font-black font-mono text-amber-800 block mt-0.5">{{ $aiHealthMetrics['category_correction_count'] ?? 0 }}</strong>
                </div>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener("DOMContentLoaded", function () {
        const ctx = document.getElementById('managerBIChart').getContext('2d');
        const realDatabaseData = @json($managerLineData ?? []);

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Total Approved Expenditures (RM)',
                    data: realDatabaseData,
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.05)',
                    borderWidth: 2.5,
                    tension: 0.3,
                    fill: true,
                    pointBackgroundColor: '#4f46e5',
                    pointHoverRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                let value = context.parsed.y || 0;
                                return ' Approved: RM ' + value.toFixed(2);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        ticks: {
                            font: { size: 9 },
                            callback: function (value) { return 'RM ' + value; }
                        }
                    },
                    x: { grid: { display: false }, ticks: { font: { size: 9 } } }
                }
            }
        });
    });
</script>
@endpush
@endsection
