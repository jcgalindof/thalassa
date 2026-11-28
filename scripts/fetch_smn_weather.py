#!/usr/bin/env python3
"""Fetch the SMN hourly municipal forecast for Benito Juarez (Cancun)."""

from __future__ import annotations

import argparse
import gzip
import json
import sys
import unicodedata
import urllib.error
import urllib.request
from datetime import datetime, timezone
from pathlib import Path
from zoneinfo import ZoneInfo


ROOT = Path(__file__).resolve().parents[1]
DEFAULT_OUTPUT = ROOT / "website" / "data" / "weather.smn.cun.json"
ENDPOINT = "https://smn.conagua.gob.mx/tools/GUI/webservices/index.php?method=3"
SOURCE_PAGE = "https://smn.conagua.gob.mx/es/web-service-api"
LOCAL_TZ = ZoneInfo("America/Cancun")
MONTHS_ES = ("ene", "feb", "mar", "abr", "may", "jun", "jul", "ago", "sep", "oct", "nov", "dic")


def normalize(value: str) -> str:
    decomposed = unicodedata.normalize("NFKD", value.casefold())
    return "".join(char for char in decomposed if not unicodedata.combining(char)).strip()


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Descarga el pronóstico horario municipal del SMN para Cancún."
    )
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    return parser.parse_args()


def fetch_rows() -> list[dict]:
    request = urllib.request.Request(
        ENDPOINT,
        headers={
            "Accept": "application/json, application/octet-stream",
            "User-Agent": "Thalassa hobby project/0.1",
        },
    )
    try:
        with urllib.request.urlopen(request, timeout=45) as response:
            body = response.read()
    except urllib.error.HTTPError as error:
        detail = error.read(500).decode("utf-8", errors="replace")
        raise RuntimeError(f"El servicio del SMN respondió HTTP {error.code}: {detail}") from error
    except urllib.error.URLError as error:
        raise RuntimeError(f"No se pudo conectar con el servicio del SMN: {error.reason}") from error

    if body.startswith(b"\x1f\x8b"):
        try:
            body = gzip.decompress(body)
        except OSError as error:
            raise RuntimeError("El SMN devolvió un archivo gzip inválido.") from error

    try:
        payload = json.loads(body.decode("utf-8-sig"))
    except (UnicodeDecodeError, json.JSONDecodeError) as error:
        raise RuntimeError("La respuesta del SMN no contiene JSON válido.") from error

    def collect_records(value: object) -> list[dict]:
        if isinstance(value, list):
            return [record for item in value for record in collect_records(item)]
        if not isinstance(value, dict):
            return []
        if any(key in value for key in ("nmun", "municipio")) and any(
            key in value for key in ("hloc", "dloc")
        ):
            return [value]
        return [record for item in value.values() for record in collect_records(item)]

    rows = collect_records(payload)

    if not isinstance(rows, list) or not rows:
        raise RuntimeError("El SMN no devolvió registros horarios en el formato esperado.")
    return [row for row in rows if isinstance(row, dict)]


def parse_valid_time(row: dict) -> datetime | None:
    raw = str(row.get("hloc", row.get("dloc", ""))).strip()
    if not raw:
        return None
    for fmt in ("%Y%m%dT%H", "%Y%m%dT%H%M", "%Y-%m-%dT%H:%M:%S", "%Y-%m-%d %H:%M:%S"):
        try:
            value = datetime.strptime(raw, fmt)
            return value.replace(tzinfo=LOCAL_TZ)
        except ValueError:
            continue
    try:
        value = datetime.fromisoformat(raw.replace("Z", "+00:00"))
        return value.replace(tzinfo=LOCAL_TZ) if value.tzinfo is None else value.astimezone(LOCAL_TZ)
    except ValueError:
        return None


def number(row: dict, *keys: str) -> float | None:
    for key in keys:
        value = row.get(key)
        if value is None or str(value).strip() == "":
            continue
        try:
            return float(str(value).strip().replace(",", "."))
        except ValueError:
            continue
    return None


