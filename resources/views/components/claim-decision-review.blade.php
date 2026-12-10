<div class="space-y-2 text-xs text-slate-700 col-span-2">
    <button type="button" @click="reviewOpen = !reviewOpen" class="underline font-semibold">Review decision summary / Semak keputusan</button>
    <div x-show="reviewOpen" class="rounded-xl bg-slate-50 border p-3 space-y-2">
        <p class="font-semibold" x-text="'CLM-' + activeClaim.claim_id + ' · ' + activeClaim.status + ' · Risk ' + Number(activeClaim.risk_score || 0) + '/100'"></p>
        <p x-show="activeClaim.policy_violation_reason" x-text="activeClaim.policy_violation_reason"></p>
        <template x-if="activeClaim.decision_summary"><p x-text="'Month to date: RM ' + Number(activeClaim.decision_summary.monthly_spent).toFixed(2) + ' / RM ' + Number(activeClaim.decision_summary.monthly_cap).toFixed(2) + (activeClaim.decision_summary.near_monthly_limit ? ' · Near monthly limit' : '')"></p></template>
        <template x-for="(flag, i) in (activeClaim.fraud_flags || []).filter(f => f.severity !== 'INFO')" :key="i"><p x-text="flag.description || flag.title || flag.flag_type"></p></template>
        <label class="block">Decision note
            <select @change="decisionNote = $event.target.value" class="w-full rounded border p-2"><option value="Reviewed supporting evidence">Reviewed supporting evidence</option><option value="High risk and policy evidence reviewed">High risk and policy evidence reviewed</option><option value="Monthly limit reviewed">Monthly limit reviewed</option></select>
        </label>
        <textarea name="remarks" x-model="decisionNote" required maxlength="1000" class="w-full rounded border p-2" aria-label="Decision notes"></textarea>
        <template x-if="activeClaim.claim_type !== 'Mileage'">
            <div><label><input type="checkbox" x-model="correctFields"> Correct extracted receipt fields</label>
                <div x-show="correctFields" class="space-y-2 mt-2">
                    <label class="block">Merchant<input name="review_edits[merchant_name]" :disabled="!correctFields" :required="correctFields" :value="activeClaim.merchant_name" maxlength="255" class="w-full rounded border p-2"></label>
                    <label class="block">Amount (RM)<input type="number" step="0.01" min="0.01" name="review_edits[amount]" :disabled="!correctFields" :required="correctFields" :value="activeClaim.amount" class="w-full rounded border p-2"></label>
                    <label class="block">Receipt date<input type="date" name="review_edits[transaction_date]" :disabled="!correctFields" :required="correctFields" :value="String(activeClaim.transaction_date || '').slice(0,10)" class="w-full rounded border p-2"></label>
                    <label class="block">Purpose<textarea name="review_edits[business_purpose]" :disabled="!correctFields" :value="activeClaim.business_purpose" class="w-full rounded border p-2"></textarea></label>
                </div>
            </div>
        </template>
        <p>Review the values above before confirming. Corrections and the decision are recorded in the audit trail.</p>
        <label class="flex gap-2"><input type="checkbox" required> I confirm these details and this decision / Saya sahkan butiran dan keputusan ini</label>
    </div>
</div>
