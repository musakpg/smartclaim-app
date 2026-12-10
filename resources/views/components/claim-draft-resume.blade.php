<script src="{{ asset('js/claim-drafts.js') }}" defer></script>
<div x-data="{ formDraft: null, chatDraft: null, init() { @if(session('claim_draft_submitted')) smartClaimDrafts.discard('{{ auth()->id() }}'); @endif this.formDraft = smartClaimDrafts.read('{{ auth()->id() }}'); this.chatDraft = smartClaimDrafts.read('{{ auth()->id() }}', 'chat'); } }" class="space-y-2">
    <template x-if="formDraft || chatDraft">
        <section class="rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm text-slate-700">
            <p class="font-semibold">Continue where you left</p>
            <p class="text-xs mt-1">An unfinished claim is saved on this browser. Reattach proof before submitting. Nothing has been submitted.</p>
            <div class="flex flex-wrap gap-3 mt-3">
                <a x-show="formDraft" href="{{ route('claims.create', ['resume' => 1]) }}" class="font-semibold underline">Resume claim</a>
                <button x-show="chatDraft" type="button" @click="window.dispatchEvent(new CustomEvent('resume-chat-draft'))" class="font-semibold underline">Resume chatbot draft</button>
                <button type="button" @click="smartClaimDrafts.discard('{{ auth()->id() }}'); smartClaimDrafts.discard('{{ auth()->id() }}', 'chat'); formDraft = null; chatDraft = null; window.dispatchEvent(new CustomEvent('discard-chat-draft'))" class="underline">Discard drafts</button>
            </div>
        </section>
    </template>
</div>
