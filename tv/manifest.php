<?php
// Manifeste de l'application « JOSPIA TV » : installée à part, elle ouvre directement la chaîne.
require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$b = BASE_URL;
echo json_encode([
    'name' => 'JOSPIA TV',
    'short_name' => 'JOSPIA TV',
    'description' => 'La chaîne en direct des JOSPIA 2026 : activités, programme et replays.',
    'id' => $b . '/tv/',
    'start_url' => $b . '/tv/index.php?source=pwa&app=tv',
    'scope' => $b . '/tv/',
    'display' => 'standalone',
    'orientation' => 'any',
    'lang' => 'fr',
    'background_color' => '#0b0d12',
    'theme_color' => '#0b0d12',
    'icons' => [
        ['src' => $b . '/assets/icons/tv-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $b . '/assets/icons/tv-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $b . '/assets/icons/tv-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
