<?php

namespace App\Services;

use App\Models\Claim;

class SoftDuplicateService
{
    public function findCandidate(string $merchant, string $date, $amount, ?int $excludeClaimId = null, ?bool $isDemo = null): ?Claim
    {
        $normalized = self::normalizeMerchant($merchant);
        if ($normalized === '' || !$date || !is_numeric($amount)) return null;

        $amountCents = (int) round(((float) $amount) * 100);
        $query = Claim::query()
            ->whereDate('transaction_date', $date)
            ->whereBetween('amount', [($amountCents - 5) / 100, ($amountCents + 5) / 100])
            ->whereNotIn('status', ['Rejected', 'REVISION_REQUIRED', 'CANCELLED', 'Cancelled', 'Withdrawn'])
            ->orderByDesc('claim_id');

        if ($excludeClaimId !== null) $query->where('claim_id', '!=', $excludeClaimId);
        if ($isDemo === true) {
            $query->where('is_demo', true);
        } elseif ($isDemo === false) {
            $query->where(function ($q) { $q->where('is_demo', false)->orWhereNull('is_demo'); });
        }

        foreach ($query->get(['claim_id', 'merchant_name', 'transaction_date', 'amount', 'status']) as $candidate) {
            if (self::normalizeMerchant((string) $candidate->merchant_name) === $normalized) return $candidate;
        }

        return null;
    }

    public static function normalizeMerchant(string $merchant): string
    {
        $merchant = mb_strtolower(trim($merchant), 'UTF-8');
        return preg_replace('/[^\pL\pN]+/u', '', $merchant) ?? '';
    }
}
