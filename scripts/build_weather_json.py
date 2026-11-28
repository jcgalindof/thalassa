#!/usr/bin/env python3
"""Join the latest Copernicus waves and GFS wind NetCDF files into web JSON."""

from __future__ import annotations

import argparse
import json
import math
import sys
from datetime import datetime, timezone
from pathlib import Path
from zoneinfo import ZoneInfo

try:
    import numpy as np
    import xarray as xr
except ImportError as error:  # pragma: no cover - gives a helpful CLI message
    raise SystemExit(
        "Este script requiere numpy y xarray. Ejecútalo con el Python del entorno "
        "Anaconda donde instalaste Copernicus Marine Toolbox."
    ) from error


ROOT = Path(__file__).resolve().parents[1]
BEACHES_FILE = ROOT / "website" / "data" / "beaches.cun.geojson"
SARGAZO_FILE = ROOT / "website" / "data" / "sargazo.cun.json"
WAVES_DIR = ROOT / "data" / "raw" / "copernicusmarine"
WIND_DIR = ROOT / "data" / "raw" / "GFS"
DEFAULT_OUTPUT = ROOT / "website" / "data" / "weather.cun.json"
LOCAL_TZ = ZoneInfo("America/Cancun")
MONTHS_ES = ("ene", "feb", "mar", "abr", "may", "jun", "jul", "ago", "sep", "oct", "nov", "dic")

WAVE_SOURCE = "Copernicus Marine · cmems_mod_glo_wav_anfc_0.083deg_PT3H-i"
WIND_SOURCE = "Unidata / NOAA NCEP GFS 0.25° · viento a 10 m"


def arguments() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description=(
            "Cruza los NetCDF recientes por playa y crea website/data/weather.cun.json."
        )
    )
    parser.add_argument("--waves", type=Path, help="NetCDF Copernicus específico.")
    parser.add_argument("--wind", type=Path, help="NetCDF GFS específico.")
    parser.add_argument(
        "--output", type=Path, default=DEFAULT_OUTPUT, help="JSON de salida."
    )
    return parser.parse_args()


def latest_file(directory: Path, pattern: str) -> Path:
    candidates = list(directory.glob(pattern))
    if not candidates:
        raise FileNotFoundError(
            f"No encontré archivos {pattern!r} en {directory.relative_to(ROOT)}"
        )
    return max(candidates, key=lambda path: (path.stat().st_mtime, path.name))


def resolve_input(path: Path | None, directory: Path, pattern: str) -> Path:
    selected = path if path is not None else latest_file(directory, pattern)
    if not selected.is_absolute():
        selected = ROOT / selected
    if not selected.is_file():
        raise FileNotFoundError(f"No existe el NetCDF: {selected}")
    return selected


def forecast_time_dimension(dataset: xr.Dataset, source_name: str) -> str:
    """Find the datetime axis used by a model dataset, even if its name varies."""
    if "time" in dataset.dims and "time" in dataset.coords:
        coordinate = dataset.coords["time"]
        if np.issubdtype(coordinate.dtype, np.datetime64):
            return "time"

    candidates = []
    for dimension in dataset.dims:
        if dimension not in dataset.coords:
            continue
        coordinate = dataset.coords[dimension]
        if coordinate.dims != (dimension,) or coordinate.size < 2:
            continue
        if np.issubdtype(coordinate.dtype, np.datetime64):
            candidates.append(dimension)

    if len(candidates) == 1:
        return candidates[0]
    if not candidates:
        raise ValueError(f"No encontré una dimensión temporal de pronóstico en {source_name}.")
    raise ValueError(
        f"Encontré varias dimensiones temporales en {source_name}: {', '.join(candidates)}."
    )


