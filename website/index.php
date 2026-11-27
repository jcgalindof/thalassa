<?php
declare(strict_types=1);
$dataPath = __DIR__ . '/data/draft.json';
$payload = is_file($dataPath) ? json_decode((string) file_get_contents($dataPath), true) : null;
if (!is_array($payload) || !is_array($payload['beaches'] ?? null)) {
    http_response_code(503);
    $payload = ['status'=>'unavailable','generated_at'=>'Sin datos','valid_period'=>['label'=>'No disponible'],'sources'=>[],'beaches'=>[],'notice'=>'No hay datos disponibles.'];
}
$beaches = $payload['beaches'];
usort($beaches, static fn(array $a, array $b): int => ($a['wave']['mean_m'] ?? INF) <=> ($b['wave']['mean_m'] ?? INF));
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isDraft = ($payload['status'] ?? 'draft') !== 'live';
?>
<!doctype html>
<html lang="es-MX"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#092b3a"><meta name="description" content="Thalassa compara oleaje y viento en playas de Cancún.">
<title>Thalassa — ¿A qué playa voy hoy?</title>
<style>
:root{--navy:#092b3a;--sea:#147d83;--ink:#12313b;--muted:#60767b;--foam:#eaf5f1;--paper:#f7f8f4;--line:#dce7e2}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.5 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.shell{width:min(1080px,calc(100% - 36px));margin:auto}
.hero{color:white;background:radial-gradient(ellipse at 85% 0,#348f8f59,transparent 35%),linear-gradient(135deg,#082a38,#0d4653 60%,#176b70);padding:22px 0 68px}.bar{display:flex;justify-content:space-between;color:#d8ece6;font-size:12px;letter-spacing:.12em;text-transform:uppercase}.brand{font-weight:800;font-size:16px}.badge{display:inline-block;margin-top:38px;padding:7px 11px;border:1px solid #ffffff55;border-radius:99px;color:#d5ece5;font-size:11px;text-transform:uppercase;letter-spacing:.08em}h1{font:500 clamp(44px,7vw,76px)/.98 Georgia,serif;letter-spacing:-.04em;margin:22px 0}.tagline{font:clamp(19px,2.4vw,24px)/1.35 Georgia,serif;color:#c8e1db;margin:0 0 24px}.meta{font-size:13px;color:#d3e8e2}
.main{padding-bottom:48px}.intro{display:flex;justify-content:space-between;align-items:end;gap:22px;margin:-25px 0 22px;position:relative}.eyebrow{font-size:11px;text-transform:uppercase;letter-spacing:.12em;color:var(--sea);font-weight:800}.intro h2{font:500 clamp(28px,4vw,42px)/1.1 Georgia,serif;margin:6px 0}.intro p{color:var(--muted);margin:0}.rule,.tag{border:1px solid #cfe5df;background:var(--foam);color:#185c5d;border-radius:99px;padding:8px 12px;font-size:11px;font-weight:700;white-space:nowrap}
.cards{display:grid;gap:16px}.card{display:grid;grid-template-columns:210px 1fr;background:white;border:1px solid var(--line);border-radius:18px;overflow:hidden;box-shadow:0 14px 40px #092b3a12}.art{min-height:220px;position:relative;background:linear-gradient(160deg,#c9e5d9 0 42%,#237c83 43% 70%,#104f66 71%)}.art:before{content:"";position:absolute;width:100px;height:100px;right:25px;top:27px;border-radius:50%;background:#ffe0adcc}.art:after{content:"";position:absolute;left:-10%;right:-10%;bottom:-30px;height:90px;background:repeating-radial-gradient(ellipse at 50% 100%,transparent 0 20px,#e8faf188 21px 24px,transparent 25px 42px)}.delfines{background:linear-gradient(160deg,#d3e9df 0 42%,#207982 43% 70%,#0e5d70 71%)}.art small{position:absolute;bottom:14px;left:15px;color:white;text-shadow:0 1px 8px #174653;font-size:9px;letter-spacing:.1em;text-transform:uppercase;z-index:1}.body{padding:21px 24px;display:flex;flex-direction:column}.top{display:flex;justify-content:space-between;align-items:center}.rank{display:grid;place-items:center;width:34px;height:34px;background:var(--foam);border-radius:11px;color:#12666a;font-weight:800}.name{font:500 28px/1.15 Georgia,serif;margin:13px 0 3px}.reason{font-size:13px;color:var(--muted);margin:0 0 16px}.metrics{display:grid;grid-template-columns:1fr 1fr;gap:10px}.metric{border:1px solid #e6eeea;border-radius:12px;padding:11px 13px;background:#fbfcfa}.label{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:#71858a;font-weight:800}.value{font-size:22px;font-weight:750;color:var(--navy);margin-top:3px}.value small,.note{font-size:11px;color:#71858a}.foot{margin-top:auto;padding-top:13px;display:flex;justify-content:space-between;gap:10px;font-size:10px;color:#74868a}.notice{padding:12px 14px;background:#fff5e6;border-radius:12px;color:#77571d;font-size:12px}.method{background:#eaf3ef;padding:30px 0}.method-grid{display:grid;grid-template-columns:1fr 1.5fr;gap:28px}.method h3{font:500 25px Georgia,serif;margin:0 0 8px}.method p,.method li{font-size:12px;color:#526c70}.footer{padding:18px 0 28px;color:#728489;font-size:10px}.footer-inner{border-top:1px solid #d5e4dd;padding-top:14px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px}
@media(max-width:700px){.intro{display:block}.rule{display:inline-block;margin-top:13px}.card{grid-template-columns:1fr}.art{min-height:145px}.body{padding:18px}.method-grid{grid-template-columns:1fr}.foot{flex-direction:column}}
</style></head><body>
<header class="hero"><div class="shell"><div class="bar"><div class="brand">◉ THALASSA</div><div>Cancún · Quintana Roo</div></div>
<div class="badge"><?= $isDraft ? 'Muestra del POC · no es información en vivo' : 'Condiciones disponibles' ?></div>
<h1>¿A qué playa<br>voy hoy?</h1><p class="tagline">A ustedes les gusta la playa.<br><em>A mí me gustan los datos.</em></p>
<div class="meta">Datos generados: <strong><?= $e($payload['generated_at'] ?? 'Sin fecha') ?></strong> · Periodo: <?= $e($payload['valid_period']['label'] ?? 'No disponible') ?></div></div></header>
<main class="shell main"><section class="intro"><div><div class="eyebrow">Ranking de playas</div><h2>Mar más tranquilo, primero.</h2><p><?= $e($payload['ranking_method'] ?? 'Ordenado por oleaje promedio.') ?></p></div><div class="rule">Menor oleaje · viento visible</div></section>
<section class="cards" aria-label="Ranking de playas">
<?php foreach ($beaches as $i=>$b): $name=(string)($b['name']??'Playa'); $d=stripos($name,'Delfines')!==false; ?>
<article class="card"><div class="art <?= $d?'delfines':'' ?>" aria-hidden="true"><small>Cancún · ilustración</small></div><div class="body">
<div class="top"><span class="rank"><?= str_pad((string)($i+1),2,'0',STR_PAD_LEFT) ?></span><span class="tag"><?= $i===0?'Menor oleaje del periodo':'Opción alternativa' ?></span></div>
<h3 class="name"><?= $e($name) ?></h3><p class="reason"><?= $e($b['summary']??'') ?></p>
<div class="metrics"><div class="metric"><div class="label">Oleaje promedio</div><div class="value"><?= number_format((float)($b['wave']['mean_m']??0),2) ?> <small>m</small></div><div class="note">Máximo: <?= number_format((float)($b['wave']['max_m']??0),2) ?> m</div></div>
<div class="metric"><div class="label">Viento promedio</div><div class="value"><?= number_format((float)($b['wind']['mean_kmh']??0),1) ?> <small>km/h</small></div><div class="note">A 10 m de altura</div></div></div>
<div class="foot"><span>Oleaje: <?= $e($payload['sources']['waves']??'Copernicus Marine') ?> · Viento: <?= $e($payload['sources']['wind']??'GFS / Unidata') ?></span><span>Celda cercana, no medición en playa</span></div></div></article>
<?php endforeach; ?></section>
<?php if(!empty($payload['notice'])): ?><p class="notice"><?= $e($payload['notice']) ?></p><?php endif; ?>
</main><section class="method"><div class="shell method-grid"><div><div class="eyebrow">Cómo leerlo</div><h3>Una recomendación con contexto.</h3><p>PHP lee el JSON y ordena las playas en el servidor al cargar la página.</p></div><ul>
<li><strong>Oleaje:</strong> altura significativa promedio y máxima del periodo.</li><li><strong>Viento:</strong> velocidad derivada de U/V a 10 m, convertida a km/h.</li><li><strong>Resolución:</strong> celdas de pronóstico cercanas; el GFS puede quedar varios kilómetros mar adentro.</li><li><strong>Precaución:</strong> el pronóstico no sustituye observaciones locales ni avisos oficiales.</li>
</ul></div></section><footer class="footer"><div class="shell footer-inner"><span><strong>THALASSA</strong> · POC de información marino-costera</span><span>Valores de muestra · no usar como aviso de seguridad</span></div></footer>
</body></html>

