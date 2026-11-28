#!/usr/bin/env python3
"""Fetch the public Cancun beach-status snapshot from Sargazo.info."""

from __future__ import annotations

import argparse
import json
import sys
import urllib.error
import urllib.request
import unicodedata
from datetime import datetime, timezone
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
DEFAULT_OUTPUT = ROOT / "website" / "data" / "sargazo.cun.json"
SOURCE_PAGE = "https://sargazo.info/mapa-del-sargazo/"
ENDPOINT = "https://sargazo.info/wp-admin/admin-ajax.php?action=sargazo_mapa_filtros"


def normalize(value: str) -> str:
    decomposed = unicodedata.normalize("NFKD", value.casefold())
    return "".join(char for char in decomposed if not unicodedata.combining(char)).strip()


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Guarda el último reporte público de playas de Cancún en JSON."
    )
    parser.add_argument(
        "--output", type=Path, default=DEFAULT_OUTPUT, help="Ruta del JSON de salida."
    )
    return parser.parse_args()


def fetch_payload() -> dict:
    request = urllib.request.Request(
        ENDPOINT,
        headers={
            "Accept": "application/json",
            "User-Agent": "Thalassa hobby project/0.1",
        },
    )
    try:
        with urllib.request.urlopen(request, timeout=45) as response:
            payload = json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as error:
        detail = error.read(500).decode("utf-8", errors="replace")
        raise RuntimeError(f"Sargazo.info respondió HTTP {error.code}: {detail}") from error
    except urllib.error.URLError as error:
        raise RuntimeError(f"No se pudo conectar con Sargazo.info: {error.reason}") from error
    except (UnicodeDecodeError, json.JSONDecodeError) as error:
        raise RuntimeError("Sargazo.info no devolvió JSON válido.") from error

    if payload.get("success") is not True or not isinstance(payload.get("data"), list):
        raise RuntimeError("La respuesta no tiene el formato esperado (success/data).")
    return payload


def build_document(payload: dict) -> dict:
    rows = [
        row
        for row in payload["data"]
        if isinstance(row, dict) and normalize(str(row.get("muni", ""))) == "cancun"
    ]
    beaches = []
    for row in rows:
        try:
            latitude = float(row["lat"])
            longitude = float(row["lng"])
            source_id = int(row["id"])
        except (KeyError, TypeError, ValueError):
            continue
        if not (-90 <= latitude <= 90 and -180 <= longitude <= 180):
            continue

        beaches.append(
            {
                "source_id": source_id,
                "name": str(row.get("nombre", "")),
                "municipality": str(row.get("muni", "")),
                "coordinates": {"lat": latitude, "lon": longitude},
                "status": str(row.get("nivel", "")),
                "status_label": str(row.get("label", "")),
                "status_color": str(row.get("color", "")),
                "source_date": str(row.get("fecha", "")),
                "source_url": str(row.get("url", "")),
                "thumbnail_url": str(row.get("thumb", "")),
            }
        )

    if not beaches:
        raise RuntimeError("La respuesta no contiene playas de Cancún con coordenadas.")

    return {
        "locality_code": "CUN",
        "locality": "Cancún",
        "source": "Sargazo.info · Red de Monitoreo de Sargazo",
        "source_page": SOURCE_PAGE,
        "source_endpoint": ENDPOINT,
        "retrieved_at": datetime.now(timezone.utc)
        .replace(microsecond=0)
        .isoformat()
        .replace("+00:00", "Z"),
        "record_count": len(beaches),
        "notice": (
            "Cada playa conserva la fecha publicada por la fuente. La fecha de "
            "descarga no significa que el reporte se haya actualizado ese día."
        ),
        "beaches": beaches,
    }


def main() -> int:
    args = parse_args()
    output = args.output if args.output.is_absolute() else ROOT / args.output
    payload = fetch_payload()
    document = build_document(payload)
    output.parent.mkdir(parents=True, exist_ok=True)
    temporary = output.with_suffix(output.suffix + ".tmp")
    temporary.write_text(
        json.dumps(document, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
    )
    temporary.replace(output)
    print(f"Registros de Cancún: {document['record_count']}")
    print(f"Descargado: {document['retrieved_at']}")
    print(f"Archivo: {output}")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (OSError, RuntimeError) as error:
        print(f"Error: {error}", file=sys.stderr)
        raise SystemExit(1)
