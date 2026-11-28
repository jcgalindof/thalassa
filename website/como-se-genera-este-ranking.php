<?php
declare(strict_types=1);
$baseUrl = 'https://cristobalgalindo.com/thalassa/';
$lang = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$tr = static fn(string $es, string $en): string => $lang === 'en' ? $en : $es;
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="<?= $lang === 'en' ? 'en' : 'es-MX' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#092b3a">
<meta name="description" content="<?= $escape($tr('Conoce de dónde salen los datos de Thalassa y cómo se ordenan las playas de Cancún.','Learn where Thalassa gets its data and how Cancun beaches are ranked.')) ?>">
<link rel="canonical" href="<?= $escape($baseUrl) ?>como-se-genera-este-ranking/">
<title><?= $escape($tr('¿Cómo se genera este ranking? | Thalassa','How is this ranking made? | Thalassa')) ?></title>
<style>
:root{--navy:#092b3a;--sea:#147d83;--ink:#12313b;--muted:#60767b;--foam:#eaf5f1;--paper:#f7f8f4;--line:#dce7e2}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.6 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.shell{width:min(860px,calc(100% - 36px));margin:auto}
.hero{color:#fff;background:radial-gradient(ellipse at 85% 0,#348f8f59,transparent 35%),linear-gradient(135deg,#082a38,#0d4653 60%,#176b70);padding:20px 0 48px}.bar{display:flex;justify-content:space-between;gap:14px;color:#d8ece6;font-size:12px;letter-spacing:.12em;text-transform:uppercase}.brand,.back{color:inherit;text-decoration:none}.brand{font-weight:800}.back{letter-spacing:0;text-transform:none}.back:hover,.brand:hover{text-decoration:underline}.eyebrow{margin-top:48px;color:#9ad0c1;font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase}h1{max-width:760px;margin:10px 0 12px;font:500 clamp(42px,8vw,70px)/1.02 Georgia,serif;letter-spacing:-.04em}.subtitle{max-width:660px;margin:0;color:#c8e1db;font:22px/1.4 Georgia,serif}
.main{padding:24px 0 48px}.lead,.section{padding:22px 24px;border:1px solid var(--line);border-radius:17px;background:#fff;box-shadow:0 10px 30px #092b3a0b}.lead{margin-top:-22px;position:relative}.lead strong{color:#185c5d}.section{margin-top:14px}.section h2{margin:0 0 8px;font:500 25px/1.2 Georgia,serif}.section p{margin:7px 0;color:#526c70}.sources{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:14px}.source{padding:16px;border:1px solid #e3ece7;border-radius:13px;background:#fbfcfa}.source h3{margin:0 0 5px;color:#185c5d;font-size:15px}.source p{margin:0;color:#526c70;font-size:14px}.steps{padding-left:22px;margin:8px 0 0}.steps li{padding:3px 0 3px 4px;color:#526c70}.small{font-size:13px!important;color:#71858a!important}.footer{padding:16px 0 28px;border-top:1px solid var(--line);color:#728489;font-size:11px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.footer a{color:#185c5d}
@media(max-width:620px){.hero{padding-bottom:38px}.eyebrow{margin-top:36px}.sources{grid-template-columns:1fr}.lead,.section{padding:18px}.back{max-width:150px;text-align:right}}
.language-switch{display:flex;gap:7px;align-items:center;letter-spacing:0}.language-switch a{color:#d8ece6;text-decoration:none;padding:4px 6px;border:1px solid #ffffff45;border-radius:6px}.language-switch a.active{background:#ffffff20;color:#fff;border-color:#ffffff90}
</style>
</head>
<body>
<header class="hero"><div class="shell">
<nav class="bar"><a class="brand" href="<?= $escape($baseUrl . '?lang=' . $lang) ?>">◉ THALASSA</a><div style="display:flex;align-items:center;gap:12px"><a class="back" href="<?= $escape($baseUrl . '?lang=' . $lang) ?>">← <?= $tr('Volver al ranking','Back to ranking') ?></a><span class="language-switch"><a class="<?= $lang === 'es' ? 'active' : '' ?>" href="?lang=es" lang="es">ES</a><a class="<?= $lang === 'en' ? 'active' : '' ?>" href="?lang=en" lang="en">EN</a></span></div></nav>
<div class="eyebrow"><?= $tr('Fuentes y método · Cancún','Sources and method · Cancun') ?></div>
<h1><?= $tr('¿Cómo se genera este ranking?','How is this ranking made?') ?></h1>
<p class="subtitle"><?= $tr('Una forma sencilla de comparar el oleaje previsto, con contexto sobre el viento y los reportes disponibles.','A simple way to compare forecast waves, with context from wind and available reports.') ?></p>
</div></header>
<main class="shell main">
<section class="lead"><strong><?= $tr('En pocas palabras:','In short:') ?></strong> <?= $tr('las playas se ordenan de menor a mayor oleaje promedio durante el periodo indicado. El primer lugar significa que el modelo prevé menos oleaje en ese periodo; no significa que la playa sea segura ni que las condiciones sean mejores para todas las personas.','beaches are sorted by average wave height, from lowest to highest, over the period shown. The top spot means the model forecasts lower waves for that period; it does not mean the beach is safe or best for everyone.') ?></section>
<section class="section"><h2><?= $tr('¿De dónde salen los datos?','Where does the data come from?') ?></h2>
<div class="sources">
<article class="source"><h3><?= $tr('Oleaje','Waves') ?> · Copernicus Marine</h3><p><?= $tr('Usamos el pronóstico de altura significativa de las olas. Para cada playa tomamos la celda del modelo más cercana a su punto de referencia y calculamos el promedio y el máximo del periodo.','We use forecast significant wave height. For each beach, we take the model grid cell closest to its reference point and calculate the period average and maximum.') ?></p></article>
<article class="source"><h3><?= $tr('Viento','Wind') ?> · NOAA / GFS</h3><p><?= $tr('El modelo GFS aporta el viento previsto a 10 metros de altura. Mostramos su velocidad y dirección. La parte que apunta hacia tierra se estima con la orientación aproximada de la costa y sirve como contexto; no decide el orden del ranking.','The GFS model provides forecast wind at 10 meters above the surface. We show its speed and direction. The onshore component is estimated from the approximate coastline orientation and provides context; it does not affect the ranking.') ?></p></article>
<article class="source"><h3><?= $tr('Panorama de Cancún','Cancun weather overview') ?> · SMN / CONAGUA</h3><p><?= $tr('Temperatura, viento, humedad, lluvia y descripción del cielo vienen del pronóstico horario municipal para Benito Juárez. Es una referencia general: no es una lectura en vivo de una estación ni describe cada playa por separado.','Temperature, wind, humidity, rain, and sky conditions come from the municipal hourly forecast for Benito Juarez. It is a general reference, not a live station reading or a description of each beach.') ?></p></article>
<article class="source"><h3><?= $tr('Reportes de sargazo','Sargassum reports') ?> · Sargazo.info</h3><p><?= $tr('Relacionamos cada playa con el reporte más cercano disponible, si está a 1.5 km o menos. Conservamos la fecha publicada por la fuente; la fecha en que descargamos los datos no significa que el reporte se haya actualizado ese día.','We match each beach to the nearest available report within 1.5 km. We keep the date published by the source; the date we retrieved the data does not mean the report was updated that day.') ?></p></article>
</div>
</section>
<section class="section"><h2><?= $tr('¿Cómo se arma el orden?','How is the ranking built?') ?></h2>
<ol class="steps">
<li><?= $tr('Tomamos las coordenadas de referencia de cada playa.','We start with the reference coordinates for each beach.') ?></li>
<li><?= $tr('Buscamos las celdas de pronóstico más cercanas y usamos las horas que comparten los modelos de oleaje y viento.','We find the nearest forecast grid cells and use the hours shared by the wave and wind models.') ?></li>
<li><?= $tr('Calculamos el oleaje promedio de cada playa para ese periodo y ordenamos de menor a mayor.','We calculate each beach’s average wave height for that period and sort from lowest to highest.') ?></li>
</ol>
<p><?= $tr('El viento y los reportes de sargazo ayudan a interpretar cada ficha, pero no cambian la posición en la lista.','Wind and sargassum reports add context to each beach card, but they do not change its position in the ranking.') ?></p>
</section>
<section class="section"><h2><?= $tr('Qué significan las fechas y qué límites hay','What the dates mean and what the limits are') ?></h2>
<p><?= $tr('<strong>“Datos generados”</strong> indica cuándo se preparó el archivo del pronóstico. <strong>“Periodo”</strong> indica las fechas y horas que cubre. El pronóstico de Cancún del SMN tiene su propia hora de consulta y de validez.','<strong>“Data generated”</strong> is when the forecast file was prepared. <strong>“Period”</strong> is the date and time range it covers. The SMN forecast for Cancun has its own retrieval and valid times.') ?></p>
<p><?= $tr('Los modelos cubren áreas amplias y sus celdas pueden quedar a varios kilómetros del punto de referencia. Por eso, distintas playas pueden mostrar valores iguales cuando comparten una celda. Son estimaciones a escala regional, no mediciones hechas en la arena.','Models cover broad areas, and their grid cells may be several kilometers from a beach reference point. Different beaches can show the same value when they share a cell. These are regional estimates, not measurements taken on the sand.') ?></p>
<p><?= $tr('Thalassa es un proyecto personal. La información sirve para comparar y explorar datos, no para decidir si es seguro nadar. Para seguridad, revisa las banderas, los avisos de Protección Civil y las condiciones observadas en el lugar.','Thalassa is a personal project. This information is for comparing and exploring data, not for deciding whether it is safe to swim. Check beach flags, local civil protection advisories, and conditions on site for safety.') ?></p>
<p class="small"><?= $tr('Fuentes consultadas:','Sources:') ?> <a href="https://marine.copernicus.eu/" target="_blank" rel="noopener noreferrer">Copernicus Marine</a> · <a href="https://www.ncei.noaa.gov/products/weather-climate-models/global-forecast" target="_blank" rel="noopener noreferrer">NOAA / GFS</a> · <a href="https://smn.conagua.gob.mx/es/web-service-api" target="_blank" rel="noopener noreferrer">SMN / CONAGUA</a> · <a href="https://sargazo.info/mapa-del-sargazo/" target="_blank" rel="noopener noreferrer">Sargazo.info</a>.</p>
</section>
</main>
<footer class="shell footer"><span><strong>THALASSA</strong> · <?= $tr('Datos de playas de Cancún','Beach data for Cancun') ?></span><a href="<?= $escape($baseUrl . '?lang=' . $lang) ?>"><?= $tr('Volver a la página principal','Back to home') ?></a></footer>
</body>
</html>
