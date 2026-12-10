<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Manager\ClaimVerificationController;
use App\Models\Claim;
use App\Models\ClaimAuditReason;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;

class ClaimAuditingController extends Controller
{
    /**
     * Display Finance auditing workbench and handle AJAX claims data queries.
     */
    public function index(Request $request)
    {
        $isDemo = (bool) (auth()->user()->is_demo ?? false);
        $claimsQuery = Claim::with(['items', 'user', 'vehicle', 'auditLogs.user'])->orderBy('created_at', 'desc');

        if ($isDemo) {
            $claimsQuery->where('is_demo', true);
        } else {
            $claimsQuery->where(function ($q) {
                $q->where('is_demo', false)->orWhereNull('is_demo');
            });
        }

        if ($request->wantsJson() || $request->ajax()) {
            $claims = $claimsQuery->get()->map(function ($c) {
                return array_merge($c->toArray(), [
                    'user_name' => $c->user->name ?? 'Unknown Staff',
                    'user_role' => $c->user->role ?? 'Staff',
                    'formatted_time' => $c->created_at->format('Y-m-d H:i'),
                    'items' => $c->items->toArray(),
                    'amount' => (float) $c->amount > 0 ? (float) $c->amount : (float) $c->calculated_amount,
                    'audit_logs' => $c->auditLogs->map(fn($log) => array_merge($log->toArray(), [
                        'user_name' => $log->user->name ?? 'System',
                        'user_role' => $log->user->role ?? 'System',
                    ]))->values()->toArray(),
                    'forensic_hash' => hash('sha256', $c->claim_id . $c->created_at . ((float) $c->amount > 0 ? (float) $c->amount : (float) $c->calculated_amount)),
                    'decision_summary' => app(\App\Services\ClaimReviewService::class)->summary($c),
                    'integrity_badges' => $this->integrityBadges($c),
                ]);
            });
            return response()->json($claims);
        }

        $activeType = $request->query('type', 'receipt');
        if ($activeType === 'mileage') {
            $claimsQuery->where(function ($q) {
                $q->where('claim_type', 'Mileage')
                  ->orWhere('merchant_name', 'like', '%Aero Art Transport%');
            });
        } else {
            $claimsQuery->where('claim_type', '!=', 'Mileage')
                ->where(function ($q) {
                    $q->whereNull('merchant_name')
                      ->orWhere('merchant_name', 'not like', '%Aero Art Transport%');
                });
        }

        $activeStatus = $request->query('status');
        if ($activeStatus && $activeStatus !== 'All') {
            $claimsQuery->where('status', $activeStatus);
        }

        $claims = $claimsQuery->paginate(10)->withQueryString();
        $claims->getCollection()->transform(function ($c) {
            $c->decision_summary = app(\App\Services\ClaimReviewService::class)->summary($c);
            $c->user_name = $c->user->name ?? 'Unknown Staff';
            $c->user_role = $c->user->role ?? 'Staff';
            $c->formatted_time = $c->created_at->format('Y-m-d H:i');
            $c->integrity_badges = $this->integrityBadges($c);
            return $c;
        });

        $countQuery = Claim::query();
        if ($isDemo) {
            $countQuery->where('is_demo', true);
        } else {
            $countQuery->where(function ($q) {
                $q->where('is_demo', false)->orWhereNull('is_demo');
            });
        }

        $pendingCount = (clone $countQuery)->where('status', 'Pending')->count();
        $approvedCount = (clone $countQuery)->where('status', 'Approved')->count();
        $rejectedCount = (clone $countQuery)->where('status', 'Rejected')->count();
        $preApprovedCount = (clone $countQuery)->where('status', 'Pre-Approved')->count();
        $reimbursedCount = (clone $countQuery)->where('status', 'Reimbursed')->count();

        $revisionReasons = ClaimAuditReason::revisions()->get();
        $rejectionReasons = ClaimAuditReason::rejections()->get();

        return view('finance.auditing', compact(
            'claims',
            'activeType',
            'activeStatus',
            'pendingCount',
            'approvedCount',
            'rejectedCount',
            'preApprovedCount',
            'reimbursedCount',
            'revisionReasons',
            'rejectionReasons'
        ));
    }

    /**
     * Delegate or execute status audit transitions from the finance desk.
     */
    public function updateStatus(Request $request, $id, ClaimVerificationController $verificationController)
    {
        return $verificationController->updateStatus($request, $id);
    }

    public function show($id)
    {
        $isDemo = (bool) (auth()->user()->is_demo ?? false);
        $claim = Claim::with(['items', 'user', 'vehicle', 'auditLogs.user'])->findOrFail($id);
        if ((bool) $claim->is_demo !== $isDemo) abort(404);
        return response()->json(array_merge($claim->toArray(), [
            'integrity_badges' => $this->integrityBadges($claim),
        ]));
    }

    private function integrityBadges(Claim $claim): array
    {
        $path = $claim->receipt_image_path;
        if (!$path || $path === 'receipts/default.png') {
            $sha = ['state' => 'missing', 'label' => 'Proof missing'];
        } elseif (!Storage::disk('private')->exists($path)) {
            $sha = ['state' => 'missing', 'label' => 'Stored proof missing'];
        } elseif (empty($claim->receipt_image_hash)) {
            $sha = ['state' => 'unknown', 'label' => 'Legacy hash unavailable'];
        } else {
            $actualHash = hash('sha256', Storage::disk('private')->get($path));
            $matched = hash_equals((string) $claim->receipt_image_hash, $actualHash);
            $sha = ['state' => $matched ? 'verified' : 'mismatch', 'label' => $matched ? 'SHA-256 Verified' : 'Hash Mismatch'];
        }

        $flags = is_array($claim->fraud_flags) ? $claim->fraud_flags : [];
        $soft = collect($flags)->firstWhere('flag_type', 'SOFT_DUPLICATE_CANDIDATE');
        $softChecked = collect($flags)->contains(fn ($flag) => ($flag['flag_type'] ?? null) === 'SOFT_DUPLICATE_CHECKED');
        $softBadge = $soft
            ? ['state' => 'warning', 'label' => 'Soft-Duplicate Warning', 'matched_claim_id' => $soft['matched_claim_id'] ?? null]
            : ['state' => $softChecked ? 'clear' : 'unknown', 'label' => $softChecked ? 'No soft duplicate found' : 'Legacy check unavailable', 'matched_claim_id' => null];

        if ($claim->claim_type !== 'Mileage') {
            $mileage = ['state' => 'not_applicable', 'label' => 'Not a mileage claim'];
        } elseif (!$claim->vehicle) {
            $mileage = ['state' => 'unknown', 'label' => 'Vehicle record unavailable'];
        } elseif (collect($flags)->contains(fn ($flag) => ($flag['flag_type'] ?? null) === 'MILEAGE_DISTANCE_UNVERIFIED')
            || $claim->vehicle->approval_status !== 'Approved'
            || $claim->vehicle->status !== 'Active'
            || $claim->vehicle->roadtax_renewal_status === 'Pending_Review'
            || !$claim->vehicle->roadtax_expiry
            || $claim->vehicle->roadtax_expiry->lt(now()->startOfDay())) {
            $mileage = ['state' => 'review', 'label' => 'Mileage Review Required'];
        } else {
            $mileage = ['state' => 'verified', 'label' => 'Mileage Verified'];
        }

        return ['sha256' => $sha, 'soft_duplicate' => $softBadge, 'mileage' => $mileage];
    }
}
