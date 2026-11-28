#!/bin/zsh
set -euo pipefail

PROJECT_ROOT="/Volumes/External/thalassa"
PYTHON="/opt/anaconda3/bin/python3"

if [[ ! -d "$PROJECT_ROOT/scripts" ]]; then
  print -u2 "No encuentro el proyecto en $PROJECT_ROOT; revisa que External esté montado."
  exit 1
fi

if [[ ! -x "$PYTHON" ]]; then
  print -u2 "No encuentro Python de Anaconda en $PYTHON; actualiza la ruta en este script."
  exit 1
fi

cd "$PROJECT_ROOT/scripts"
print "=== Thalassa refresh: $(date '+%Y-%m-%d %H:%M:%S %Z') ==="
"$PYTHON" fetch_model_data.py
"$PYTHON" build_weather_json.py
"$PYTHON" fetch_smn_weather.py
