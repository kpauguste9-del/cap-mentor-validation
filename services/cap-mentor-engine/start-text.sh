#!/bin/sh
set -eu
cd "$(dirname "$0")"
export CAP_MENTOR_VOICE_ENABLED=false
exec .venv/bin/python -m uvicorn engine:app --host 127.0.0.1 \
    --port "${CAP_MENTOR_ENGINE_PORT:-8765}" --no-access-log
