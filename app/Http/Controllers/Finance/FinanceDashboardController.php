<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\User;
use App\Models\CashAdvance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinanceDashboardController extends Controller
{
    /**
     * Display Finance Auditor dashboard overview.
     */
    public function financeIndex()
    {
        $isDemo = (bool) (auth()->user()->is_demo ?? false);
        $claimsQuery = Claim::with(['items', 'user', 'auditLogs.user'])->orderBy('created_at', 'desc');

        if ($isDemo) {
            $claimsQuery->where('is_demo', true);
        } else {
            $claimsQuery->where(function ($q) {
                $q->where('is_demo', false)->orWhereNull('is_demo');
            });
        }
        $claims = $claimsQuery->take(100)->get();

        $countQuery = Claim::query();
        if ($isDemo) {
            $countQuery->where('is_demo', true);
        } else {
            $countQuery->where(function ($q) {
                $q->where('is_demo', false)->orWhereNull('is_demo');
            });
        }

        $pendingCount = (clone $countQuery)->where('status', 'Pending')->count();
        $preApprovedCount = (clone $countQuery)->where('status', 'Pre-Approved')->count();
        $approvedCount = (clone $countQuery)->where('status', 'Approved')->count();
        $reimbursedCount = (clone $countQuery)->where('status', 'Reimbursed')->count();
        $rejectedCount = (clone $countQuery)->where('status', 'Rejected')->count();

        $totalApprovedFundsCount = (clone $countQuery)->whereIn('status', ['Approved', 'Reimbursed'])->count();
        $totalApprovedFundsSum = (clone $countQuery)->whereIn('status', ['Approved', 'Reimbursed'])->sum('amount');

        $currentYear = Carbon::now()->year;
        $monthlyExpensesQuery = DB::table('claims')
            ->select(DB::raw('MONTH(created_at) as month'), DB::raw('SUM(amount) as total_amount'))
            ->whereYear('created_at', $currentYear)
            ->whereIn('status', ['Approved', 'Reimbursed']);
        
        if ($isDemo) {
            $monthlyExpensesQuery->where('is_demo', true);
        } else {
            $monthlyExpensesQuery->where(function ($q) {
                $q->where('is_demo', false)->orWhereNull('is_demo');
            });
        }

        $monthlyExpenses = $monthlyExpensesQuery->groupBy(DB::raw('MONTH(created_at)'))
            ->orderBy('month', 'asc')
            ->pluck('total_amount', 'month')
            ->toArray();

        $dashboardLineData = [];
        for ($m = 1; $m <= 12; $m++) {
            $dashboardLineData[] = isset($monthlyExpenses[$m]) ? (float) $monthlyExpenses[$m] : 0.0;
        }

        $auditBase = (clone $countQuery)->whereIn('status', ['Pending', 'Pre-Approved']);
        $auditingPreview = (clone $auditBase)->with('user')->latest('updated_at')->take(3)->get();
        $auditingCount = (clone $auditBase)->count();
        $readyBase = (clone $countQuery)->where('status', 'Approved');
        $disbursementReadyPreview = (clone $readyBase)->with('user')->latest('updated_at')->take(3)->get();
        $disbursementReadyCount = (clone $readyBase)->count();
        $disbursementReadyTotal = (float) (clone $readyBase)->sum('amount');
        $openAdvancesQuery = CashAdvance::query()
            ->whereIn('status', ['DISBURSED_ACTIVE', 'PARTIALLY_RECONCILED'])
            ->where('remaining_balance', '>', 0)
            ->whereHas('user', fn ($q) => $q->where('is_demo', $isDemo));
        $cashAdvanceReconciliationCount = (clone $openAdvancesQuery)->count();
        $cashAdvanceOutstandingTotal = (float) (clone $openAdvancesQuery)->sum('remaining_balance');
        $cashAdvancePreview = (clone $openAdvancesQuery)->with('user')->orderByDesc('remaining_balance')->take(3)->get();

        return view('finance.dashboard', compact(
            'claims',
            'pendingCount',
            'preApprovedCount',
            'approvedCount',
            'reimbursedCount',
            'totalApprovedFundsCount',
            'totalApprovedFundsSum',
            'rejectedCount',
            'dashboardLineData',
            'auditingPreview', 'auditingCount',
            'disbursementReadyPreview', 'disbursementReadyCount', 'disbursementReadyTotal',
            'cashAdvancePreview', 'cashAdvanceReconciliationCount', 'cashAdvanceOutstandingTotal'
        ));
    }

    /**
     * Compute organization-wide transaction records for Finance BI statistics.
     */
    public function financeReportsIndex(Request $request)
    {
        $year = $request->input('year', date('Y'));

        $totalApprovedFundsRM = Claim::whereYear('created_at', $year)->whereIn('status', ['Approved', 'Reimbursed'])->sum('amount');
        $totalPendingFundsRM = Claim::whereYear('created_at', $year)->whereIn('status', ['Pending', 'Pre-Approved'])->sum('amount');
        $totalProcessedCount = Claim::whereYear('created_at', $year)->whereIn('status', ['Approved', 'Reimbursed'])->count();

        $monthlyExpenses = DB::table('claims')
            ->select(DB::raw('MONTH(created_at) as month'), DB::raw('SUM(amount) as total_amount'))
            ->whereYear('created_at', $year)
            ->whereIn('status', ['Approved', 'Reimbursed'])
            ->groupBy(DB::raw('MONTH(created_at)'))
            ->orderBy('month', 'asc')
            ->pluck('total_amount', 'month')
            ->toArray();

        $chartLineData = [];
        for ($m = 1; $m <= 12; $m++) {
            $chartLineData[] = isset($monthlyExpenses[$m]) ? (float) $monthlyExpenses[$m] : 0.0;
        }

        $merchantTraffic = DB::table('claims')
            ->select('merchant_name', DB::raw('count(*) as total_claims'), DB::raw('SUM(amount) as total_spent'))
            ->whereYear('created_at', $year)
            ->whereNotNull('merchant_name')
            ->where('merchant_name', '!=', '')
            ->whereIn('status', ['Approved', 'Reimbursed'])
            ->groupBy('merchant_name')
            ->orderByDesc('total_spent')
            ->limit(5)
            ->get();

        $merchantLabels = $merchantTraffic->pluck('merchant_name')->toArray();
        $merchantCounts = $merchantTraffic->pluck('total_spent')->map(fn($val) => (float) $val)->toArray();

        $categoryBreakdown = Claim::whereYear('created_at', $year)
            ->whereIn('status', ['Approved', 'Reimbursed'])
            ->select('predicted_category', DB::raw('SUM(amount) as total'))
            ->groupBy('predicted_category')
            ->get();

        $categoryLabels = $categoryBreakdown->pluck('predicted_category')->toArray();
        $categoryTotals = $categoryBreakdown->pluck('total')->map(fn($val) => (float) $val)->toArray();

        return view('finance.reports', compact(
            'year',
            'totalApprovedFundsRM',
            'totalPendingFundsRM',
            'totalProcessedCount',
            'chartLineData',
            'merchantLabels',
            'merchantCounts',
            'categoryLabels',
            'categoryTotals'
        ));
    }

    /**
     * Finance profile statistics view.
     */
    public function financeProfileIndex()
    {
        $totalBatchesSettled = Claim::where('status', 'Reimbursed')->count();
        $recentVolume = Claim::where('status', 'Reimbursed')
            ->whereMonth('updated_at', now()->month)
            ->sum('amount');

        return view('finance.profile', compact('totalBatchesSettled', 'recentVolume'));
    }

    /**
     * Finance staff directory view.
     */
    public function financeStaffDirectoryIndex()
    {
        $staffMembers = User::where('role', 'staff')
            ->orWhereNull('role')
            ->orderBy('name', 'asc')
            ->get();

        return view('finance.staff_directory', compact('staffMembers'));
    }
}
