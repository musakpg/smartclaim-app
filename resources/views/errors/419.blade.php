<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('layouts.partials.pwa-head')
    <title>419 Session Expired — SmartClaim</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="min-h-screen bg-[#f8fafc] text-slate-900 font-sans antialiased flex items-center justify-center p-4">
    <main class="w-full max-w-lg bg-white rounded-3xl border border-slate-200/80 shadow-xl p-6 sm:p-10 text-center space-y-6">
        <div class="flex items-center justify-center gap-2.5">
            <div class="w-10 h-10 rounded-xl bg-[#0d1527] text-emerald-400 flex items-center justify-center shadow-sm">
                <i class="fa-solid fa-wallet text-base"></i>
            </div>
            <div class="text-left">
                <span class="block font-extrabold text-slate-900 text-base leading-tight">SmartClaim</span>
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Aero Art Sdn Bhd</span>
            </div>
        </div>

        <div class="space-y-2">
            <div class="w-16 h-16 rounded-2xl bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center mx-auto">
                <i class="fa-solid fa-clock-rotate-left text-2xl"></i>
            </div>
            <p class="text-xs font-black uppercase tracking-widest text-amber-600 pt-2">Error 419 &middot; Session Expired</p>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Session Expired</h1>
            <p class="text-sm text-slate-500 leading-relaxed max-w-md mx-auto">
                Your security token timed out after a period of inactivity. Refresh this page or sign in again to continue safely.
            </p>
        </div>

        <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
            <button type="button" onclick="window.location.reload()"
                class="w-full sm:w-auto px-5 py-2.5 bg-[#0d1527] hover:bg-slate-800 text-white font-bold text-xs uppercase tracking-wider rounded-xl transition inline-flex items-center justify-center gap-2 cursor-pointer">
                <i class="fa-solid fa-rotate-right"></i> Refresh Page
            </button>
            <a href="{{ url('/') }}"
                class="w-full sm:w-auto px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs uppercase tracking-wider rounded-xl transition inline-flex items-center justify-center gap-2">
                <i class="fa-solid fa-right-to-bracket"></i> Sign In Again
            </a>
        </div>
    </main>
</body>
</html>
