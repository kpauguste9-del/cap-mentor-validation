"""Démarrage écrit + voix depuis le .env du projet, sans copier les secrets."""
import os
import sys
from pathlib import Path

import providers

providers.load_env_file(Path(os.environ.get(
    'CAP_MENTOR_ENV_FILE', Path(__file__).resolve().parents[2] / '.env'
)))
# Facultatif : dépendances déjà installées dans un répertoire local.
for directory in os.environ.get('CAP_MENTOR_PYTHONPATH', '').split(os.pathsep):
    if directory:
        sys.path.insert(0, directory)

import uvicorn

if __name__ == '__main__':
    uvicorn.run('engine:app', host='127.0.0.1',
                port=int(os.environ.get('CAP_MENTOR_ENGINE_PORT', '8765')),
                access_log=False)
