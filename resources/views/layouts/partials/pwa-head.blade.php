    <link rel="manifest" href="{{ route('pwa.manifest') }}">
    <meta name="theme-color" content="#2563eb">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="SmartClaim">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="icon" href="/favicon.ico" type="image/x-icon" sizes="any">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192x192.png">
    @if(config('webpush.vapid.public_key'))
        <meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
    @endif
    <script>
        (function () {
            if ('serviceWorker' in navigator && !window.__smartclaimSwRegistered) {
                window.__smartclaimSwRegistered = true;
                window.addEventListener('load', function () {
                    navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function (error) {
                        console.warn('SmartClaim offline support could not be enabled.', error);
                    });
                });
            }
            if (!window.__smartclaimPwaInstallBound) {
                window.__smartclaimPwaInstallBound = true;
                window.__smartclaimDeferredInstallPrompt = null;
                window.addEventListener('beforeinstallprompt', function (event) {
                    event.preventDefault();
                    window.__smartclaimDeferredInstallPrompt = event;
                    window.dispatchEvent(new CustomEvent('smartclaim:pwa-install-available'));
                });
                window.addEventListener('appinstalled', function () {
                    window.__smartclaimDeferredInstallPrompt = null;
                    window.dispatchEvent(new CustomEvent('smartclaim:pwa-installed'));
                });
            }
        })();
    </script>
