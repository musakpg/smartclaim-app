<div x-data="{
        canInstall: !!window.__smartclaimDeferredInstallPrompt,
        installing: false,
        async installApp() {
            const promptEvent = window.__smartclaimDeferredInstallPrompt;
            if (!promptEvent || this.installing) return;
            this.installing = true;
            try {
                promptEvent.prompt();
                const choice = await promptEvent.userChoice;
                if (choice && choice.outcome === 'accepted') {
                    this.canInstall = false;
                }
            } catch (e) {
            } finally {
                window.__smartclaimDeferredInstallPrompt = null;
                this.installing = false;
                if (!window.__smartclaimDeferredInstallPrompt) {
                    this.canInstall = false;
                }
            }
        }
    }"
    x-init="
        if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) {
            canInstall = false;
        }
        window.addEventListener('smartclaim:pwa-install-available', () => { canInstall = true; });
        window.addEventListener('smartclaim:pwa-installed', () => { canInstall = false; });
    "
    x-show="canInstall"
    x-cloak
    x-transition>
    <button type="button"
        @click="installApp()"
        :disabled="installing"
        class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200/80 transition-colors text-left font-bold text-xs cursor-pointer disabled:opacity-60">
        <span class="flex items-center gap-3 min-w-0">
            <i class="fa-solid fa-download text-sm w-4 text-center text-blue-600 shrink-0"></i>
            <span class="truncate" x-text="installing ? 'Installing...' : 'Install App'">Install App</span>
        </span>
        <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-blue-600 text-white shrink-0">PWA</span>
    </button>
</div>
