#!/usr/bin/env python3
"""Run the weather refresh with Git snapshots before and after the update."""

from __future__ import annotations

import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
UPDATE_SCRIPT = ROOT / "scripts" / "update_weather.py"
OUTPUT_FILES = (
    "website/data/weather.cun.json",
    "website/data/weather.smn.cun.json",
    "website/data/sargazo.cun.json",
)


def git(*args: str, check: bool = True) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        ["git", *args],
        cwd=ROOT,
        check=check,
        text=True,
    )


def ensure_no_unrelated_staged_changes() -> None:
    result = subprocess.run(
        ["git", "diff", "--cached", "--name-only"],
        cwd=ROOT,
        check=True,
        capture_output=True,
        text=True,
    )
    staged = {line.strip() for line in result.stdout.splitlines() if line.strip()}
    unrelated = staged.difference(OUTPUT_FILES)
    if unrelated:
        files = "\n  ".join(sorted(unrelated))
        raise RuntimeError(
            "Hay cambios preparados para commit que no son archivos de datos. "
            "No voy a incluirlos en el snapshot automático:\n  " + files
        )


def commit_and_push(message: str) -> None:
    ensure_no_unrelated_staged_changes()
    git("add", "--", *OUTPUT_FILES)
    changed = git("diff", "--cached", "--quiet", "--", *OUTPUT_FILES, check=False)
    if changed.returncode == 1:
        git("commit", "-m", message)
    elif changed.returncode != 0:
        raise RuntimeError("No pude revisar si cambiaron los JSON del pronóstico.")
    else:
        print("No cambiaron los JSON; no hace falta crear un commit.", flush=True)
    git("push")


def restore_outputs() -> None:
    print("La actualización falló; restauro los JSON al snapshot de Git.", file=sys.stderr)
    git("restore", "--source=HEAD", "--worktree", "--", *OUTPUT_FILES)


def main() -> int:
    try:
        print("Paso 1/3: guardar y subir el snapshot anterior", flush=True)
        commit_and_push(
            "data: snapshot before weather refresh "
            + datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M UTC")
        )

        print("\nPaso 2/3: actualizar las fuentes y reconstruir los JSON", flush=True)
        try:
            subprocess.run(
                [sys.executable, str(UPDATE_SCRIPT), *sys.argv[1:]],
                cwd=ROOT,
                check=True,
            )
        except (subprocess.CalledProcessError, KeyboardInterrupt):
            restore_outputs()
            raise

        print("\nPaso 3/3: guardar y subir los datos nuevos", flush=True)
        commit_and_push(
            "data: refresh website weather data "
            + datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M UTC")
        )
        return 0
    except KeyboardInterrupt:
        print("Actualización cancelada.", file=sys.stderr)
        return 130
    except (OSError, RuntimeError, subprocess.CalledProcessError) as error:
        print(f"Error: {error}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
