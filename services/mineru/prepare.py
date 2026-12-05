"""Télécharge et vérifie les modèles locaux MinerU Basic, sans transmettre de PDF."""
import json
import os
from pathlib import Path
import subprocess
import sys
import time
import signal

ROOT = Path(__file__).resolve().parents[2]
cache = Path(__file__).resolve().parent / '.cache'
cache.mkdir(exist_ok=True)
if '--restart-http' in sys.argv:
    pid_file = cache/'models.pid'
    if pid_file.exists():
        pid = int(pid_file.read_text())
        process_file = Path(f'/proc/{pid}/cmdline')
        if process_file.exists() and str(Path(__file__).resolve()).encode() in process_file.read_bytes():
            os.killpg(pid, signal.SIGTERM)
            time.sleep(1)
    (cache/'models-result.json').unlink(missing_ok=True)
    sys.argv.append('--detach')
if '--detach' in sys.argv:
    with (cache/'models.log').open('a') as log:
        process = subprocess.Popen([sys.executable, str(Path(__file__).resolve()), '--wait-install'],
            stdin=subprocess.DEVNULL, stdout=log, stderr=log, start_new_session=True)
    (cache/'models.pid').write_text(str(process.pid))
    print('Préparation des modèles programmée après installation. Journal : services/mineru/.cache/models.log')
    raise SystemExit(0)
if '--wait-install' in sys.argv:
    print('Attente de la fin de l’installation des dépendances.', flush=True)
    for attempt in range(360):
        result = cache/'install-result.json'
        if result.exists():
            if json.loads(result.read_text())['exit_code'] != 0:
                raise SystemExit('L’installation a échoué ; aucun modèle téléchargé.')
            break
        time.sleep(5)
    else:
        raise SystemExit('Installation non terminée après 30 minutes ; aucun modèle téléchargé.')
settings = {}
for line in (ROOT / '.env').read_text().splitlines():
    key, sep, value = line.partition('=')
    if sep and key in ('HF_TOKEN', 'CAP_MINERU_HOME'):
        settings[key] = value.strip().strip('\"\'')

home = Path(settings.get('CAP_MINERU_HOME') or ROOT / 'storage/app/private/mineru')
home.mkdir(parents=True, exist_ok=True)
config = home / 'config.yaml'
if not config.exists():
    config.write_text('model:\n  source: local\n  base_dir: '+json.dumps(str(home/'models'))
                      +'\n  small_backend: onnx\n  onnx_device: cpu\n')
env = {**os.environ, 'MINERU_HOME': str(home), 'MINERU_CONFIG': str(config),
       'HF_HOME': str(home / 'huggingface'), 'MINERU_MODEL_SMALL_BACKEND': 'onnx',
       'MINERU_MODEL_ONNX_DEVICE': 'cpu', 'MINERU_TELEMETRY_DISABLED': '1',
       'HF_HUB_DISABLE_TELEMETRY': '1', 'HF_HUB_DOWNLOAD_TIMEOUT': '120', 'HF_HUB_ETAG_TIMEOUT': '30',
       'HF_HUB_DISABLE_XET': '1',
       'GRADIO_ANALYTICS_ENABLED': 'false'}
token = os.environ.get('HF_TOKEN') or settings.get('HF_TOKEN')
if token:
    env['HF_TOKEN'] = token
print('Préparation locale : Basic, ONNX, CPU. Clé Hugging Face : '+('présente' if token else 'absente (modèles publics)'), flush=True)
binary = Path(__file__).parent / '.venv/bin/mineru-kit'
for args in [
    ['models', 'download', '--tier', 'basic', '--small-backend', 'onnx', '--source', 'huggingface'],
    ['models', 'verify', '--tier', 'basic', '--small-backend', 'onnx'],
]:
    result = subprocess.run([str(binary), *args], env=env)
    if result.returncode:
        (cache/'models-result.json').write_text(json.dumps({'exit_code': result.returncode})+'\n')
        raise SystemExit(result.returncode)
(cache/'models-result.json').write_text(json.dumps({'exit_code': 0})+'\n')
print('Modèles locaux téléchargés et vérifiés. Aucun document envoyé à un service distant.', flush=True)