def compass_from_degrees(degrees: float) -> str:
    directions = ("N", "NE", "E", "SE", "S", "SW", "W", "NW")
    return directions[int((degrees % 360 + 22.5) // 45) % 8]


def build_document(rows: list[dict]) -> dict:
    candidates = []
    for row in rows:
        municipality = normalize(str(row.get("nmun", row.get("municipio", ""))))
        state = normalize(str(row.get("nes", row.get("estado", ""))))
        if municipality not in {"benito juarez", "cancun"}:
            continue
        if state and state not in {"quintana roo", "q. roo"}:
            continue
        valid_at = parse_valid_time(row)
        if valid_at is not None:
            candidates.append((valid_at, row))

    if not candidates:
        raise RuntimeError("No encontré el pronóstico horario del municipio Benito Juárez/Cancún.")

    now = datetime.now(LOCAL_TZ)
    upcoming = [(valid_at, row) for valid_at, row in candidates if valid_at >= now]
    if upcoming:
        valid_at, row = min(upcoming, key=lambda item: item[0])
    else:
        valid_at, row = min(candidates, key=lambda item: abs((item[0] - now).total_seconds()))

    wind_direction_deg = number(row, "dirvieng", "wind_direction_deg")
    wind_direction_label = str(row.get("dirvienc", row.get("wind_direction", ""))).strip()
    if not wind_direction_label and wind_direction_deg is not None:
        wind_direction_label = compass_from_degrees(wind_direction_deg)

    retrieved_local = datetime.now(LOCAL_TZ)
    document = {
        "locality_code": "CUN",
        "locality": "Cancún",
        "municipality": str(row.get("nmun", "Benito Juárez")).strip(),
        "state": str(row.get("nes", "Quintana Roo")).strip(),
        "kind": "municipal_hourly_forecast",
        "source": "Servicio Meteorológico Nacional · CONAGUA",
        "source_page": SOURCE_PAGE,
        "source_endpoint": ENDPOINT,
        "retrieved_at": datetime.now(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z"),
        "retrieved_label": f"{retrieved_local.day} {MONTHS_ES[retrieved_local.month - 1]}, {retrieved_local:%H:%M} h · hora de Cancún",
        "valid_at": valid_at.isoformat(timespec="minutes"),
        "valid_label": f"{valid_at.day} {MONTHS_ES[valid_at.month - 1]}, {valid_at:%H:%M} h",
        "forecast_hour": int(number(row, "nhor") or 0),
        "temperature_c": number(row, "temp"),
        "wind_kmh": number(row, "velvien"),
        "wind_direction": wind_direction_label or None,
        "wind_direction_deg": wind_direction_deg,
        "wind_gust_kmh": number(row, "raf"),
        "cloud_cover_pct": number(row, "cc"),
        "precipitation_mm": number(row, "prec"),
        "precipitation_probability_pct": number(row, "probprec"),
        "relative_humidity_pct": number(row, "hr"),
        "sky_description": str(row.get("desciel", "")).strip() or None,
        "coordinates": {
            "lat": number(row, "lat"),
            "lon": number(row, "lon"),
        },
        "notice": "Pronóstico horario para el municipio; no es una lectura en vivo de una estación ni representa condiciones puntuales de cada playa.",
    }
    return document


def main() -> int:
    args = parse_args()
    output = args.output if args.output.is_absolute() else ROOT / args.output
    document = build_document(fetch_rows())
    output.parent.mkdir(parents=True, exist_ok=True)
    temporary = output.with_suffix(output.suffix + ".tmp")
    temporary.write_text(json.dumps(document, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    temporary.replace(output)
    print(f"Pronóstico SMN: {document['municipality']}, {document['valid_label']}")
    print(f"Archivo: {output}")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (OSError, RuntimeError) as error:
        print(f"Error: {error}", file=sys.stderr)
        raise SystemExit(1)
