#!/usr/bin/env python3
"""Refresh weather sources and rebuild the website JSON files."""

from __future__ import annotations

import argparse
import subprocess
import sys
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
FETCH_SCRIPT = ROOT / "scripts" / "fetch_model_data.py"
BUILD_SCRIPT = ROOT / "scripts" / "build_weather_json.py"
SARGAZO_SCRIPT = ROOT / "scripts" / "fetch_sargazo.py"
SMN_SCRIPT = ROOT / "scripts" / "fetch_smn_weather.py"


def main() -> int:
    parser = argparse.ArgumentParser(
        description=(
            "Descarga Copernicus, GFS, el pronóstico municipal del SMN y reportes "
            "de sargazo; guarda los NetCDF crudos y reconstruye los JSON del sitio."
        )
    )
    parser.add_argument(
        "--hours", type=int, default=48, help="Ventana de pronóstico en horas."
    )
    parser.add_argument(
        "--start",
        help="Inicio UTC opcional, por ejemplo 2026-11-28T00:00:00Z.",
    )
    parser.add_argument(
        "--margin",
        type=float,
        default=0.04,
        help="Margen alrededor de las playas en grados (por defecto: 0.04).",
    )
    args = parser.parse_args()
    if args.hours < 1:
        parser.error("--hours debe ser al menos 1")
    if args.margin < 0:
        parser.error("--margin no puede ser negativo")

    fetch_command = [
        sys.executable,
        str(FETCH_SCRIPT),
        "--hours",
        str(args.hours),
        "--margin",
        str(args.margin),
    ]
    if args.start:
        fetch_command.extend(["--start", args.start])

    print("Paso 1/4: consulta de Copernicus y GFS", flush=True)
    subprocess.run(fetch_command, cwd=ROOT, check=True)

    print("\nPaso 2/4: pronóstico municipal del SMN", flush=True)
    smn_result = subprocess.run(
        [sys.executable, str(SMN_SCRIPT)], cwd=ROOT, check=False
    )
    if smn_result.returncode:
        print(
            "Aviso: no se actualizó el SMN; se usará el último pronóstico municipal "
            "disponible, si existe.",
            file=sys.stderr,
            flush=True,
        )

    print("\nPaso 3/4: consulta de reportes de sargazo", flush=True)
    sargazo_result = subprocess.run(
        [sys.executable, str(SARGAZO_SCRIPT)], cwd=ROOT, check=False
    )
    if sargazo_result.returncode:
        print(
            "Aviso: no se actualizó Sargazo.info; se usará el último snapshot "
            "disponible, si existe.",
            file=sys.stderr,
            flush=True,
        )

    print("\nPaso 4/4: cruce y generación del JSON", flush=True)
    subprocess.run([sys.executable, str(BUILD_SCRIPT)], cwd=ROOT, check=True)
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (OSError, subprocess.CalledProcessError) as error:
        print(f"Error: {error}", file=sys.stderr)
        raise SystemExit(1)