def haversine_km(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    lat1_rad, lat2_rad = math.radians(lat1), math.radians(lat2)
    delta_lat = math.radians(lat2 - lat1)
    delta_lon = math.radians((lon2 - lon1 + 180) % 360 - 180)
    a = (
        math.sin(delta_lat / 2) ** 2
        + math.cos(lat1_rad) * math.cos(lat2_rad) * math.sin(delta_lon / 2) ** 2
    )
    return 6371.0088 * 2 * math.asin(math.sqrt(a))


def model_cells(
    dataset: xr.Dataset, variable: str, times: np.ndarray, time_dimension: str
) -> list[dict]:
    if variable not in dataset:
        raise ValueError(
            f"Falta la variable {variable!r}; el archivo trae: "
            f"{', '.join(dataset.data_vars)}"
        )
    if "latitude" not in dataset.coords or "longitude" not in dataset.coords:
        raise ValueError("El NetCDF debe tener coordenadas latitude y longitude.")

    data = dataset[variable].sel({time_dimension: times})
    cells: list[dict] = []
    for latitude in dataset.latitude.values:
        for longitude in dataset.longitude.values:
            cell_values = data.sel(latitude=latitude, longitude=longitude).values
            values = np.asarray(cell_values, dtype=float).reshape(-1)
            # A cell is usable only if it has a value at every shared timestamp.
            if values.size == len(times) and np.isfinite(values).all():
                cells.append(
                    {
                        "lat": float(latitude),
                        "lon": ((float(longitude) + 180) % 360) - 180,
                        "values": values,
                    }
                )
    return cells


def nearest_cell(
    cells: list[dict], latitude: float, longitude: float, source_name: str
) -> tuple[dict, float]:
    if not cells:
        raise ValueError(f"{source_name} no tiene celdas con datos completos.")
    cell = min(
        cells,
        key=lambda item: haversine_km(latitude, longitude, item["lat"], item["lon"]),
    )
    return cell, haversine_km(latitude, longitude, cell["lat"], cell["lon"])


def nearest_wind_values(
    wind: xr.Dataset,
    times: np.ndarray,
    latitude: float,
    longitude: float,
    time_dimension: str,
) -> tuple[dict, np.ndarray, np.ndarray, np.ndarray, float]:
    u_name = "u-component_of_wind_height_above_ground"
    v_name = "v-component_of_wind_height_above_ground"
    missing = [name for name in (u_name, v_name) if name not in wind]
    if missing:
        raise ValueError(f"Faltan variables GFS: {', '.join(missing)}")

    u = wind[u_name]
    v = wind[v_name]
    for dimension in set(u.dims).union(v.dims):
        if dimension in {time_dimension, "latitude", "longitude"}:
            continue
        if dimension not in wind.coords:
            raise ValueError(f"No puedo identificar la dimensión GFS {dimension!r}.")
        coordinate = wind[dimension]
        if np.issubdtype(coordinate.dtype, np.datetime64):
            if coordinate.size != 1:
                raise ValueError("El NetCDF GFS contiene más de un ciclo de ejecución.")
            u = u.isel({dimension: 0})
            v = v.isel({dimension: 0})
            continue
        if coordinate.size == 1:
            level = float(coordinate.values.reshape(-1)[0])
        else:
            level = float(coordinate.sel({dimension: 10}, method="nearest").values)
        if not math.isclose(level, 10.0, abs_tol=0.01):
            raise ValueError(
                f"El archivo GFS no está en viento a 10 m (nivel {level:g})."
            )
        u = u.sel({dimension: level})
        v = v.sel({dimension: level})

    # The GFS longitude axis is 0–360; the query point may be -180–180.
    model_longitude = longitude % 360
    u = u.sel(latitude=latitude, longitude=model_longitude, method="nearest")
    v = v.sel(latitude=latitude, longitude=model_longitude, method="nearest")
    u_values = np.asarray(
        u.sel({time_dimension: times}).squeeze(drop=True).values, dtype=float
    ).reshape(-1)
    v_values = np.asarray(
        v.sel({time_dimension: times}).squeeze(drop=True).values, dtype=float
    ).reshape(-1)
    speed_kmh = np.hypot(u_values, v_values) * 3.6
    if speed_kmh.size != len(times) or not np.isfinite(speed_kmh).all():
        raise ValueError("Hay valores de viento faltantes en el periodo común.")

    cell_lat = float(u.latitude.values)
    cell_lon = ((float(u.longitude.values) + 180) % 360) - 180
    distance = haversine_km(latitude, longitude, cell_lat, cell_lon)
    return {"lat": cell_lat, "lon": cell_lon}, speed_kmh, u_values, v_values, distance


def wind_direction_from(u_ms: float, v_ms: float) -> tuple[float | None, str | None]:
    """Return the meteorological bearing the wind comes from, plus an 8-point compass label."""
    if math.hypot(u_ms, v_ms) < 0.05:
        return None, None
    bearing = (math.degrees(math.atan2(-u_ms, -v_ms)) + 360) % 360
    directions = ("N", "NE", "E", "SE", "S", "SW", "W", "NW")
    label = directions[int((bearing + 22.5) // 45) % len(directions)]
    return bearing, label


def onshore_component_kmh(
    u_ms: float, v_ms: float, seaward_bearing_deg: float
) -> float:
    """Positive values blow from sea toward land along the beach's approximate normal."""
    landward_bearing = math.radians((seaward_bearing_deg + 180) % 360)
    east_component_kmh = u_ms * 3.6
    north_component_kmh = v_ms * 3.6
    return (
        east_component_kmh * math.sin(landward_bearing)
        + north_component_kmh * math.cos(landward_bearing)
    )


def time_label(start: np.datetime64, end: np.datetime64) -> str:
    start_utc = datetime.fromtimestamp(
        start.astype("datetime64[s]").astype(int), tz=timezone.utc
    )
    end_utc = datetime.fromtimestamp(
        end.astype("datetime64[s]").astype(int), tz=timezone.utc
    )
    local_start = start_utc.astimezone(LOCAL_TZ)
    local_end = end_utc.astimezone(LOCAL_TZ)
    return (
        f"{local_start.day} {MONTHS_ES[local_start.month - 1]}, "
        f"{local_start:%H:%M}–{local_end.day} {MONTHS_ES[local_end.month - 1]}, "
        f"{local_end:%H:%M} · hora de Cancún"
    )


def sargazo_reports() -> list[dict]:
    if not SARGAZO_FILE.is_file():
        return []
    with SARGAZO_FILE.open(encoding="utf-8") as stream:
        document = json.load(stream)
    reports = document.get("beaches", [])
    return [report for report in reports if isinstance(report, dict)]


def report_for_beach(latitude: float, longitude: float, reports: list[dict]) -> dict | None:
    candidates = []
    for report in reports:
        coordinates = report.get("coordinates", {})
        try:
            report_lat = float(coordinates["lat"])
            report_lon = float(coordinates["lon"])
        except (KeyError, TypeError, ValueError):
            continue
        distance = haversine_km(latitude, longitude, report_lat, report_lon)
        candidates.append((distance, report))
    if not candidates:
        return None

    distance, report = min(candidates, key=lambda candidate: candidate[0])
    if distance > 1.5:
        return None

    source_date = str(report.get("source_date", ""))
    age_days = None
    try:
        parsed_date = datetime.fromisoformat(source_date.replace("Z", "+00:00"))
        if parsed_date.tzinfo is None:
            parsed_date = parsed_date.replace(tzinfo=LOCAL_TZ)
        age_days = max(0, (datetime.now(LOCAL_TZ).date() - parsed_date.astimezone(LOCAL_TZ).date()).days)
    except ValueError:
        pass

    return {
        "status": report.get("status"),
        "status_label": report.get("status_label"),
        "source_name": report.get("name"),
        "source_id": report.get("source_id"),
        "source_date": source_date,
        "source_age_days": age_days,
        "source_url": report.get("source_url"),
        "distance_km": round(distance, 2),
    }


def build_payload(wave_path: Path, wind_path: Path) -> dict:
    with BEACHES_FILE.open(encoding="utf-8") as stream:
        catalog = json.load(stream)
    features = catalog.get("features", [])
    if not features:
        raise ValueError(f"No encontré playas en {BEACHES_FILE}")
    reports = sargazo_reports()

    with xr.open_dataset(wave_path) as waves, xr.open_dataset(wind_path) as wind:
        wave_time_dimension = forecast_time_dimension(waves, "Copernicus")
        wind_time_dimension = forecast_time_dimension(wind, "GFS")
        wave_times = np.asarray(waves[wave_time_dimension].values).astype("datetime64[ns]")
        wind_times = np.asarray(wind[wind_time_dimension].values).astype("datetime64[ns]")
        common_times = np.intersect1d(wave_times, wind_times)
        if common_times.size == 0:
            raise ValueError("Copernicus y GFS no comparten horarios de pronóstico.")

        wave_cells = model_cells(waves, "VHM0", common_times, wave_time_dimension)
        forecast_beaches = []
        for feature in features:
            beach_id = feature.get("id")
            properties = feature.get("properties", {})
            geometry = feature.get("geometry", {})
            if geometry.get("type") != "Point":
                continue
            longitude, latitude = geometry["coordinates"]

            wave_cell, wave_distance = nearest_cell(
                wave_cells, latitude, longitude, "Copernicus"
            )
            wave_values = wave_cell["values"]
            wind_cell, wind_values, wind_u, wind_v, wind_distance = nearest_wind_values(
                wind, common_times, latitude, longitude, wind_time_dimension
            )
            mean_u_ms = float(np.mean(wind_u))
            mean_v_ms = float(np.mean(wind_v))
            mean_direction_deg, mean_direction_label = wind_direction_from(
                mean_u_ms, mean_v_ms
            )
            facing_bearing = properties.get("shoreline_facing_deg")
            exposure_component = (
                onshore_component_kmh(mean_u_ms, mean_v_ms, float(facing_bearing))
                if facing_bearing is not None
                else None
            )
            forecast_beaches.append(
                {
                    "id": beach_id,
                    "model_cells": {
                        "waves": {
                            "lat": round(wave_cell["lat"], 6),
                            "lon": round(wave_cell["lon"], 6),
                            "distance_km": round(wave_distance, 2),
                        },
                        "wind": {
                            "lat": round(wind_cell["lat"], 6),
                            "lon": round(wind_cell["lon"], 6),
                            "distance_km": round(wind_distance, 2),
                        },
                    },
                    "wave": {
                        "mean_m": round(float(np.mean(wave_values)), 2),
                        "max_m": round(float(np.max(wave_values)), 2),
                        "samples": int(wave_values.size),
                    },
                    "wind": {
                        "mean_kmh": round(float(np.mean(wind_values)), 1),
                        "max_kmh": round(float(np.max(wind_values)), 1),
                        "shoreline_facing": properties.get("shoreline_facing_label"),
                        "mean_direction_from_deg": (
                            round(mean_direction_deg, 1)
                            if mean_direction_deg is not None
                            else None
                        ),
                        "mean_direction_from": mean_direction_label,
                        "onshore_component_kmh": (
                            round(exposure_component, 1)
                            if exposure_component is not None
                            else None
                        ),
                        "samples": int(wind_values.size),
                    },
                    "sargazo": report_for_beach(latitude, longitude, reports),
                }
            )

    if not forecast_beaches:
        raise ValueError("No se pudo generar pronóstico para ninguna playa.")

    for beach in forecast_beaches:
        wave_distance = beach["model_cells"]["waves"]["distance_km"]
        wind_distance = beach["model_cells"]["wind"]["distance_km"]
        beach["summary"] = (
            f"Pronóstico de modelo; celdas usadas a {wave_distance:.1f} km "
            f"(oleaje) y {wind_distance:.1f} km (viento) del punto de referencia."
        )

    return {
        "status": "draft",
        "generated_at": datetime.now(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z"),
        "valid_period": {
            "start": np.datetime_as_string(common_times[0], unit="s") + "Z",
            "end": np.datetime_as_string(common_times[-1], unit="s") + "Z",
            "label": time_label(common_times[0], common_times[-1]),
        },
        "ranking_method": (
            "Ordenado por menor oleaje significativo promedio en los horarios "
            "comunes de ambos modelos; el viento se muestra como contexto."
        ),
        "sources": {"waves": WAVE_SOURCE, "wind": WIND_SOURCE},
        "notice": (
            "Pronósticos de modelos globales, no mediciones en cada playa ni "
            "avisos de seguridad. Varias playas pueden compartir una misma celda."
        ),
        "beaches": forecast_beaches,
    }


def main() -> int:
    args = arguments()
    wave_path = resolve_input(args.waves, WAVES_DIR, "waves_*.nc")
    wind_path = resolve_input(args.wind, WIND_DIR, "gfs_wind_10m_*.nc")
    output = args.output if args.output.is_absolute() else ROOT / args.output

    payload = build_payload(wave_path, wind_path)
    output.parent.mkdir(parents=True, exist_ok=True)
    temporary = output.with_suffix(output.suffix + ".tmp")
    temporary.write_text(
        json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
    )
    temporary.replace(output)

    print(f"Oleaje: {wave_path.relative_to(ROOT)}")
    print(f"Viento:  {wind_path.relative_to(ROOT)}")
    print(f"Playas con pronóstico: {len(payload['beaches'])}")
    print(f"Periodo: {payload['valid_period']['label']}")
    print(f"JSON:    {output}")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (OSError, RuntimeError, ValueError, KeyError) as error:
        print(f"Error: {error}", file=sys.stderr)
        raise SystemExit(1)
