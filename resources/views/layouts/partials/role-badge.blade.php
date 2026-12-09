@auth
    @php
        $normalizedRole = strtolower(trim(auth()->user()->role ?? 'staff'));
        if ($normalizedRole === 'manager') {
            $roleLabel = 'Role: MANAGER';
            $roleBadgeClasses = 'bg-amber-400 text-slate-950 border-amber-500';
            $roleIcon = 'fa-crown';
        } elseif (in_array($normalizedRole, ['finance', 'fin'])) {
            $roleLabel = 'Role: FINANCE';
            $roleBadgeClasses = 'bg-emerald-400 text-slate-950 border-emerald-500';
            $roleIcon = 'fa-shield-halved';
        } else {
            $roleLabel = 'Role: STAFF';
            $roleBadgeClasses = 'bg-blue-600 text-white border-blue-700';
            $roleIcon = 'fa-id-badge';
        }
    @endphp
    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[10px] font-black uppercase tracking-wider shadow-xs whitespace-nowrap {{ $roleBadgeClasses }}">
        <i class="fa-solid {{ $roleIcon }} text-[10px]"></i>
        <span>{{ $roleLabel }}</span>
    </span>
@endauth
