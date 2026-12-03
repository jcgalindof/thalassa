#!/usr/bin/env python3
"""Validate the forecast and supporting JSON before publishing or archiving them."""

from __future__ import annotations

import json
import math
from datetime import datetime
from pathlib import Path


DATA = Path(__file__).resolve().parents[1] / "website" / "data"


def load(name: str) -> dict:
    with (DATA / name).open(encoding="utf-8") as stream:
        return json.load(stream)


def timestamp(value: str) -> datetime:
    parsed = datetime.fromisoformat(value)
    if parsed.utcoffset() is None:
        raise ValueError("Las fechas deben incluir zona horaria.")
    return parsed


def validate_forecast() -> int:
    forecast = load("weather.cun.json")
    timestamp(forecast["generated_at"])
    period = forecast["valid_period"]
    if timestamp(period["start"]) >= timestamp(period["end"]):
        raise ValueError("El periodo del pronóstico está vacío o invertido.")

    expected_ids = {
        feature["id"]
        for feature in load("beaches.cun.geojson")["features"]
        if feature["geometry"]["type"] == "Point"
    }
    beaches = forecast["beaches"]
    if not expected_ids or {beach["id"] for beach in beaches} != expected_ids:
        raise ValueError("El pronóstico debe incluir todas las playas del GeoJSON.")
    if len(beaches) != len(expected_ids):
        raise ValueError("El pronóstico contiene playas duplicadas.")

    for beach in beaches:
        for section, unit in (("wave", "m"), ("wind", "kmh")):
            stats = beach[section]
            mean, maximum = stats[f"mean_{unit}"], stats[f"max_{unit}"]
            if not (math.isfinite(mean) and math.isfinite(maximum)
                    and 0 <= mean <= maximum and stats["samples"] >= 2):
                raise ValueError(f"Datos de {section} inválidos para {beach['id']}.")
    return len(beaches)


def main() -> None:
    count = validate_forecast()

    municipal = load("weather.smn.cun.json")
    timestamp(municipal["retrieved_at"])
    timestamp(municipal["valid_at"])
    if municipal["locality_code"] != "CUN":
        raise ValueError("El pronóstico municipal debe corresponder a Cancún.")

    sargazo = load("sargazo.cun.json")
    timestamp(sargazo["retrieved_at"])
    if not sargazo["beaches"] or sargazo["record_count"] != len(sargazo["beaches"]):
        raise ValueError("El recuento de reportes de sargazo es inválido.")

    print(f"Tres JSON validados. Playas con pronóstico: {count}.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError) as error:
        raise SystemExit(f"Validación de los JSON: {error}") from None
