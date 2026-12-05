"""Diagnostic réseau du téléchargement des modèles, sans afficher la clé."""
from pathlib import Path
import os
import time
import sys
import requests

root = Path(__file__).resolve().parents[2]
token = os.environ.get('HF_TOKEN', '')
for line in (root/'.env').read_text().splitlines():
    if line.startswith('HF_TOKEN=') and not token:
        token = line.partition('=')[2].strip().strip('\"\'')
headers = {'Authorization': 'Bearer '+token} if token else {}
started = time.monotonic()
try:
    reply = requests.get('https://huggingface.co/api/models/opendatalab/MinerU-4_models_onnx?blobs=true',
                         headers=headers, timeout=(15, 25))
    print('Métadonnées HF : HTTP', reply.status_code, flush=True)
    reply.raise_for_status()
    if '--inventory' in sys.argv:
        total = 0
        for item in reply.json()['siblings']:
            size = item.get('size') or item.get('lfs', {}).get('size', 0)
            total += size
            print(item['rfilename'], size, flush=True)
        print('Taille totale :', total, flush=True)
        raise SystemExit(0)
    files = [item['rfilename'] for item in reply.json()['siblings'] if item['rfilename'].endswith('.onnx')]
    name = files[0]
    with requests.get('https://huggingface.co/opendatalab/MinerU-4_models_onnx/resolve/main/'+name,
                      headers={**headers, 'Range': 'bytes=0-4095'}, stream=True, timeout=(15, 25)) as stream:
        print('Premier bloc du modèle : HTTP', stream.status_code, flush=True)
        stream.raise_for_status()
        part = next(stream.iter_content(4096))
        print('Octets reçus :', len(part), '; durée :', round(time.monotonic()-started, 2), 's', flush=True)
except requests.RequestException as error:
    print('Échec réseau :', type(error).__name__, '; durée :', round(time.monotonic()-started, 2), 's')
    raise SystemExit(1) from None
