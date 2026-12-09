@auth
    <div class="hidden lg:flex items-center justify-between gap-4 pb-3 border-b border-slate-200/70">
        <div class="flex items-center gap-2.5 text-xs text-slate-600">
            @include('layouts.partials.role-badge')
            <span class="text-slate-300">|</span>
            <span class="font-semibold text-slate-800">{{ auth()->user()->name }}</span>
            <span class="text-slate-400 font-mono text-[11px]">({{ auth()->user()->email }})</span>
        </div>
    </div>
@endauth
