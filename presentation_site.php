<?php
// Présentation interactive du site JOSPIA 2026 : page publique en lecture seule.
define('PRESENTATION_PUBLIQUE', true);
header('X-Robots-Tag: noindex, nofollow');
require __DIR__ . '/admin/presentation_site.php';
