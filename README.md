# Thalassa

POC de información marino-costera para playas de Cancún. El primer alcance compara Playa Langosta y Playa Delfines con viento y variables marinas, y deja trazables la fuente, ubicación, hora y resolución de cada dato.

## Objetivo del primer POC

Comprobar qué información pública se puede obtener de forma reproducible para dos playas con exposiciones distintas, cómo cambia el pronóstico por ubicación y qué límites impone la resolución de los modelos. El POC describe condiciones; no declara que una playa sea segura para nadar ni sustituye banderas, Protección Civil o avisos oficiales.

## Plan de trabajo

1. **Preparar el repositorio.** Mantener datos de referencia, documentación de fuentes, código de ingesta y una interfaz mínima en carpetas separadas. Registrar unidades, zona horaria, coordenadas solicitadas y coordenadas de la celda devuelta por el modelo.
2. **Validar fuentes.** Consultar documentación y metadatos oficiales; probar endpoints en ejecución; guardar muestras con fecha de consulta; comparar cobertura, frecuencia, licencia, resolución espacial, retraso y estabilidad.
3. **Fijar los puntos de prueba.** Usar puntos aproximados de Playa Langosta y Playa Delfines en WGS84. Confirmar en mapa que los puntos caen en mar y revisar qué celda de modelo representa cada uno.
4. **Construir el adaptador de datos.** Obtener viento y oleaje/corriente, normalizar unidades y timestamps a hora local de Cancún, conservar proveedor/modelo y detectar datos faltantes o atrasados.
5. **Evaluar si el dato sirve a escala de playa.** Comparar las celdas y series de ambas playas. Si el modelo las agrupa, mostrarlo explícitamente y buscar una observación o fuente de mayor resolución antes de afirmar diferencias locales.
6. **Entregar el POC.** Una vista sencilla con mapa, condiciones actuales/pronóstico, fuente y hora de actualización; junto con un registro reproducible de las pruebas y limitaciones.

## Estructura

- `data/beaches.geojson`: puntos de referencia iniciales.
- `docs/data-sources.md`: evaluación y estado de validación de fuentes.
- `src/`: adaptadores y lógica del POC (por construir).
- `app/`: interfaz (por construir).

## Estado

Hay scripts para descargar Copernicus Marine, GFS, el pronóstico horario municipal del SMN y reportes de sargazo. El flujo recomendado, con respaldo de los JSON en Git, se ejecuta con:

```bash
python scripts/refresh_weather_with_git.py
```

Antes de actualizar, guarda y sube a GitHub un snapshot de los archivos JSON del sitio. Después ejecuta la cadena de descarga y, si termina correctamente, guarda y sube los JSON nuevos en otro commit. Si la cadena falla, restaura los JSON al snapshot anterior. Los NetCDF originales se conservan localmente en `data/raw/` y no se agregan a Git. El comando actualiza `website/data/weather.smn.cun.json` y `website/data/sargazo.cun.json` cuando responden las fuentes y genera un pronóstico en estado `draft`; si el SMN o Sargazo.info no responden, conserva su último archivo y continúa.

El repositorio debe tener configurado el remoto y la rama debe poder subirse con `git push`. El lanzador solo prepara estos tres JSON: `weather.cun.json`, `weather.smn.cun.json` y `sargazo.cun.json`; si hay otros archivos ya preparados para commit, se detiene para no incluir cambios ajenos. Para ejecutar la actualización sin snapshots automáticos de Git, usa `python scripts/update_weather.py`.

Para consultar únicamente el pronóstico municipal del SMN:

```bash
python scripts/fetch_smn_weather.py
```

Para consultar únicamente los reportes de Sargazo.info:

```bash
python scripts/fetch_sargazo.py
```

Para procesar NetCDF ya descargados sin volver a consultar Copernicus/GFS:

```bash
python scripts/build_weather_json.py
```

### Actualización automática cada seis horas en macOS

El lanzador [refresh_weather_every_6h.sh](scripts/refresh_weather_every_6h.sh) usa el mismo flujo con snapshots de Git, también consulta sargazo y puede reenviar los argumentos de `update_weather.py`. Para instalarlo en el cron del usuario, abre `crontab -e` y agrega:

```cron
20 */6 * * * /bin/zsh /Volumes/External/thalassa/scripts/refresh_weather_every_6h.sh >> /tmp/thalassa-weather-cron.log 2>&1
```

Corre a las 00:20, 06:20, 12:20 y 18:20 según la zona horaria local del Mac. Comprueba la entrada con `crontab -l`. El Mac debe estar despierto y el volumen External montado; el watcher SFTP de VS Code debe estar activo para subir los JSON modificados al sitio.

El flujo se ha ejecutado manualmente; todavía no está configurado como tarea programada. El panorama general de Cancún usa el pronóstico horario municipal del SMN y muestra su hora de validez; no es una observación de estación. El reporte de sargazo se asocia a la playa de referencia más cercana (hasta 1.5 km) y conserva la fecha publicada por Sargazo.info; no se debe interpretar como una observación actual si su fecha es anterior. El viento incluye dirección meteorológica derivada de U/V y una componente hacia playa calculada con la orientación costera aproximada guardada en `beaches.cun.geojson`; esa orientación debe validarse contra una línea de costa detallada. El pronóstico describe celdas de modelos globales, no condiciones medidas en cada playa ni avisos de seguridad.

### Fichas de playa y Search Console

`website/playa.php` renderiza la ficha individual de cada playa usando `beaches.cun.geojson`, los pronósticos y los reportes de sargazo. Apache resuelve las rutas limpias `/playa-ID/` con una sola plantilla; las solicitudes con `?playa=ID` responden con un 301 hacia la URL limpia. `website/sitemap.php` publica el sitemap dinámico en `/sitemap.xml` y toma las playas directamente del GeoJSON. `website/robots.txt` declara esa ubicación del sitemap.

Después de subir los archivos al hosting, envía `https://cristobalgalindo.com/thalassa/sitemap.xml` desde la sección **Sitemaps** de Google Search Console.
