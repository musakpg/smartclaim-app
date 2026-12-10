<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('layouts.partials.pwa-head')
    <title>500 Service Interruption — SmartClaim</title>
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
            <div class="w-16 h-16 rounded-2xl bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center mx-auto">
                <i class="fa-solid fa-screwdriver-wrench text-2xl"></i>
            </div>
            <p class="text-xs font-black uppercase tracking-widest text-slate-500 pt-2">Error 500 &middot; Server Error</p>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Something Went Wrong</h1>
            <p class="text-sm text-slate-500 leading-relaxed max-w-md mx-auto">
                SmartClaim ran into an unexpected problem while completing your request. Your saved claims and account data remain safe. Please try again in a moment.
            </p>
        </div>

        <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
            <a href="{{ url('/dashboard') }}"
                class="w-full sm:w-auto px-5 py-2.5 bg-[#0d1527] hover:bg-slate-800 text-white font-bold text-xs uppercase tracking-wider rounded-xl transition inline-flex items-center justify-center gap-2">
                <i class="fa-solid fa-house"></i> Go to Dashboard
            </a>
            <a href="{{ url('/') }}"
                class="w-full sm:w-auto px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs uppercase tracking-wider rounded-xl transition inline-flex items-center justify-center gap-2">
                <i class="fa-solid fa-rotate-right"></i> Return to Login
            </a>
        </div>
    </main>
</body>
</html>
