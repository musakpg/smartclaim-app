<?php

namespace App\Services;

use App\Models\Claim;
use App\Models\ExpensePolicy;
use Illuminate\Validation\ValidationException;

class ClaimReviewService
{
    /** Recheck editable fields for every submission, resubmission and reviewer correction. */
    public function apply(Claim $claim): void
    {
        $policy = ExpensePolicy::where('is_active', true)->where('category_id', $claim->category_id)->first();
        $days = (int) ($policy->validity_days ?? config('claims.validity_days'));
        $mode = $policy->date_violation_action ?? config('claims.date_violation_action');
        $flags = array_values(array_filter($claim->fraud_flags ?? [], fn ($f) => !is_array($f) || !in_array($f['flag_type'] ?? '', ['CLAIM_DATE_INVALID', 'SOFT_DUPLICATE_CANDIDATE', 'SOFT_DUPLICATE_CHECKED'])));
        $reason = null;
        if ($claim->transaction_date) {
            $date = $claim->transaction_date->copy()->startOfDay();
            if ($date->gt(today())) $reason = 'Receipt/claim date is in the future. / Tarikh resit/tuntutan pada masa hadapan.';
            elseif ($date->lt(today()->subDays($days))) $reason = "Claim is older than the configured {$days}-day validity period. / Tuntutan melebihi tempoh sah {$days} hari.";
        } else {
            $reason = 'Receipt/claim date is missing. / Tarikh resit/tuntutan belum diisi.';
        }
        if ($reason && $mode === 'block') throw ValidationException::withMessages(['transaction_date' => $reason]);
        if ($reason && $mode !== 'ignore') $flags[] = ['flag_type' => 'CLAIM_DATE_INVALID', 'severity' => 'MEDIUM', 'description' => $reason];

        if ($claim->claim_type !== 'Mileage' && $claim->transaction_date) {
            $candidate = app(SoftDuplicateService::class)->findCandidate((string) $claim->merchant_name, $claim->transaction_date->format('Y-m-d'), $claim->amount, $claim->claim_id, (bool) $claim->is_demo);
            $flags[] = ['flag_type' => 'SOFT_DUPLICATE_CHECKED', 'severity' => 'INFO', 'description' => 'Merchant, date and amount compared.'];
            if ($candidate) $flags[] = ['flag_type' => 'SOFT_DUPLICATE_CANDIDATE', 'severity' => 'MEDIUM', 'matched_claim_id' => $candidate->claim_id, 'description' => 'Possible duplicate: matching merchant/date and similar amount; manual review required. / Kemungkinan resit pendua: peniaga, tarikh dan jumlah hampir sama; semakan diperlukan.'];
        }
        $budget = BudgetEnforcementService::checkPolicy((int) $claim->user_id, (string) $claim->predicted_category, (float) $claim->amount, $claim->claim_id);
        $claim->is_policy_violation = (bool) $budget['is_violation'];
        $claim->policy_violation_reason = $budget['reason'];
        $flags = array_values(array_filter($flags, fn ($f) => !is_array($f) || ($f['flag_type'] ?? '') !== 'POLICY_BREACH'));
        if ($budget['is_violation']) $flags[] = ['flag_type' => 'POLICY_BREACH', 'severity' => 'HIGH', 'description' => $budget['reason']];
        $claim->fraud_flags = $flags;
        if (collect($flags)->contains(fn ($f) => is_array($f) && in_array($f['flag_type'] ?? '', ['CLAIM_DATE_INVALID', 'SOFT_DUPLICATE_CANDIDATE']))) {
            $claim->risk_score = max(30, (int) $claim->risk_score);
        }
    }

    public function summary(Claim $claim): array
    {
        $policy = ExpensePolicy::where('category_id', $claim->category_id)->where('is_active', true)->first();
        $spent = (float) Claim::where('user_id', $claim->user_id)
            ->where('category_id', $claim->category_id)
            ->whereDate('transaction_date', '>=', now()->startOfMonth()->toDateString())
            ->whereDate('transaction_date', '<=', now()->toDateString())
            ->whereNotIn('status', ['Rejected', 'REVISION_REQUIRED', 'Cancelled', 'CANCELLED', 'Withdrawn'])
            ->sum('amount');
        $cap = (float) ($policy->monthly_budget_cap ?? 0);
        return [
            'risk_score' => (int) $claim->risk_score,
            'monthly_spent' => $spent,
            'monthly_cap' => $cap,
            'remaining' => max(0, $cap - $spent),
            'near_monthly_limit' => $cap > 0 && $spent >= $cap * (float) config('claims.near_budget_ratio'),
            'flags' => array_values(array_filter($claim->fraud_flags ?? [], fn ($f) => is_array($f) && ($f['severity'] ?? '') !== 'INFO')),
        ];
    }
}
