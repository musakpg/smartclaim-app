<?php

namespace Tests\Feature;

use Tests\TestCase;

class PwaAssetsTest extends TestCase
{
    public function test_manifest_is_public_and_has_installable_metadata_and_valid_icons(): void
    {
        $response = $this->get('/manifest.json');

        $response->assertOk();
        $this->assertStringStartsWith(
            'application/manifest+json',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $manifest = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        foreach (['name', 'short_name', 'start_url', 'scope', 'display', 'theme_color', 'background_color', 'icons'] as $field) {
            $this->assertArrayHasKey($field, $manifest);
        }

        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);

        foreach ([192, 512] as $size) {
            foreach (['any', 'maskable'] as $purpose) {
                $icon = collect($manifest['icons'])->first(fn (array $candidate) => $candidate['sizes'] === "{$size}x{$size}" && $candidate['purpose'] === $purpose);
                $this->assertNotNull($icon, "Missing required {$size}x{$size} {$purpose} icon.");

                $path = public_path(ltrim($icon['src'], '/'));
                $image = getimagesize($path);
                $this->assertNotFalse($image, "Icon is unreadable: {$icon['src']}");
                $this->assertSame($size, $image[0]);
                $this->assertSame($size, $image[1]);
                $this->assertSame('image/png', $image['mime']);
                $this->assertLessThan(65536, filesize($path), "Install icon is unexpectedly large: {$icon['src']}");
            }
        }
    }

    public function test_login_page_links_to_the_public_manifest_and_service_worker_is_safe(): void
    {
        $this->get('/')->assertOk()->assertSee('href="'.route('pwa.manifest').'"', false);

        $serviceWorker = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("const SHELL_CACHE = 'smartclaim-shell-v1'", $serviceWorker);
        $this->assertStringContainsString("request.mode === 'navigate'", $serviceWorker);
        $this->assertStringContainsString("path.startsWith('/files/')", $serviceWorker);
        $this->assertStringContainsString("path.startsWith('/api/')", $serviceWorker);
        $this->assertStringContainsString("path.startsWith('/build/assets/')", $serviceWorker);
        $installHandler = substr($serviceWorker, strpos($serviceWorker, "addEventListener('install'"), strpos($serviceWorker, "addEventListener('activate'") - strpos($serviceWorker, "addEventListener('install'"));
        $this->assertStringContainsString('self.skipWaiting()', $installHandler);
        $this->assertStringNotContainsString('fetch(', $installHandler, 'Service worker installation must not block on network asset requests.');
        $this->assertStringNotContainsString('Promise.all(', $installHandler);
    }
}
