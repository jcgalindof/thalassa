<?php
declare(strict_types=1);

header('Content-Type: application/xml; charset=UTF-8');
$baseUrl = 'https://cristobalgalindo.com/thalassa/';
$catalogPath = __DIR__ . '/data/beaches.cun.geojson';
$catalog = is_file($catalogPath) ? json_decode((string) file_get_contents($catalogPath), true) : null;
$urls = [$baseUrl, $baseUrl . 'como-se-genera-este-ranking/'];

if (is_array($catalog['features'] ?? null)) {
    foreach ($catalog['features'] as $feature) {
        $id = $feature['id'] ?? null;
        if (is_string($id) && preg_match('/^playa-[a-z0-9-]+$/', $id)) {
            $urls[] = $baseUrl . rawurlencode($id) . '/';
        }
    }
}

$xml = static fn(string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach (array_values(array_unique($urls)) as $url) {
    echo '  <url><loc>', $xml($url), '</loc></url>', "\n";
}
echo '</urlset>', "\n";
