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
$weatherPath = __DIR__ . '/data/weather.cun.json';
$cityWeatherPath = __DIR__ . '/data/weather.smn.cun.json';
$beachesPath = __DIR__ . '/data/beaches.cun.geojson';
$payload = is_file($weatherPath) ? json_decode((string) file_get_contents($weatherPath), true) : null;
$cityWeather = is_file($cityWeatherPath) ? json_decode((string) file_get_contents($cityWeatherPath), true) : null;
$catalog = is_file($beachesPath) ? json_decode((string) file_get_contents($beachesPath), true) : null;
$noticeMessage = null;

if (!is_array($payload) || !is_array($payload['beaches'] ?? null) || !is_array($catalog['features'] ?? null)) {
    http_response_code(503);
    $payload = ['status'=>'unavailable','generated_at'=>'Sin datos','valid_period'=>['label'=>'No disponible'],'sources'=>[],'beaches'=>[],'notice'=>'No hay datos disponibles.'];
    $catalog = ['features'=>[]];
    $noticeMessage = $tr('No hay datos de pronóstico disponibles en este momento.','Forecast data is unavailable right now.');
}
$requestedBeach = $_GET['playa'] ?? null;
if (is_string($requestedBeach) && preg_match('/^[a-z0-9-]+$/', $requestedBeach)) {
    foreach ($catalog['features'] as $feature) {
        if (($feature['id'] ?? null) === $requestedBeach) {
            $basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
            header('Location: ' . ($basePath === '' ? '' : $basePath) . '/' . rawurlencode($requestedBeach) . '/?lang=' . $lang, true, 301);
            exit;
        }
    }
}
$forecastById = [];
foreach ($payload['beaches'] as $forecast) {
    if (!is_array($forecast) || !is_string($forecast['id'] ?? null)) {
        continue;
    }
    $forecastById[$forecast['id']] = $forecast;
}

$beaches = [];
foreach ($catalog['features'] as $feature) {
    if (!is_array($feature) || !is_string($feature['id'] ?? null) || !isset($forecastById[$feature['id']])) {
        continue;
    }
    $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
    $beaches[] = array_merge($forecastById[$feature['id']], [
        'id' => $feature['id'],
        'name' => $properties['name'] ?? 'Playa',
        'location' => $properties,
        'geometry' => $feature['geometry'] ?? null,
        'photo' => $properties['photo'] ?? null,
    ]);
}

if ($beaches === [] && $noticeMessage === null) {
    http_response_code(503);
    $noticeMessage = $tr(
        'No hay playas en común entre el pronóstico y el catálogo de playas.',
        'No beaches in the forecast match the beach catalog.'
    );
}

usort($beaches, static fn(array $a, array $b): int => ($a['wave']['mean_m'] ?? INF) <=> ($b['wave']['mean_m'] ?? INF));
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
function beaufortDescription(float $kmh, string $lang = 'es'): array {
    $labels = $lang === 'en'
        ? ['Calm','Light air','Light breeze','Gentle breeze','Moderate breeze','Fresh breeze','Strong breeze','Near gale','Gale','Strong gale','Storm','Violent storm','Hurricane']
        : ['Calma','Ventolina','Brisa muy débil','Brisa débil','Brisa moderada','Brisa fresca','Brisa fuerte','Viento fuerte','Temporal','Temporal fuerte','Temporal duro','Temporal muy duro','Huracán'];
    if ($kmh < 1) return [$labels[0], 0, 'calm'];
    if ($kmh < 6) return [$labels[1], 1, 'light'];
    if ($kmh < 12) return [$labels[2], 2, 'light'];
    if ($kmh < 20) return [$labels[3], 3, 'light'];
    if ($kmh < 29) return [$labels[4], 4, 'moderate'];
    if ($kmh < 39) return [$labels[5], 5, 'moderate'];
    if ($kmh < 50) return [$labels[6], 6, 'strong'];
    if ($kmh < 62) return [$labels[7], 7, 'strong'];
    if ($kmh < 75) return [$labels[8], 8, 'strong'];
    if ($kmh < 89) return [$labels[9], 9, 'strong'];
    if ($kmh < 103) return [$labels[10], 10, 'strong'];
    if ($kmh < 118) return [$labels[11], 11, 'strong'];
    return [$labels[12], 12, 'strong'];
}
$skyDescription = is_string($cityWeather['sky_description'] ?? null)
    ? trim($cityWeather['sky_description'])
    : 'Panorama municipal';
