<?php
declare(strict_types=1);
$lang = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$tr = static fn(string $es, string $en): string => $lang === 'en' ? $en : $es;
$directionText = static function (mixed $value) use ($lang): string {
    $text = (string) $value;
    if ($lang !== 'en') return $text;
    return ['Norte'=>'N','Noreste'=>'NE','Este'=>'E','Sureste'=>'SE','Sur'=>'S','Suroeste'=>'SW','Oeste'=>'W','Noroeste'=>'NW'][$text] ?? $text;
};
$dateText = static function (mixed $value) use ($lang): string {
    $text = (string) $value;
    if ($lang !== 'en') return $text;
    $months = ['ene'=>'Jan','feb'=>'Feb','mar'=>'Mar','abr'=>'Apr','may'=>'May','jun'=>'Jun','jul'=>'Jul','ago'=>'Aug','sep'=>'Sep','oct'=>'Oct','nov'=>'Nov','dic'=>'Dec'];
    $text = preg_replace_callback('/\b(\d{1,2})\s+(ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic)\b/iu', static fn(array $m): string => $months[mb_strtolower($m[2], 'UTF-8')] . ' ' . $m[1], $text) ?? $text;
    return str_ireplace('hora de Cancún', 'Cancun time', $text);
};

$catalogPath = __DIR__ . '/data/beaches.cun.geojson';
$weatherPath = __DIR__ . '/data/weather.cun.json';
$cityWeatherPath = __DIR__ . '/data/weather.smn.cun.json';
$catalog = is_file($catalogPath) ? json_decode((string) file_get_contents($catalogPath), true) : null;
$weather = is_file($weatherPath) ? json_decode((string) file_get_contents($weatherPath), true) : null;
$cityWeather = is_file($cityWeatherPath) ? json_decode((string) file_get_contents($cityWeatherPath), true) : null;
$requestedId = $_GET['playa'] ?? '';
$feature = null;

if (is_string($requestedId) && is_array($catalog['features'] ?? null)) {
    foreach ($catalog['features'] as $candidate) {
        if (($candidate['id'] ?? null) === $requestedId) {
            $feature = $candidate;
            break;
        }
    }
}

if (!is_array($feature)) {
    http_response_code(404);
    $name = $lang === 'en' ? 'Beach not found' : 'Playa no encontrada';
    $id = '';
    $properties = [];
    $forecast = [];
} else {
    $id = (string) $feature['id'];
    $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
    $name = (string) ($properties['name'] ?? 'Playa de Cancún');
    $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (is_string($requestPath) && preg_match('~/playa\.php$~', $requestPath)) {
        $basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        header('Location: ' . ($basePath === '' ? '' : $basePath) . '/' . rawurlencode($id) . '/?lang=' . $lang, true, 301);
        exit;
    }
    $forecast = [];
    foreach (($weather['beaches'] ?? []) as $row) {
        if (is_array($row) && ($row['id'] ?? null) === $id) {
            $forecast = $row;
            break;
        }
    }
}

$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$requestUriPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
if (is_string($requestUriPath) && preg_match('~^(.*?)/playa-[a-z0-9-]+/?$~', $requestUriPath, $matches)) {
    $basePath = $matches[1];
}
$baseUrl = 'https://thalassa.cristobalgalindo.com' . $basePath . '/';
$canonical = $id !== '' ? $baseUrl . rawurlencode($id) . '/' : $baseUrl;
$photo = is_string($properties['photo'] ?? null) ? $properties['photo'] : null;
$photoUrl = $photo !== null ? $baseUrl . ltrim($photo, '/') : null;
$webcam = is_array($properties['webcam'] ?? null) ? $properties['webcam'] : null;
$webcamTitle = $tr('Webcam de ','Webcam at ') . $name;
$coordinates = $feature['geometry']['coordinates'] ?? [];
$directionsUrl = is_array($coordinates) && count($coordinates) >= 2 && is_numeric($coordinates[0]) && is_numeric($coordinates[1])
    ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode(number_format((float)$coordinates[1], 6, '.', '') . ',' . number_format((float)$coordinates[0], 6, '.', '')) . '&travelmode=driving'
    : null;
