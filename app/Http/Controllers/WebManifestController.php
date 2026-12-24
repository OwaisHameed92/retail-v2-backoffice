<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * The web app manifest (owner 2026-12-24): lets a customer install the portal on their phone or computer and open it
 * like an app, without the browser bar. Served from PHP, not a static file, so each instance (UK, Pakistan) shows its
 * own APP_NAME. It starts at `/`, which sends a signed-in customer to their portal and everyone else to the sign-in.
 */
class WebManifestController extends Controller
{
    public const COLOUR = '#f5f8fa';

    public function __invoke(): JsonResponse
    {
        $name = (string) config('app.name');

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => $name,
            'description' => 'Your shop’s back office: sales, stock, products and tills.',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => self::COLOUR,
            'theme_color' => self::COLOUR,
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=86400',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
