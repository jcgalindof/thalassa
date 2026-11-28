#!/usr/bin/env python3
"""Manually download small Cancun forecast subsets from Copernicus and GFS.

This script saves source NetCDF files under data/raw/. It does not generate or
modify website/data/weather.cun.json; that normalization step is intentionally
separate while the source data are being validated.
"""

from __future__ import annotations

import argparse
import json
import shutil
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timedelta, timezone
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
BEACHES_FILE = ROOT / "website" / "data" / "beaches.cun.geojson"
COPERNICUS_DIR = ROOT / "data" / "raw" / "copernicusmarine"
GFS_DIR = ROOT / "data" / "raw" / "GFS"

COPERNICUS_DATASET = "cmems_mod_glo_wav_anfc_0.083deg_PT3H-i"
GFS_NCSS_URL = (
    "https://tds.scigw.unidata.ucar.edu/thredds/ncss/grid/"
    "grib/NCEP/GFS/Global_0p25deg/TwoD/dataset"
)
GFS_U_VARIABLE = "u-component_of_wind_height_above_ground"
GFS_V_VARIABLE = "v-component_of_wind_height_above_ground"


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description=(
            "Download raw Copernicus wave and Unidata GFS wind NetCDF subsets "
            "for the beaches in website/data/beaches.cun.geojson."
        )
    )
    parser.add_argument(
        "--hours",
        type=int,
        default=48,
        help="Forecast window to request, in hours (default: 48).",
    )
    parser.add_argument(
        "--start",
        help=(
            "UTC start timestamp, e.g. 2026-11-28T00:00:00Z. By default, "
            "uses the current UTC time rounded down to a 3-hour boundary."
        ),
    )
    parser.add_argument(
        "--margin",
        type=float,
        default=0.04,
        help="Degrees added around the beach coordinates (default: 0.04).",
    )
    parser.add_argument(
        "--skip-copernicus",
        action="store_true",
        help="Only download the GFS subset.",
    )
    parser.add_argument(
        "--skip-gfs",
        action="store_true",
        help="Only download the Copernicus subset.",
    )
    args = parser.parse_args()
    if args.hours < 1:
        parser.error("--hours must be at least 1")
    if args.margin < 0:
        parser.error("--margin cannot be negative")
    if args.skip_copernicus and args.skip_gfs:
        parser.error("cannot skip both sources")
    return args


def parse_utc(value: str) -> datetime:
    normalized = value.strip()
    if normalized.endswith("Z"):
        normalized = normalized[:-1] + "+00:00"
    parsed = datetime.fromisoformat(normalized)
    if parsed.tzinfo is None:
        parsed = parsed.replace(tzinfo=timezone.utc)
    return parsed.astimezone(timezone.utc).replace(microsecond=0)


