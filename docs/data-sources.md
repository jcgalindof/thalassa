# Fuentes iniciales de datos

Estado al 26 de noviembre de 2026. La revisión de documentación no equivale a una prueba de disponibilidad en producción.

| Fuente | Uso en el POC | Resolución y cobertura | Estado / límite |
|---|---|---|---|
| [Open-Meteo Marine API](https://open-meteo.com/en/docs/marine-weather-api) | Oleaje significativo, dirección y periodo; corrientes y temperatura superficial cuando estén disponibles. | Global. La documentación describe, entre otros, modelos de oleaje globales de 0.25° (aprox. 25 km) y GFS de 0.16° (aprox. 16 km); otros campos tienen mallas distintas. | Documentación revisada. La API permite selección de celda marina. La documentación advierte que corrientes/nivel del mar de malla ~8 km pueden ser poco precisos cerca de costa y no sirven para navegación costera. Medir qué celda devuelve para cada playa. Consulta en vivo pendiente por restricción de red del entorno. |
| [Open-Meteo Forecast API](https://open-meteo.com/en/docs) | Viento a 10 m, dirección y rachas sobre tierra o celda apropiada. | Pronóstico global; el modelo y su resolución deben guardarse con la respuesta. | Documentación revisada; consulta en vivo pendiente. No confundir viento pronosticado sobre tierra con viento marino medido junto a la playa. |
| [SIMAR+ DataHub / CONABIO](https://simar.conabio.gob.mx/plus/datahub/) | Contraste con modelos, productos marinos, boyas virtuales y observaciones; fuente prioritaria para investigar datos regionales mexicanos. | Catálogo incluye observación satelital, datos de campo, modelos, cartografía y boyas virtuales. La página describe boyas y estaciones meteorológicas/mareográficas en tiempo casi real, además de productos modelados. | Fuente institucional y catálogo revisados. Cada producto requiere inspección de metadatos para confirmar variable, frecuencia, licencia, método de acceso y distancia a costa. SIMAR publica un host de API, pero la portada no basta para confirmar una ruta estable o permisos de descarga. |
| [Tablero de Playas de IMPLAN Cancún](https://tablerodeplayas.implancancun.gob.mx/) | Fuente institucional para el inventario/nombres de playas y, si la interfaz expone estado oficial, futura referencia de avisos o banderas. | Playas de Cancún; interfaz web. | Confirma que Langosta y Delfines están en el inventario. No asumir que ofrece una API pública ni que la lectura actual del tablero equivale a una medición marina. |
| [SEMAR, Red de estaciones meteorológicas](https://meteorologia.semar.gob.mx/leermasredestaciones.html) | Posible contraste observacional de viento/condiciones atmosféricas. | Estaciones costeras; la ficha describe temperatura, humedad, precipitación, presión, dirección y velocidad del viento. | Fuente institucional identificada. La guía pública consultada indica que la obtención de datos puede requerir solicitud formal; no se asume que haya endpoint abierto automatizable. |

## Coordenadas de referencia

Los dos puntos en `data/beaches.geojson` son conversiones desde coordenadas publicadas en un reporte de calidad bacteriológica de agua de mar de SESA Quintana Roo de abril de 2014. Son referencias aproximadas, no polígonos oficiales ni ubicaciones garantizadas de una estación. Antes de usar se deben inspeccionar en un mapa y comprobar selección de celda marina.

- Langosta: 21° 08' 42.1" N, 86° 46' 54.3" W → 21.145028, -86.781750.
- Delfines: 21° 03' 37.3" N, 86° 46' 45.7" W → 21.060361, -86.779361.
- Fuente del reporte: [SESA Quintana Roo, resultados de calidad bacteriológica del agua de mar (abril de 2014)](https://salud.qroo.gob.mx/portal/descargas/playas/Resultados%20Agua%20de%20Mar%20Abril%202014.pdf).
- El tablero institucional actual también lista ambos nombres: [IMPLAN Cancún](https://tablerodeplayas.implancancun.gob.mx/).

## Criterios para aprobar una fuente

1. Se puede consultar sin pasos manuales no sostenibles y con condiciones de uso claras.
2. Entrega timestamps, unidades, proveedor/modelo y metadatos suficientes para auditar cada cifra.
3. La celda o estación usada queda documentada y es suficientemente representativa para la pregunta.
4. Se conoce el retraso y el comportamiento cuando el servicio falla o no actualiza.
5. No se interpreta una predicción regional como una medición puntual de playa ni como recomendación de seguridad.

## Pendientes de validación técnica

- Ejecutar consultas de una ubicación y dos ubicaciones para ambas APIs de Open-Meteo.
- Guardar la respuesta original y registrar coordenada solicitada frente a coordenada/celda efectiva.
- Inspeccionar en SIMAR+ las fichas de oleaje, viento, corriente y estaciones próximas a Cancún; confirmar endpoints, frecuencia, licencia y latencia por producto.
- Comparar si Langosta y Delfines obtienen celdas iguales o diferentes para cada variable.
- Buscar la fuente oficial de bandera/aviso de playa con fecha y mecanismo de actualización antes de incorporar cualquier etiqueta de riesgo.