$coast = (string) ($properties['shoreline_facing_label'] ?? '');
$wave = is_array($forecast['wave'] ?? null) ? $forecast['wave'] : [];
$wind = is_array($forecast['wind'] ?? null) ? $forecast['wind'] : [];
$sargazo = is_array($forecast['sargazo'] ?? null) ? $forecast['sargazo'] : null;
$isDraft = ($weather['status'] ?? 'draft') !== 'live';
$title = $name . ' — condiciones de playa en Cancún | Thalassa';
$description = $lang === 'en'
    ? 'Check forecast waves and wind, coastline orientation, and sargassum reports for ' . $name . ', Cancun.'
    : 'Consulta el pronóstico de oleaje y viento, orientación de costa y reportes de sargazo para ' . $name . ', Cancún.';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'Beach',
    'name' => $name,
    'description' => $description,
    'url' => $canonical,
    'containedInPlace' => ['@type' => 'City', 'name' => 'Cancún'],
];
if (is_array($feature['geometry']['coordinates'] ?? null) && count($feature['geometry']['coordinates']) >= 2) {
    $jsonLd['geo'] = [
        '@type' => 'GeoCoordinates',
        'longitude' => $feature['geometry']['coordinates'][0],
        'latitude' => $feature['geometry']['coordinates'][1],
    ];
}
if ($photoUrl !== null) {
    $jsonLd['image'] = $photoUrl;
}

function beachWindLabel(float $kmh, string $lang = 'es'): string {
    $labels = $lang === 'en'
        ? ['Calm','Light air','Light breeze','Gentle breeze','Moderate breeze','Fresh breeze','Strong breeze','Near gale','Gale','Strong gale','Storm','Violent storm','Hurricane']
        : ['Calma','Ventolina','Brisa muy débil','Brisa débil','Brisa moderada','Brisa fresca','Brisa fuerte','Viento fuerte','Temporal','Temporal fuerte','Temporal duro','Temporal muy duro','Huracán'];
    if ($kmh < 1) return $labels[0];
    if ($kmh < 6) return $labels[1];
    if ($kmh < 12) return $labels[2];
    if ($kmh < 20) return $labels[3];
    if ($kmh < 29) return $labels[4];
    if ($kmh < 39) return $labels[5];
    if ($kmh < 50) return $labels[6];
    if ($kmh < 62) return $labels[7];
    if ($kmh < 75) return $labels[8];
    if ($kmh < 89) return $labels[9];
    if ($kmh < 103) return $labels[10];
    if ($kmh < 118) return $labels[11];
    return $labels[12];
}

