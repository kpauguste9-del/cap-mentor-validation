#!/bin/sh
set -eu

: "${CAP_MENTOR_VOICES:?Répertoire absolu des voix requis}"
case "$CAP_MENTOR_VOICES" in
    /*) ;;
    *) printf '%s\n' 'CAP_MENTOR_VOICES doit être un chemin absolu.' >&2; exit 1 ;;
esac

cd "$(dirname "$0")"
if [ ! -x .venv/bin/python ]; then
    uv venv --python 3.12
fi
uv pip install --python .venv/bin/python -r requirements.txt
mkdir -p "$CAP_MENTOR_VOICES"
.venv/bin/python -m piper.download_voices --download-dir "$CAP_MENTOR_VOICES" \
    fr_FR-siwis-medium fr_FR-upmc-medium
