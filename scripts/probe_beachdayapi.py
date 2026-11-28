#!/usr/bin/env python3
"""Inspect one page of Mexico beach records from Beach Day API.

Reads BEACHDAY_API_KEY from .vscode/keys.env, makes one 1-credit list request,
prints only records near Cancun, and stores the raw response under ignored data/raw/.
"""

from __future__ import annotations

import json
import math
import os
import sys
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import Request, urlopen


ROOT = Path(__file__).resolve().parents[1]
KEYS_FILE = ROOT / ".vscode" / "keys.env"
OUTPUT_FILE = ROOT / "data" / "raw" / "beachdayapi" / "mexico-beaches-page-0.json"


def load_api_key() -> str | None:
    key = os.environ.get("BEACHDAY_API_KEY")
    if key:
        return key.strip()

    if not KEYS_FILE.is_file():
        return None

    for raw_line in KEYS_FILE.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        name, value = line.split("=", 1)
        if name.strip().removeprefix("export ").strip() == "BEACHDAY_API_KEY":
            return value.strip().strip("\"'")
    return None


def distance_km(lat: float, lon: float, target_lat: float, target_lon: float) -> float:
    earth_radius_km = 6371.0
    phi1, phi2 = math.radians(lat), math.radians(target_lat)
    d_phi = math.radians(target_lat - lat)
    d_lam = math.radians(target_lon - lon)
    haversine = math.sin(d_phi / 2) ** 2 + math.cos(phi1) * math.cos(phi2) * math.sin(d_lam / 2) ** 2
    return 2 * earth_radius_km * math.asin(math.sqrt(haversine))


def main() -> int:
    api_key = load_api_key()
    if not api_key:
        print("No encontré BEACHDAY_API_KEY en .vscode/keys.env ni en el entorno.")
        return 2

    query = urlencode({"country": "Mexico", "limit": 200})
    request = Request(
        f"https://beachdayapi.com/v1/beaches?{query}",
        headers={"Authorization": f"Bearer {api_key}", "Accept": "application/json"},
    )
    del api_key

    try:
        with urlopen(request, timeout=30) as response:
            payload = json.load(response)
    except HTTPError as error:
        print(f"La API respondió HTTP {error.code}.")
        try:
            details = json.loads(error.read().decode("utf-8"))
            if isinstance(details, dict):
                print(json.dumps(details, ensure_ascii=False))
        except (UnicodeDecodeError, json.JSONDecodeError):
            pass
        return 1
    except URLError as error:
        print(f"No se pudo conectar con Beach Day API: {error.reason}")
        return 1

    OUTPUT_FILE.parent.mkdir(parents=True, exist_ok=True)
    OUTPUT_FILE.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

    rows = payload.get("results", []) if isinstance(payload, dict) else []
    print(f"Registros devueltos: {len(rows)} · total reportado: {payload.get('count', 'n/d')}")
    print(f"Respuesta completa guardada en: {OUTPUT_FILE.relative_to(ROOT)}")
    print("Playas a 50 km o menos del centro de Cancún (21.1619, -86.8515):")

    nearby = []
    for row in rows:
        try:
            lat, lon = float(row["latitude"]), float(row["longitude"])
        except (KeyError, TypeError, ValueError):
            continue
        distance = distance_km(lat, lon, 21.1619, -86.8515)
        if distance <= 50:
            nearby.append((distance, row))

    for distance, row in sorted(nearby, key=lambda item: item[0]):
        print(json.dumps({
            "id": row.get("id"),
            "name": row.get("name"),
            "state": row.get("state"),
            "country": row.get("country"),
            "latitude": row.get("latitude"),
            "longitude": row.get("longitude"),
            "distance_from_cancun_km": round(distance, 1),
        }, ensure_ascii=False))

    if payload.get("count", len(rows)) > len(rows):
        print("La API reporta más registros que esta página; esta consulta no incluye páginas siguientes.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
