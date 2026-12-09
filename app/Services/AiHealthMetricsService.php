<?php

namespace App\Services;

use App\Models\AiFeedback;
use App\Models\Claim;

class AiHealthMetricsService
{
    public function summary(bool $isDemo): array
    {
        $claims = Claim::query()->where('claim_type', 'Receipt');
        $feedback = AiFeedback::query();
        if ($isDemo) {
            $claims->where('is_demo', true);
            $feedback->whereHas('claim', fn ($q) => $q->where('is_demo', true));
        } else {
            $claims->where(fn ($q) => $q->where('is_demo', false)->orWhereNull('is_demo'));
            $feedback->whereHas('claim', fn ($q) => $q->where(fn ($scope) => $scope->where('is_demo', false)->orWhereNull('is_demo')));
        }

        $total = (clone $claims)->count();
        $corrected = (clone $feedback)->where('field_name', 'category')->distinct('claim_id')->count('claim_id');
        return [
            'receipt_claim_count' => $total,
            'category_correction_count' => $corrected,
            'unedited_field_acceptance_proxy' => $total > 0 ? round(max(0, $total - $corrected) / $total * 100, 1) : 0.0,
        ];
    }
}
