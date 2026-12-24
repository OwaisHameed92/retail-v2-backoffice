<?php

use App\Models\User;

beforeEach(fn () => $this->withoutVite());

test('the manifest makes the portal installable under the instance’s own name', function () {
    config(['app.name' => 'Test Portal']);

    $response = $this->get('/manifest.webmanifest')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('application/manifest+json');

    $manifest = $response->json();

    expect($manifest['name'])->toBe('Test Portal')
        ->and($manifest['short_name'])->toBe('Test Portal')
        ->and($manifest['start_url'])->toBe('/')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['display'])->toBe('standalone');

    $sizes = collect($manifest['icons'])->pluck('sizes')->all();
    expect($sizes)->toContain('192x192', '512x512')
        ->and(collect($manifest['icons'])->pluck('purpose')->all())->toContain('maskable');

    foreach ($manifest['icons'] as $icon) {
        $file = public_path(ltrim($icon['src'], '/'));
        expect(file_exists($file))->toBeTrue();
        [$width, $height] = getimagesize($file);
        expect("{$width}x{$height}")->toBe($icon['sizes']);
    }
});

test('the service worker and its offline page are served from the site root', function () {
    expect(file_exists(public_path('sw.js')))->toBeTrue()
        ->and(file_get_contents(public_path('sw.js')))->toContain("'/offline.html'")
        ->and(file_exists(public_path('offline.html')))->toBeTrue();
});

test('portal pages link the manifest; the sign-in does too', function () {
    $this->get('/login')->assertOk()->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);

    $this->actingAs(User::factory()->create(), 'web');
    $this->followingRedirects()->get('/')->assertOk()->assertSee('rel="manifest"', false);
});