$onshore = is_numeric($wind['onshore_component_kmh'] ?? null) ? (float) $wind['onshore_component_kmh'] : null;
$windSpeed = is_numeric($wind['mean_kmh'] ?? null) ? (float) $wind['mean_kmh'] : null;
$windLabel = $windSpeed !== null ? beachWindLabel($windSpeed, $lang) : $tr('Sin dato','No data');
$generatedAt = (string) ($weather['generated_at'] ?? $tr('Sin fecha','No date'));
?>
<!doctype html>
<html lang="<?= $lang === 'en' ? 'en' : 'es-MX' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#092b3a">
<meta name="description" content="<?= $escape($description) ?>">
<link rel="canonical" href="<?= $escape($canonical) ?>">
<meta property="og:type" content="article">
<meta property="og:title" content="<?= $escape($lang === 'en' ? $name . ' — beach conditions in Cancun | Thalassa' : $title) ?>">
<meta property="og:description" content="<?= $escape($description) ?>">
<meta property="og:url" content="<?= $escape($canonical) ?>">
<?php if ($photoUrl !== null): ?><meta property="og:image" content="<?= $escape($photoUrl) ?>"><?php endif; ?>
<title><?= $escape($lang === 'en' ? $name . ' — beach conditions in Cancun | Thalassa' : $title) ?></title>
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<style>
:root{--navy:#092b3a;--sea:#147d83;--ink:#12313b;--muted:#60767b;--foam:#eaf5f1;--paper:#f7f8f4;--line:#dce7e2}*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.55 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.shell{width:min(920px,calc(100% - 36px));margin:auto}.hero{color:#fff;background:linear-gradient(135deg,#082a38,#0d4653 65%,#176b70);padding:18px 0 54px}.bar{display:flex;justify-content:space-between;gap:12px;color:#d8ece6;font-size:12px;letter-spacing:.12em;text-transform:uppercase}.brand{font-weight:800}.back{color:#d8ece6;text-decoration:none;letter-spacing:0;text-transform:none}.back:hover{text-decoration:underline}.eyebrow{font-size:11px;text-transform:uppercase;letter-spacing:.12em;color:#9ad0c1;font-weight:800;margin-top:48px}.hero h1{font:500 clamp(42px,8vw,72px)/1 Georgia,serif;letter-spacing:-.04em;margin:13px 0 7px}.subtitle{font:22px Georgia,serif;color:#c8e1db;margin:0}.photo{width:100%;height:min(50vw,390px);min-height:210px;object-fit:cover;border-radius:18px;margin-top:28px}.main{padding:0 0 50px}.panel{position:relative;margin-top:-22px;background:white;border:1px solid var(--line);border-radius:18px;padding:22px;box-shadow:0 14px 40px #092b3a12}.state{display:inline-block;padding:6px 10px;border-radius:99px;background:#fff0d5;color:#77571d;font-size:11px;font-weight:700}.period{color:var(--muted);font-size:13px;margin:12px 0 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:11px;margin-top:18px}.metric{background:#fbfcfa;border:1px solid #e6eeea;border-radius:13px;padding:14px}.label{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:#71858a;font-weight:800}.value{font-size:25px;font-weight:750;color:var(--navy);margin-top:4px}.value small,.note{font-size:12px;color:#71858a;font-weight:500}.notice,.section{margin-top:18px;padding:17px 18px;background:#fff;border:1px solid var(--line);border-radius:15px}.section h2{font:500 25px Georgia,serif;margin:0 0 7px}.section p{margin:4px 0;color:var(--muted);font-size:14px}.sargazo{background:#f4faf5;border-color:#d8eadf}.sargazo strong{color:#185c5d}.detail-actions{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:stretch;gap:11px;margin-top:18px}.detail-actions.no-report{grid-template-columns:1fr}.detail-actions .section{min-width:0;margin-top:0}.maps-link{display:flex;align-items:center;justify-content:center;gap:9px;min-width:0;padding:14px 18px;border:1px solid #cfe5df;border-radius:15px;background:var(--foam);color:#185c5d;font-size:14px;font-weight:750;text-align:center;text-decoration:none;transition:background .15s ease,border-color .15s ease}.maps-link:hover{background:#dcefe8;border-color:#a9d3c7}.maps-link svg{width:20px;height:20px;flex:none}.footer{padding:16px 0 28px;border-top:1px solid var(--line);color:#728489;font-size:11px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.footer a{color:#185c5d}@media(max-width:600px){.hero{padding-bottom:42px}.panel{padding:17px}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.metric{padding:11px}.value{font-size:21px}.detail-actions,.detail-actions.no-report{grid-template-columns:1fr}}
.brand{color:#d8ece6;text-decoration:none}.brand:hover{text-decoration:underline}
.language-switch{display:flex;gap:7px;align-items:center;letter-spacing:0}.language-switch a{color:#d8ece6;text-decoration:none;padding:4px 6px;border:1px solid #ffffff45;border-radius:6px}.language-switch a.active{background:#ffffff20;color:#fff;border-color:#ffffff90}
.webcam-frame{display:block;width:100%;aspect-ratio:16/9;border:0;border-radius:12px;background:#092b3a}.webcam .note{margin-top:9px}
</style>
</head>
<body>
<header class="hero"><div class="shell"><nav class="bar"><a class="brand" href="<?= $escape($baseUrl . '?lang=' . $lang) ?>">◉ THALASSA</a><div style="display:flex;align-items:center;gap:12px"><a class="back" href="<?= $escape($baseUrl . '?lang=' . $lang) ?>">← <?= $tr('Todas las playas','All beaches') ?></a><span class="language-switch"><a class="<?= $lang === 'es' ? 'active' : '' ?>" href="?lang=es" lang="es">ES</a><a class="<?= $lang === 'en' ? 'active' : '' ?>" href="?lang=en" lang="en">EN</a></span></div></nav><div class="eyebrow">Cancún · <?= $escape($coast !== '' ? $tr('Costa ','Coast ') . $coast : 'Quintana Roo') ?></div><h1><?= $escape($name) ?></h1><p class="subtitle"><?= $tr('Pronóstico y referencias de esta playa','Forecast and details for this beach') ?></p>
<?php if ($photoUrl !== null): ?><img class="photo" src="<?= $escape($photoUrl) ?>" alt="Vista de <?= $escape($name) ?>"><?php endif; ?>
</div></header>
<main class="shell main"><section class="panel" aria-label="<?= $escape($tr('Condiciones de la playa','Beach conditions')) ?>">
<?php if ($isDraft): ?><span class="state"><?= $tr('Muestra del POC · no es información en vivo','Model forecast · not live conditions') ?></span><?php endif; ?>
<p class="period"><?= $tr('Periodo del modelo:','Model period:') ?> <?= $escape($dateText($weather['valid_period']['label'] ?? $tr('No disponible','Unavailable'))) ?> · <?= $tr('Generado:','Generated:') ?> <?= $escape($generatedAt) ?></p>
<div class="grid">
<div class="metric"><div class="label"><?= $tr('Oleaje promedio','Average wave height') ?></div><div class="value"><?= is_numeric($wave['mean_m'] ?? null) ? number_format((float)$wave['mean_m'], 2) : '—' ?> <small>m</small></div><div class="note"><?= $tr('Máximo:','Maximum:') ?> <?= is_numeric($wave['max_m'] ?? null) ? number_format((float)$wave['max_m'], 2) . ' m' : $tr('sin dato','no data') ?></div></div>
<div class="metric"><div class="label"><?= $onshore !== null && $onshore < 0 ? $tr('Viento mar afuera','Offshore wind') : $tr('Viento hacia tierra','Onshore wind') ?></div><div class="value"><?= $onshore !== null ? number_format(abs($onshore), 1) : '—' ?> <small>km/h</small></div><div class="note"><?= $tr('Componente perpendicular aproximada','Approximate cross-shore component') ?></div></div>
<div class="metric"><div class="label"><?= $tr('Viento promedio a 10 m','Average wind at 10 m') ?></div><div class="value"><?= $windSpeed !== null ? $escape($directionText($wind['mean_direction_from'] ?? '')) . ' ' . number_format($windSpeed, 1) : '—' ?> <small><?= $windSpeed !== null ? 'km/h' : '' ?></small></div><div class="note"><?= $escape($windLabel) ?> · <?= $tr('viene del','from') ?> <?= $escape($directionText($wind['mean_direction_from'] ?? $tr('sin dato','no data'))) ?></div></div>
<div class="metric"><div class="label"><?= $tr('Costa','Coast') ?></div><div class="value"><?= $escape($coast !== '' ? $tr('Costa ','Coast ') . $coast : $tr('Sin dato','No data')) ?></div><div class="note"><?= $tr('Orientación costera aproximada','Approximate coastline orientation') ?></div></div>
</div>
<div class="detail-actions <?= is_array($sargazo)?'':'no-report' ?>">
<?php if (is_array($sargazo)): $sargazoLabel = $lang === 'en' && ($sargazo['status'] ?? '') === 'sargazo-minimo' ? 'Minimal sargassum' : ($sargazo['status_label'] ?? $sargazo['status'] ?? $tr('Sin etiqueta','Unlabeled')); ?><div class="section sargazo"><h2><?= $tr('Reporte de sargazo','Sargassum report') ?></h2><p><strong><?= $escape($sargazoLabel) ?></strong> · <?= $escape($sargazo['source_name'] ?? $tr('Playa cercana','Nearby beach')) ?></p><p><?= $tr('Publicado:','Published:') ?> <?= $escape($dateText($sargazo['source_date'] ?? $tr('sin fecha','no date'))) ?><?= is_numeric($sargazo['source_age_days'] ?? null) ? ' · ' . ($lang === 'en' ? $escape($sargazo['source_age_days']) . ' days ago' : 'hace ' . $escape($sargazo['source_age_days']) . ' días') : '' ?> · <?= $tr('fuente:','source:') ?> Sargazo.info</p><?php if (is_string($sargazo['source_url'] ?? null)): ?><p><a href="<?= $escape($sargazo['source_url']) ?>" target="_blank" rel="noopener noreferrer"><?= $tr('Ver reporte original','View original report') ?></a></p><?php endif; ?></div><?php endif; ?>
<?php if ($directionsUrl !== null): ?><a class="maps-link" href="<?= $escape($directionsUrl) ?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 21s7-6.2 7-12A7 7 0 1 0 5 9c0 5.8 7 12 7 12Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="9" r="2.3" stroke="currentColor" stroke-width="1.8"/></svg><span><?= $tr('Cómo llegar a ','Directions to ') ?><?= $escape($name) ?></span></a><?php endif; ?>
</div>
</section>
<?php if (is_array($webcam) && is_string($webcam['embed_url'] ?? null)): ?><section class="section webcam"><h2><?= $escape($webcamTitle) ?></h2><iframe class="webcam-frame" src="<?= $escape($webcam['embed_url']) ?>" title="<?= $escape($webcamTitle) ?>" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe><p class="note"><?= $tr('La transmisión se aloja en YouTube; su disponibilidad depende del canal.','The stream is hosted on YouTube; availability depends on the channel.') ?><?php if (is_string($webcam['source_url'] ?? null)): ?> <a href="<?= $escape($webcam['source_url']) ?>" target="_blank" rel="noopener noreferrer"><?= $tr('Abrir en YouTube','Open on YouTube') ?></a><?php endif; ?></p></section><?php endif; ?>
<?php if (is_array($cityWeather) && isset($cityWeather['valid_label'])):
    $cityWeatherRetrieved = $dateText($cityWeather['retrieved_label'] ?? $cityWeather['retrieved_at'] ?? '');
?>
<section class="section">
<h2><?= $tr('Panorama general de Cancún','Cancun weather overview') ?></h2>
<p><?= $tr('Pronóstico municipal del SMN/CONAGUA.','SMN/CONAGUA municipal forecast.') ?></p>
<?php if ($cityWeatherRetrieved !== ''): ?><p><?= $tr('Consultado en el SMN','Retrieved from SMN') ?> · <?= $escape($cityWeatherRetrieved) ?></p><?php endif; ?>
<?php if (is_numeric($cityWeather['temperature_c'] ?? null)): ?><p><?= $tr('Temperatura:','Temperature:') ?> <?= number_format((float)$cityWeather['temperature_c'], 1) ?> °C</p><?php endif; ?>
<?php if (is_numeric($cityWeather['wind_kmh'] ?? null)): ?><p><?= $tr('Viento:','Wind:') ?> <?= $escape($directionText($cityWeather['wind_direction'] ?? '')) ?> <?= number_format((float)$cityWeather['wind_kmh'], 1) ?> km/h</p><?php endif; ?>
<?php if (is_numeric($cityWeather['cloud_cover_pct'] ?? null)): ?><p><?= $tr('Nubosidad:','Cloud cover:') ?> <?= number_format((float)$cityWeather['cloud_cover_pct'], 0) ?> %</p><?php endif; ?>
<p><?= $tr('Hora de referencia del pronóstico','Forecast reference time') ?> · <?= $escape($dateText($cityWeather['valid_label'])) ?></p>
</section>
<?php endif; ?>
<section class="section"><h2><?= $tr('Ubicación y alcance','Location and scope') ?></h2><p><?= $escape($properties['city'] ?? 'Cancún') ?>, <?= $escape($properties['state'] ?? 'Quintana Roo') ?>.</p><?php if (is_array($feature['geometry']['coordinates'] ?? null)): ?><p><?= $tr('Coordenadas de referencia:','Reference coordinates:') ?> <?= number_format((float)$feature['geometry']['coordinates'][1], 5) ?>, <?= number_format((float)$feature['geometry']['coordinates'][0], 5) ?>.</p><?php endif; ?><p><?= $tr('Oleaje y viento son pronósticos de modelos en celdas cercanas; no son mediciones en la playa ni sustituyen avisos oficiales.','Waves and wind are model forecasts from nearby grid cells; they are not beach measurements and do not replace official advisories.') ?></p><p><?= $tr('Fuentes:','Sources:') ?> <?= $escape($weather['sources']['waves'] ?? 'Copernicus Marine') ?> <?= $tr('y','and') ?> <?= $escape($weather['sources']['wind'] ?? 'Unidata / GFS') ?>.</p></section>
</main>
<footer class="shell footer"><span><strong>THALASSA</strong> · <?= $tr('Información marino-costera','Coastal information') ?></span><a href="<?= $escape($baseUrl . '?lang=' . $lang) ?>"><?= $tr('Ver ranking de playas','View beach ranking') ?></a><span><?= $tr('Pronóstico de modelos · no usar como aviso de seguridad','Model forecast · not a safety advisory') ?></span></footer>
</body>
</html>