def default_start() -> datetime:
    now = datetime.now(timezone.utc)
    rounded_hour = (now.hour // 3) * 3
    return now.replace(hour=rounded_hour, minute=0, second=0, microsecond=0)


def load_bbox(margin: float) -> dict[str, float]:
    with BEACHES_FILE.open(encoding="utf-8") as stream:
        geojson = json.load(stream)

    coordinates = [
        feature["geometry"]["coordinates"]
        for feature in geojson.get("features", [])
        if feature.get("geometry", {}).get("type") == "Point"
    ]
    if not coordinates:
        raise ValueError(f"No Point features found in {BEACHES_FILE}")

    longitudes = [point[0] for point in coordinates]
    latitudes = [point[1] for point in coordinates]
    return {
        "west": min(longitudes) - margin,
        "east": max(longitudes) + margin,
        "south": min(latitudes) - margin,
        "north": max(latitudes) + margin,
    }


def stamp(value: datetime) -> str:
    return value.strftime("%Y%m%dT%H%MZ")


def download_copernicus(start: datetime, end: datetime, bbox: dict[str, float]) -> Path:
    executable = shutil.which("copernicusmarine")
    if not executable:
        sibling_executable = Path(sys.executable).with_name("copernicusmarine")
        if sibling_executable.is_file():
            executable = str(sibling_executable)
    if not executable:
        raise RuntimeError(
            "No encuentro copernicusmarine en PATH. Activa el entorno donde "
            "está instalado Copernicus Marine Toolbox 2.5.2."
        )

    COPERNICUS_DIR.mkdir(parents=True, exist_ok=True)
    output = COPERNICUS_DIR / f"waves_{stamp(start)}_{end:%Y%m%dT%H%MZ}.nc"
    command = [
        executable,
        "subset",
        "--dataset-id",
        COPERNICUS_DATASET,
        "--variable",
        "VHM0",
        "--minimum-longitude",
        f"{bbox['west']:.5f}",
        "--maximum-longitude",
        f"{bbox['east']:.5f}",
        "--minimum-latitude",
        f"{bbox['south']:.5f}",
        "--maximum-latitude",
        f"{bbox['north']:.5f}",
        "--start-datetime",
        start.strftime("%Y-%m-%dT%H:%M:%S"),
        "--end-datetime",
        end.strftime("%Y-%m-%dT%H:%M:%S"),
        "--coordinates-selection-method",
        "outside",
        "--output-directory",
        str(COPERNICUS_DIR),
        "--output-filename",
        output.name,
        "--disable-progress-bar",
    ]
    print("\nCopernicus Marine: descargando VHM0…", flush=True)
    subprocess.run(command, cwd=ROOT, check=True)
    if not output.exists() or output.stat().st_size == 0:
        raise RuntimeError(f"Copernicus no dejó un archivo válido en {output}")
    return output


def download_gfs(start: datetime, end: datetime, bbox: dict[str, float]) -> Path:
    GFS_DIR.mkdir(parents=True, exist_ok=True)
    output = GFS_DIR / f"gfs_wind_10m_{stamp(start)}_{end:%Y%m%dT%H%MZ}.nc"
    temporary = output.with_suffix(output.suffix + ".part")
    params = {
        "var": f"{GFS_U_VARIABLE},{GFS_V_VARIABLE}",
        "north": f"{bbox['north']:.5f}",
        "south": f"{bbox['south']:.5f}",
        "west": f"{bbox['west']:.5f}",
        "east": f"{bbox['east']:.5f}",
        "time_start": start.strftime("%Y-%m-%dT%H:%M:%SZ"),
        "time_end": end.strftime("%Y-%m-%dT%H:%M:%SZ"),
        "runtime": "latest",
        "vertCoord": "10",
        "accept": "netcdf4",
    }
    url = f"{GFS_NCSS_URL}?{urllib.parse.urlencode(params)}"
    request = urllib.request.Request(
        url,
        headers={"User-Agent": "Thalassa manual forecast fetch/0.1"},
    )

    print("\nUnidata GFS: descargando componentes U/V a 10 m…", flush=True)
    try:
        with urllib.request.urlopen(request, timeout=180) as response:
            content_type = response.headers.get("Content-Type", "")
            payload = response.read()
    except urllib.error.HTTPError as error:
        detail = error.read(1000).decode("utf-8", errors="replace")
        raise RuntimeError(f"Unidata respondió HTTP {error.code}: {detail}") from error
    except urllib.error.URLError as error:
        raise RuntimeError(f"No se pudo conectar con Unidata: {error.reason}") from error

    # NetCDF-4 is HDF5 (89 48 44 46); NetCDF classic begins with CDF.
    if not (payload.startswith(b"\x89HDF\r\n\x1a\n") or payload.startswith(b"CDF")):
        preview = payload[:300].decode("utf-8", errors="replace")
        raise RuntimeError(
            f"Unidata no devolvió un NetCDF (Content-Type: {content_type}). "
            f"Respuesta inicial: {preview}"
        )

    temporary.write_bytes(payload)
    temporary.replace(output)
    return output


def main() -> int:
    args = parse_args()
    start = parse_utc(args.start) if args.start else default_start()
    end = start + timedelta(hours=args.hours)
    bbox = load_bbox(args.margin)

    print(f"Ventana UTC: {start.isoformat()} → {end.isoformat()}")
    print(
        "Área de consulta: "
        f"lon {bbox['west']:.3f}…{bbox['east']:.3f}, "
        f"lat {bbox['south']:.3f}…{bbox['north']:.3f}"
    )
    print("Salida: NetCDF crudos en data/raw/; weather.cun.json no se modifica.")

    downloaded: list[Path] = []
    if not args.skip_copernicus:
        downloaded.append(download_copernicus(start, end, bbox))
    if not args.skip_gfs:
        downloaded.append(download_gfs(start, end, bbox))

    print("\nDescargas terminadas:")
    for path in downloaded:
        print(f"  {path.relative_to(ROOT)} ({path.stat().st_size:,} bytes)")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (OSError, RuntimeError, ValueError, subprocess.CalledProcessError) as error:
        print(f"Error: {error}", file=sys.stderr)
        raise SystemExit(1)
