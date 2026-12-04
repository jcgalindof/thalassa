# Thalassa

POC de información marino-costera para playas de Cancún. El primer alcance compara Playa Langosta y Playa Delfines con viento y variables marinas, y deja trazables la fuente, ubicación, hora y resolución de cada dato.

[Consultar Thalassa](https://thalassa.cristobalgalindo.com/)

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

- `website/data/beaches.cun.geojson` contiene los puntos de referencia de las playas.
- `docs/data-sources.md` documenta la evaluación de las fuentes y su estado de validación.
- `scripts/` contiene la descarga, la normalización, la validación y la publicación de datos.
- `website/` contiene la interfaz PHP y los JSON que lee el sitio.

## Actualización y despliegue

El workflow [Refresh weather](.github/workflows/refresh-weather.yml) corre en un runner de GitHub. Descarga el oleaje de Copernicus Marine, el viento de GFS, el pronóstico municipal del SMN y los reportes de Sargazo.info. Valida `weather.cun.json`, `weather.smn.cun.json` y `sargazo.cun.json`, los publica por SFTP en DreamHost y comprueba el resultado por HTTPS. La actualización funciona con la Mac apagada.

El horario en `main` está configurado para el minuto **50 de cada hora** (`50 * * * *`). Las corridas programadas usan el modo `publish` y aparecen como `schedule` en el [historial de Actions](https://github.com/jcgalindof/thalassa/actions/workflows/refresh-weather.yml?query=event%3Aschedule).

### Ejecutarlo manualmente

En [Actions → Refresh weather](https://github.com/jcgalindof/thalassa/actions/workflows/refresh-weather.yml), abre **Run workflow** y elige un modo.

- `publish` genera, valida, publica y comprueba los tres JSON. Es el modo predeterminado.
- `preview` genera y valida los JSON y los deja como un artefacto descargable durante siete días.
- `check` verifica por SFTP que el servidor y la carpeta corresponden al subdominio y compara sus archivos con los JSON públicos.

### Configuración de GitHub Actions

El workflow usa los secretos `COPERNICUSMARINE_SERVICE_USERNAME` y `COPERNICUSMARINE_SERVICE_PASSWORD` para Copernicus, y `SFTP_HOST`, `SFTP_USERNAME`, `SFTP_PASSWORD`, `SFTP_REMOTE_PATH` y `SFTP_KNOWN_HOSTS` para DreamHost. El usuario SFTP pertenece al subdominio de Thalassa. `SFTP_KNOWN_HOSTS` contiene la entrada verificada del servidor SSH.

El workflow guarda los JSON generados como artefactos en Actions. Los NetCDF se escriben en `data/raw/` durante la corrida. La publicación se limita a los tres JSON y verifica sus fechas antes de sustituir los archivos del hosting.

### Desarrollo local

Para generar los JSON en una copia local, usa Python 3.12, instala las dependencias y configura el acceso a Copernicus Marine.

```bash
python -m pip install -r requirements-weather.txt
python scripts/update_weather.py
python scripts/validate_weather_json.py
```

Para tareas puntuales, `scripts/fetch_smn_weather.py` consulta el SMN, `scripts/fetch_sargazo.py` consulta Sargazo.info y `scripts/build_weather_json.py` procesa NetCDF ya descargados. El lanzador `scripts/refresh_weather_with_git.py` conserva el flujo local con snapshots en Git.

## Interpretación de los datos

El panorama general de Cancún muestra la hora de validez del pronóstico municipal del SMN. Cada reporte de sargazo se asocia a la playa de referencia más cercana (hasta 1.5 km) y conserva la fecha publicada por Sargazo.info. El viento incluye la dirección meteorológica derivada de U/V y una componente hacia playa basada en la orientación costera aproximada de `beaches.cun.geojson`. El oleaje y el viento representan celdas de modelos globales.

## Fichas de playa y Search Console

`website/playa.php` renderiza la ficha individual de cada playa usando `beaches.cun.geojson`, los pronósticos y los reportes de sargazo. Apache resuelve las rutas limpias `/playa-ID/` con una sola plantilla; las solicitudes con `?playa=ID` responden con un 301 hacia la URL limpia. `website/sitemap.php` publica el sitemap dinámico en `/sitemap.xml` y toma las playas directamente del GeoJSON. `website/robots.txt` declara esa ubicación del sitemap.

El sitemap público está en [thalassa.cristobalgalindo.com/sitemap.xml](https://thalassa.cristobalgalindo.com/sitemap.xml). Antes de enviarlo en **Sitemaps** de Google Search Console, comprueba que sus enlaces, las etiquetas canónicas y la referencia de `robots.txt` usen el subdominio.