$weatherIsNight = false;
try {
    $weatherValidAt = new DateTimeImmutable((string) ($cityWeather['valid_at'] ?? 'now'));
    $weatherIsNight = (int) $weatherValidAt->setTimezone(new DateTimeZone('America/Cancun'))->format('G') < 6
        || (int) $weatherValidAt->setTimezone(new DateTimeZone('America/Cancun'))->format('G') >= 18;
} catch (Exception) {
    $weatherIsNight = false;
}
$weatherIcon = static function (string $description, bool $isNight): string {
    $normalized = mb_strtolower($description, 'UTF-8');
    $isRainy = preg_match('/lluvia|chubasco|tormenta|precipit|rain|shower|storm/', $normalized) === 1;
    $isCloudy = preg_match('/nubl|nube|cubierto|cloud|overcast/', $normalized) === 1;
    $label = $isRainy ? 'Rain' : ($isCloudy ? 'Clouds' : ($isNight ? 'Clear night' : 'Clear sky'));
    $sky = $isNight
        ? '<path class="weather-moon" d="M44 5a20 20 0 1 0 15 32A21 21 0 0 1 44 5Z"/>'
        : '<circle class="weather-sun" cx="43" cy="24" r="12"/><path class="weather-rays" d="M43 2v7m0 30v7M21 24h7m30 0h7M27.5 8.5l5 5m21 21 5 5m0-31-5 5m-21 21-5 5"/>';
    $cloud = '<path class="weather-cloud" d="M19 46h34a11 11 0 0 0 .6-22A17 17 0 0 0 21 20a13 13 0 0 0-2 26Z"/>';
    $rain = $isRainy
        ? '<path class="weather-rain" d="m27 51-3 7m17-7-3 7m17-7-3 7"/>'
        : '';
    $art = ($isCloudy || $isRainy) ? $sky . $cloud . $rain : $sky;
    return '<svg class="weather-icon" viewBox="0 0 72 72" role="img" aria-label="' . $label . '" xmlns="http://www.w3.org/2000/svg">' . $art . '</svg>';
};
$skyDescription = $lang === 'en' ? match (mb_strtolower($skyDescription, 'UTF-8')) {
    'despejado', 'cielo despejado' => 'Clear sky',
    'poco nuboso' => 'Mostly clear',
    'parcialmente nublado' => 'Partly cloudy',
    'nublado', 'cielo nublado', 'muy nuboso' => 'Cloudy',
    'cubierto' => 'Overcast',
    'lluvia' => 'Rain',
    'chubascos' => 'Showers',
    default => $skyDescription,
} : $skyDescription;
?>
<!doctype html>
<html lang="<?= $lang === 'en' ? 'en' : 'es-MX' ?>">
<head>
<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-5PBPWPZ5"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#092b3a"><meta name="description" content="<?= $e($tr('Thalassa compara el panorama meteorológico y las condiciones de playas de Cancún.','Thalassa compares the weather outlook and beach conditions in Cancun.')) ?>">
<link rel="canonical" href="https://cristobalgalindo.com/thalassa/">
<meta property="og:type" content="website">
<meta property="og:locale" content="<?= $lang === 'en' ? 'en_US' : 'es_MX' ?>">
<meta property="og:site_name" content="Thalassa">
<meta property="og:title" content="<?= $e($tr('Thalassa — ¿A qué playa voy hoy?','Thalassa — Which beach today?')) ?>">
<meta property="og:description" content="<?= $e($tr('Compara el oleaje previsto, el viento y el panorama del tiempo en las playas de Cancún.','Compare forecast waves, wind, and weather across Cancun beaches.')) ?>">
<meta property="og:url" content="https://cristobalgalindo.com/thalassa/<?= $lang === 'en' ? '?lang=en' : '' ?>">
<meta property="og:image" content="https://cristobalgalindo.com/thalassa/img/thalassa-og.jpg">
<meta property="og:image:secure_url" content="https://cristobalgalindo.com/thalassa/img/thalassa-og.jpg">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1734">
<meta property="og:image:height" content="907">
<meta property="og:image:alt" content="<?= $e($tr('Mar turquesa y arena clara en una playa de Cancún, imagen de Thalassa.','Turquoise water and pale sand on a Cancun beach, from Thalassa.')) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= $e($tr('Thalassa — ¿A qué playa voy hoy?','Thalassa — Which beach today?')) ?>">
<meta name="twitter:description" content="<?= $e($tr('Compara el oleaje previsto, el viento y el panorama del tiempo en las playas de Cancún.','Compare forecast waves, wind, and weather across Cancun beaches.')) ?>">
<meta name="twitter:image" content="https://cristobalgalindo.com/thalassa/img/thalassa-og.jpg">
<title><?= $e($tr('Thalassa — ¿A qué playa voy hoy?','Thalassa — Which beach today?')) ?></title>
<style>
:root{--navy:#092b3a;--sea:#147d83;--ink:#12313b;--muted:#60767b;--foam:#eaf5f1;--paper:#f7f8f4;--line:#dce7e2}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.5 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.shell{width:min(1080px,calc(100% - 36px));margin:auto}
.hero{color:white;background:radial-gradient(ellipse at 85% 0,#348f8f59,transparent 35%),linear-gradient(135deg,#082a38,#0d4653 60%,#176b70);padding:22px 0 68px}.bar{display:flex;justify-content:space-between;color:#d8ece6;font-size:12px;letter-spacing:.12em;text-transform:uppercase}.brand{font-weight:800;font-size:16px}.badge{display:inline-block;margin-top:38px;padding:7px 11px;border:1px solid #ffffff55;border-radius:99px;color:#d5ece5;font-size:11px;text-transform:uppercase;letter-spacing:.08em}h1{font:500 clamp(44px,7vw,76px)/.98 Georgia,serif;letter-spacing:-.04em;margin:22px 0}.tagline{font:clamp(19px,2.4vw,24px)/1.35 Georgia,serif;color:#c8e1db;margin:0 0 24px}.meta{font-size:13px;color:#d3e8e2}
.main{padding-bottom:48px}.intro{display:flex;justify-content:space-between;align-items:end;gap:22px;margin:-25px 0 22px;position:relative}.eyebrow{font-size:11px;text-transform:uppercase;letter-spacing:.12em;color:var(--sea);font-weight:800}.intro h2{font:500 clamp(28px,4vw,42px)/1.1 Georgia,serif;margin:6px 0}.intro p{color:var(--muted);margin:0}.rule,.tag{border:1px solid #cfe5df;background:var(--foam);color:#185c5d;border-radius:99px;padding:8px 12px;font-size:11px;font-weight:700;white-space:nowrap}
.cards{display:grid;gap:16px}.card{display:grid;grid-template-columns:210px 1fr;background:white;border:1px solid var(--line);border-radius:18px;overflow:hidden;box-shadow:0 14px 40px #092b3a12}.art{min-height:220px;position:relative;background:linear-gradient(160deg,#c9e5d9 0 42%,#237c83 43% 70%,#104f66 71%)}.art:before{content:"";position:absolute;width:100px;height:100px;right:25px;top:27px;border-radius:50%;background:#ffe0adcc}.art:after{content:"";position:absolute;left:-10%;right:-10%;bottom:-30px;height:90px;background:repeating-radial-gradient(ellipse at 50% 100%,transparent 0 20px,#e8faf188 21px 24px,transparent 25px 42px)}.delfines{background:linear-gradient(160deg,#d3e9df 0 42%,#207982 43% 70%,#0e5d70 71%)}.art.has-photo:before,.art.has-photo:after{display:none}.art-photo{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.art small{position:absolute;bottom:14px;left:15px;color:white;text-shadow:0 1px 8px #174653;font-size:9px;letter-spacing:.1em;text-transform:uppercase;z-index:1}.body{padding:21px 24px;display:flex;flex-direction:column}.top{display:flex;justify-content:space-between;align-items:center}.rank{display:grid;place-items:center;width:34px;height:34px;background:var(--foam);border-radius:11px;color:#12666a;font-weight:800}.name{font:500 28px/1.15 Georgia,serif;margin:13px 0 3px}.reason{font-size:13px;color:var(--muted);margin:0 0 16px}.metrics{display:grid;grid-template-columns:1fr 1fr;gap:10px}.metric{border:1px solid #e6eeea;border-radius:12px;padding:11px 13px;background:#fbfcfa}.label{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:#71858a;font-weight:800}.value{font-size:22px;font-weight:750;color:var(--navy);margin-top:3px}.value small,.note{font-size:11px;color:#71858a}.wind-value{display:flex;align-items:center;gap:7px}.wind-icon{width:25px;height:25px;flex:none}.wind-state{display:inline-block;margin-top:5px;border-radius:99px;padding:3px 8px;font-size:10px;font-weight:750}.wind-state.calm{color:#65777b;background:#edf1ef}.wind-state.light{color:#17696b;background:#e1f2ed}.wind-state.moderate{color:#8b5a13;background:#fff0d5}.wind-state.strong{color:#9c3e2c;background:#fde6df}.card-actions{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:stretch;gap:10px;margin-top:10px}.card-actions.no-report{grid-template-columns:1fr}.sargazo-report{min-width:0;margin-top:0;border:1px solid #d8eadf;border-radius:12px;padding:11px 13px;background:#f4faf5}.sargazo-report a{color:#185c5d;font-size:13px;font-weight:750;text-decoration:none}.sargazo-report .note{display:block;margin-top:3px}.maps-link{display:flex;align-items:center;justify-content:center;gap:9px;min-width:0;padding:12px 16px;border:1px solid #cfe5df;border-radius:12px;background:var(--foam);color:#185c5d;font-size:13px;font-weight:750;text-align:center;text-decoration:none;transition:background .15s ease,border-color .15s ease}.maps-link:hover{background:#dcefe8;border-color:#a9d3c7}.maps-link svg{width:20px;height:20px;flex:none}.foot{margin-top:auto;padding-top:13px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 16px;font-size:10px;color:#74868a}.foot-data{display:flex;flex-direction:column;gap:3px;min-width:0;overflow-wrap:anywhere}.foot-heading{font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#60767b}.foot-caveat{grid-column:1/-1;font-size:9px}.notice{padding:12px 14px;background:#fff5e6;border-radius:12px;color:#77571d;font-size:12px}.method{background:#eaf3ef;padding:30px 0}.method-grid{display:grid;grid-template-columns:1fr 1.5fr;gap:28px}.method h3{font:500 25px Georgia,serif;margin:0 0 8px}.method p,.method li{font-size:12px;color:#526c70}.footer{padding:18px 0 28px;color:#728489;font-size:10px}.footer-inner{border-top:1px solid #d5e4dd;padding-top:14px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px}
.city-weather{margin-top:22px;padding:16px 18px 14px;border:1px solid #ffffff35;border-radius:16px;background:#ffffff12;backdrop-filter:blur(8px)}.city-weather-head{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:13px}.city-weather-title{font-size:13px;font-weight:750;color:#fff}.city-weather-source,.city-weather-time{font-size:10px;color:#c8e1db}.city-weather-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:9px}.city-weather-stat{padding:9px 11px;border-radius:11px;background:#062b3670;min-width:0}.city-weather-stat .label{color:#b8d9d2;font-size:9px}.city-weather-value{font-size:17px;font-weight:750;color:white;margin-top:3px;line-height:1.25}.city-weather-value small{font-size:10px;font-weight:500;color:#c8e1db}.city-weather-foot{margin-top:10px;font-size:9px;color:#c8e1db}
@media(max-width:700px){.intro{display:block}.rule{display:inline-block;margin-top:13px}.card{grid-template-columns:1fr}.art{min-height:145px}.body{padding:18px}.card-actions,.card-actions.no-report{grid-template-columns:1fr}.method-grid{grid-template-columns:1fr}.foot{grid-template-columns:1fr}.foot-caveat{grid-column:auto}.city-weather{padding:14px}.city-weather-head{align-items:flex-start;flex-direction:column;gap:4px}.city-weather-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
.name a{color:inherit;text-decoration:none}.name a:hover{text-decoration:underline;text-decoration-color:#91beb2;text-underline-offset:4px}
.hero-content{display:grid;grid-template-columns:minmax(0,.92fr) minmax(0,1.08fr);align-items:center;gap:clamp(24px,4vw,52px);margin-top:36px}.hero-copy .badge{margin-top:0}.hero-copy h1{margin-top:22px}.city-weather{margin-top:0;padding:20px}.city-weather-head{align-items:flex-start}.city-weather-heading{min-width:0}.city-weather-summary{display:flex;align-items:center;gap:15px;margin:17px 0}.weather-icon{width:72px;height:72px;flex:none;overflow:visible}.weather-sun{fill:#f7cd77}.weather-moon{fill:#e5f0dd}.weather-rays{fill:none;stroke:#f7cd77;stroke-width:3;stroke-linecap:round}.weather-cloud{fill:#d8ebe3;stroke:#f3f8f2;stroke-width:1.5;stroke-linejoin:round}.weather-rain{fill:none;stroke:#9dd9e6;stroke-width:3;stroke-linecap:round}.city-weather-temperature{font-size:clamp(32px,4vw,46px);font-weight:800;line-height:1;color:#fff}.city-weather-temperature small{font-size:18px;font-weight:600;color:#d3e8e2}.city-weather-condition{margin-top:6px;color:#c8e1db;font-size:13px}.city-weather-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.city-weather-foot{line-height:1.45}
.badge a{color:inherit;text-decoration:underline;text-decoration-color:#ffffff80;text-underline-offset:3px}.badge a:hover{text-decoration-color:#fff}
.language-switch{display:flex;gap:7px;align-items:center;letter-spacing:0}.language-switch a{color:#d8ece6;text-decoration:none;padding:4px 6px;border:1px solid #ffffff45;border-radius:6px}.language-switch a.active{background:#ffffff20;color:#fff;border-color:#ffffff90}
@media(max-width:820px){.hero-content{grid-template-columns:1fr;gap:28px;margin-top:28px}.hero{padding-bottom:42px}.hero-copy h1{font-size:clamp(44px,10vw,70px)}.city-weather{padding:16px}}
</style></head><body>
<header class="hero"><div class="shell"><div class="bar"><div class="brand">◉ THALASSA</div><div class="language-switch"><span><?= $tr('Cancún · Quintana Roo','Cancun · Quintana Roo') ?></span><a class="<?= $lang === 'es' ? 'active' : '' ?>" href="?lang=es" lang="es">ES</a><a class="<?= $lang === 'en' ? 'active' : '' ?>" href="?lang=en" lang="en">EN</a></div></div>
<div class="hero-content"><div class="hero-copy">
<div class="badge"><?= $tr('Pronóstico de modelos','Model forecast') ?> · <a href="como-se-genera-este-ranking/?lang=<?= $lang ?>"><?= $tr('¿Cómo se genera este ranking?','How is this ranking made?') ?></a></div>
<h1><?= $tr('¿A qué playa<br>voy hoy?','Which beach<br>should I visit?') ?></h1><p class="tagline"><?= $tr('A ustedes les gusta la playa.','You like the beach.') ?><br><em><?= $tr('A mí me gustan los datos.','I like the data.') ?></em></p>
<div class="meta"><?= $tr('Datos generados:','Data generated:') ?> <strong><?= $e($payload['generated_at'] ?? $tr('Sin fecha','No date')) ?></strong> · <?= $tr('Periodo:','Period:') ?> <?= $e($dateText($payload['valid_period']['label'] ?? $tr('No disponible','Unavailable'))) ?></div>
</div>
<?php if (is_array($cityWeather) && isset($cityWeather['valid_label'])):
    $cityWeatherRetrieved = $dateText($cityWeather['retrieved_label'] ?? $cityWeather['retrieved_at'] ?? '');
?>
<section class="city-weather" aria-label="<?= $e($tr('Pronóstico general para Cancún','General forecast for Cancun')) ?>">
<div class="city-weather-head">
<div class="city-weather-heading"><div class="city-weather-source"><?= $tr('PRONÓSTICO MUNICIPAL','MUNICIPAL FORECAST') ?> · SMN / CONAGUA</div><div class="city-weather-title"><?= $tr('Panorama general de Cancún','Cancun weather overview') ?></div></div>
<?php if ($cityWeatherRetrieved !== ''): ?><div class="city-weather-time"><?= $tr('Consultado en el SMN','Retrieved from SMN') ?> · <?= $e($cityWeatherRetrieved) ?></div><?php endif; ?>
</div>
<div class="city-weather-summary"><?= $weatherIcon($skyDescription, $weatherIsNight) ?><div><div class="city-weather-temperature"><?php if (is_numeric($cityWeather['temperature_c']??null)): ?><?= number_format((float)$cityWeather['temperature_c'],1) ?><small> °C</small><?php else: ?>—<?php endif; ?></div><div class="city-weather-condition"><?= $e($skyDescription) ?></div></div></div>
<div class="city-weather-grid">
<?php if (is_numeric($cityWeather['wind_kmh']??null)): ?><div class="city-weather-stat"><div class="label"><?= $tr('Viento','Wind') ?></div><div class="city-weather-value"><?= number_format((float)$cityWeather['wind_kmh'],1) ?><small> km/h<?= is_string($cityWeather['wind_direction']??null)?' · '.$e($directionText($cityWeather['wind_direction'])):'' ?></small></div></div><?php endif; ?>
<?php if (is_numeric($cityWeather['wind_gust_kmh']??null)): ?><div class="city-weather-stat"><div class="label"><?= $tr('Rachas','Gusts') ?></div><div class="city-weather-value"><?= number_format((float)$cityWeather['wind_gust_kmh'],1) ?><small> km/h</small></div></div><?php endif; ?>
<?php if (is_numeric($cityWeather['cloud_cover_pct']??null)): ?><div class="city-weather-stat"><div class="label"><?= $tr('Nubosidad','Cloud cover') ?></div><div class="city-weather-value"><?= number_format((float)$cityWeather['cloud_cover_pct'],0) ?><small> %</small></div></div><?php endif; ?>
<?php if (is_numeric($cityWeather['precipitation_probability_pct']??null)): ?><div class="city-weather-stat"><div class="label"><?= $tr('Prob. de lluvia','Rain chance') ?></div><div class="city-weather-value"><?= number_format((float)$cityWeather['precipitation_probability_pct'],0) ?><small> %</small></div></div><?php endif; ?>
<?php if (is_numeric($cityWeather['relative_humidity_pct']??null)): ?><div class="city-weather-stat"><div class="label"><?= $tr('Humedad','Humidity') ?></div><div class="city-weather-value"><?= number_format((float)$cityWeather['relative_humidity_pct'],0) ?><small> %</small></div></div><?php endif; ?>
</div>
<div class="city-weather-foot">
<div><?= $tr('El pronóstico resume las condiciones previstas para todo el municipio de Benito Juárez.','This forecast summarizes expected conditions across the municipality of Benito Juarez.') ?></div>
<div><?= $tr('Hora de referencia del pronóstico','Forecast reference time') ?> · <?= $e($dateText($cityWeather['valid_label'])) ?></div>
</div>
</section>
<?php endif; ?></div></div></header>
<main class="shell main"><section class="intro"><div><div class="eyebrow"><?= $tr('Ranking de playas','Beach ranking') ?></div><h2><?= $tr('Mar más tranquilo, primero.','Calmest water, first.') ?></h2><p><?= $e($lang === 'en' ? 'Ranked by average wave height.' : ($payload['ranking_method'] ?? 'Ordenado por oleaje promedio.')) ?></p></div><div class="rule"><?= $tr('Menor oleaje · viento visible','Lower waves · wind shown') ?></div></section>
<section class="cards" aria-label="<?= $e($tr('Ranking de playas','Beach ranking')) ?>">
<?php foreach ($beaches as $i=>$b): $name=(string)($b['name']??'Playa'); $d=stripos($name,'Delfines')!==false; $photo=is_string($b['photo']??null)?$b['photo']:null; [$windLabel,$windForce,$windClass]=beaufortDescription((float)($b['wind']['mean_kmh']??0), $lang); $onshoreComponent=is_numeric($b['wind']['onshore_component_kmh']??null)?(float)$b['wind']['onshore_component_kmh']:null; $coordinates=$b['geometry']['coordinates']??[]; $mapsUrl=is_array($coordinates)&&count($coordinates)>=2&&is_numeric($coordinates[0])&&is_numeric($coordinates[1])?'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode(number_format((float)$coordinates[1],6,'.','').','.number_format((float)$coordinates[0],6,'.','')).'&travelmode=driving':null; ?>
<article class="card"><div class="art <?= $d?'delfines':'' ?> <?= $photo?'has-photo':'' ?>"<?= $photo?'':' aria-hidden="true"' ?>><?php if ($photo): ?><img class="art-photo" src="<?= $e($photo) ?>" alt="<?= $e($tr('Vista de ','View of ') . $name) ?>" loading="lazy" decoding="async"><?php endif; ?><small><?= $photo?$e($name).' · Cancún':$e($tr('Cancún · ilustración','Cancun · illustration')) ?></small></div><div class="body">
<div class="top"><span class="rank"><?= str_pad((string)($i+1),2,'0',STR_PAD_LEFT) ?></span><span class="tag"><?= $i===0?$tr('Menor oleaje del periodo','Lowest waves in this period'):$tr('Opción alternativa','Alternative option') ?></span></div>
<h3 class="name"><a href="<?= rawurlencode((string)$b['id']) ?>/?lang=<?= $lang ?>"><?= $e($name) ?></a></h3><p class="reason"><?= is_string($b['wind']['shoreline_facing']??null)?$e($tr('Costa ','Coast ') . $b['wind']['shoreline_facing']):'Cancún' ?></p>
<div class="metrics"><div class="metric"><div class="label"><?= $tr('Oleaje promedio','Average wave height') ?></div><div class="value"><?= number_format((float)($b['wave']['mean_m']??0),2) ?> <small>m</small></div><div class="note"><?= $tr('Máximo:','Maximum:') ?> <?= number_format((float)($b['wave']['max_m']??0),2) ?> m</div></div>
<div class="metric"><div class="label"><?= $onshoreComponent!==null && $onshoreComponent<0?$tr('Velocidad del viento mar afuera','Offshore wind speed'):$tr('Velocidad del viento hacia tierra','Onshore wind speed') ?></div><div class="value wind-value"><svg class="wind-icon" viewBox="0 0 32 36" aria-hidden="true"><path d="M8 34V5" fill="none" stroke="#60767b" stroke-width="2" stroke-linecap="round"/><path d="M9 7 29 3v13L9 12Z" fill="#e27a53"/><path d="m19 5-1 9M25 4l-1 11" stroke="#fff8ec" stroke-width="3"/><path d="M5 34h7" stroke="#60767b" stroke-width="2" stroke-linecap="round"/></svg><?= $onshoreComponent!==null?number_format(abs($onshoreComponent),1):'—' ?> <small>km/h</small></div><div class="note"><?= $tr('Velocidad promedio del viento a 10 metros:','Average wind speed at 10 meters:') ?> <strong><?= is_string($b['wind']['mean_direction_from']??null)?$e($b['wind']['mean_direction_from']).' ':'' ?><?= number_format((float)($b['wind']['mean_kmh']??0),1) ?> km/h</strong></div><span class="wind-state <?= $e($windClass) ?>">Beaufort <?= $e($windForce) ?> · <?= $e($windLabel) ?> (<?= $tr('viento total','total wind') ?>)</span></div></div>
<div class="card-actions <?= is_array($b['sargazo']??null)?'':'no-report' ?>">
<?php if (is_array($b['sargazo'] ?? null)): $report=$b['sargazo']; $ageDays=$report['source_age_days']??null; ?>
<div class="sargazo-report"><div class="label"><?= $tr('Reporte de sargazo · ','Sargassum report · ') ?><?= $e($report['source_name']??$tr('playa cercana','nearby beach')) ?></div>
<?php $statusLabel = $lang === 'en' && ($report['status'] ?? '') === 'sargazo-minimo' ? 'Minimal sargassum' : ($report['status_label']??$report['status']??$tr('Sin etiqueta','Unlabeled')); ?>
<?php if (is_string($report['source_url']??null)): ?><a href="<?= $e($report['source_url']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($statusLabel) ?></a><?php else: ?><strong><?= $e($statusLabel) ?></strong><?php endif; ?>
<span class="note"><?= $tr('Publicado:','Published:') ?> <?= $e($report['source_date']??$tr('sin fecha','no date')) ?><?= is_int($ageDays)?' · '.($lang === 'en' ? $e($ageDays).' days ago' : 'hace '.$e($ageDays).' días'):'' ?> · Sargazo.info</span></div>
<?php endif; ?>
<?php if ($mapsUrl !== null): ?><a class="maps-link" href="<?= $e($mapsUrl) ?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 21s7-6.2 7-12A7 7 0 1 0 5 9c0 5.8 7 12 7 12Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="9" r="2.3" stroke="currentColor" stroke-width="1.8"/></svg><span><?= $tr('Cómo llegar a ','Directions to ') ?><?= $e($name) ?></span></a><?php endif; ?>
</div>
<?php
$waveCell = $b['model_cells']['waves'] ?? $b['model_cell'] ?? null;
$windCell = $b['model_cells']['wind'] ?? null;
?>
<div class="foot">
  <div class="foot-data">
    <span class="foot-heading"><?= $tr('Oleaje','Waves') ?></span>
    <span><?= $e($payload['sources']['waves']??'Copernicus Marine') ?></span>
    <?php if (is_array($waveCell) && isset($waveCell['lat'], $waveCell['lon'])): ?>
      <span><?= $tr('Celda del modelo:','Model grid:') ?> <?= $e(number_format((float)$waveCell['lat'],3)) ?>, <?= $e(number_format((float)$waveCell['lon'],3)) ?><?php if (isset($waveCell['distance_km'])): ?> · <?= $e(number_format((float)$waveCell['distance_km'],1)) ?> km<?php endif; ?></span>
    <?php else: ?>
      <span><?= $tr('Celda del modelo no disponible','Model grid unavailable') ?></span>
    <?php endif; ?>
  </div>
  <div class="foot-data">
    <span class="foot-heading"><?= $tr('Viento','Wind') ?></span>
    <span><?= $e($payload['sources']['wind']??'GFS / Unidata') ?></span>
    <?php if (is_array($windCell) && isset($windCell['lat'], $windCell['lon'])): ?>
      <span><?= $tr('Celda del modelo:','Model grid:') ?> <?= $e(number_format((float)$windCell['lat'],3)) ?>, <?= $e(number_format((float)$windCell['lon'],3)) ?><?php if (isset($windCell['distance_km'])): ?> · <?= $e(number_format((float)$windCell['distance_km'],1)) ?> km<?php endif; ?></span>
    <?php else: ?>
      <span><?= $tr('Celda del modelo no disponible','Model grid unavailable') ?></span>
    <?php endif; ?>
  </div>
  <div class="foot-caveat"><?= $tr('Pronóstico del modelo; no es una medición en la playa.','Model forecast; not a beach measurement.') ?></div>
</div></div></article>
<?php endforeach; ?></section>
<?php if ($noticeMessage !== null): ?><p class="notice"><?= $e($noticeMessage) ?></p><?php endif; ?>
</main><section class="method"><div class="shell method-grid"><div><div class="eyebrow"><?= $tr('Cómo leerlo','How to read this') ?></div><h3><?= $tr('Una recomendación con contexto.','A recommendation with context.') ?></h3><p><?= $tr('La página ordena las playas según el pronóstico al momento de cargarla.','The page ranks beaches using the forecast available when it loads.') ?></p></div><ul>
<li><strong><?= $tr('Oleaje:','Waves:') ?></strong> <?= $tr('altura significativa promedio y máxima del periodo.','average and maximum significant wave height for the period.') ?></li><li><strong><?= $tr('Viento:','Wind:') ?></strong> <?= $tr('la rapidez media resume toda la velocidad; la categoría usa la escala Beaufort. La dirección indica de dónde viene. La proyección hacia tierra o mar afuera es solo la componente del viento medio perpendicular a una orientación costera aproximada, no otra medición.','average speed summarizes wind velocity; the category uses the Beaufort scale. Direction tells where the wind comes from. The onshore or offshore estimate is only the component of average wind perpendicular to an approximate coastline, not a separate measurement.') ?></li><li><strong><?= $tr('Sargazo:','Sargassum:') ?></strong> <?= $tr('reportes de Sargazo.info enlazados con la playa más cercana; la fecha publicada por esa fuente aparece en cada ficha y puede ser anterior a la consulta.','Sargazo.info reports are matched to the nearest beach. Each card shows the date published by the source, which may be older than the latest data retrieval.') ?></li><li><strong><?= $tr('Resolución:','Resolution:') ?></strong> <?= $tr('celdas de pronóstico cercanas; el GFS puede quedar varios kilómetros mar adentro.','nearby forecast grid cells; GFS cells may be several kilometers offshore.') ?></li><li><strong><?= $tr('Precaución:','Caution:') ?></strong> <?= $tr('el pronóstico no sustituye observaciones locales ni avisos oficiales.','forecasts do not replace local observations or official advisories.') ?></li>
</ul></div></section><footer class="footer"><div class="shell footer-inner"><span><strong>THALASSA</strong> · <?= $tr('Información marino-costera','Coastal information') ?></span><span><?= $tr('Pronóstico de modelos · no usar como aviso de seguridad','Model forecast · not a safety advisory') ?></span></div></footer>
</body></html>

