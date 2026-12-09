<?php

namespace App\Services;

use App\Models\AiFeedback;
use App\Models\AiLearningFeedback;
use App\Models\Category;
use App\Models\MerchantCategoryRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ActiveLearningService
{
    /** Keep the legacy feedback ledger, but only promote rules from claim-linked corrections. */
    public static function processFeedback(?int $userId, ?string $merchant, string $predicted, string $corrected, ?string $rawText): void
    {
        if (empty($predicted) || empty($corrected) || $predicted === $corrected || $predicted === 'Unassigned') return;
        try {
            $tokens = preg_split('/[^a-z]/', strtolower($rawText ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            $stopwords = ['total', 'amount', 'invoice', 'receipt', 'cash', 'change', 'date', 'time', 'card', 'payment', 'thank', 'welcome', 'kuala', 'lumpur', 'johor', 'selangor', 'sdn', 'bhd'];
            $keywords = array_values(array_unique(array_filter($tokens, fn ($token) => strlen($token) >= 4 && !in_array($token, $stopwords, true))));
            AiLearningFeedback::create([
                'user_id' => $userId, 'merchant_name' => $merchant, 'predicted_category' => $predicted,
                'corrected_category' => $corrected, 'raw_text_sample' => substr($rawText ?? '', 0, 1000),
                'extracted_keywords' => array_slice($keywords, 0, 15), 'is_applied' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('AI correction evidence could not be recorded.', ['exception' => get_class($e)]);
        }
    }

    public static function normalizeMerchant(?string $merchant): string
    {
        return preg_replace('/[^\pL\pN]+/u', '', mb_strtolower(trim((string) $merchant))) ?? '';
    }

    /** Promote only when two distinct claims agree and there is no conflicting category. */
    public static function promoteMerchantRule(int $claimId, ?string $merchant): void
    {
        $normalized = self::normalizeMerchant($merchant);
        if (strlen($normalized) < 3) return;

        $corrections = AiFeedback::query()->where('field_name', 'category')
            ->where('correction_status', 'corrected_by_staff')->where('normalized_merchant', $normalized)
            ->get(['claim_id', 'actual_value']);
        $categoryValues = $corrections->pluck('actual_value')->map(fn ($value) => mb_strtolower(trim((string) $value)))->unique();
        $support = $corrections->pluck('claim_id')->filter()->unique()->count();
        if ($categoryValues->count() !== 1) {
            DB::table('merchant_category_rules')->where('normalized_merchant', $normalized)->delete();
            return;
        }
        if ($support < 2) return;

        $categoryValue = $corrections->first()->actual_value;
        $category = Category::query()->where('is_active', true)->where(fn ($q) => $q->where('name', $categoryValue)->orWhere('code', $categoryValue))->first();
        if (!$category) return;
        $label = $merchant;

        DB::table('merchant_category_rules')->updateOrInsert(
            ['normalized_merchant' => $normalized],
            ['merchant_label' => mb_substr((string) $label, 0, 191), 'category_id' => $category->id,
                'support_count' => $support, 'last_confirmed_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );
    }

    public static function merchantRuleFor(?string $merchant): ?MerchantCategoryRule
    {
        $normalized = self::normalizeMerchant($merchant);
        if (strlen($normalized) < 3) return null;
        return MerchantCategoryRule::with('category')->where('normalized_merchant', $normalized)->where('support_count', '>=', 2)->first();
    }
}
