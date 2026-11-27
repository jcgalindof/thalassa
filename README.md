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

Fase 1 iniciada. Los puntos de referencia y la evaluación documental de fuentes están registrados. La conexión en vivo sigue pendiente: este entorno de trabajo no pudo resolver los dominios de API durante la prueba de red. No se debe considerar validada la disponibilidad operativa hasta ejecutar las consultas desde un entorno con acceso a Internet.
