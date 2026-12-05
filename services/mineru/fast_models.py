"""Reprend les deux gros modèles par plages HTTP, puis vérifie leurs SHA-256.

La disponibilité finale est toujours établie par les commandes officielles MinerU.
"""
from concurrent.futures import ThreadPoolExecutor, as_completed
import hashlib
import json
import os
from pathlib import Path
import signal
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
cache = HERE/'.cache'
if '--detach' in sys.argv:
    with (cache/'fast-models.log').open('a') as log:
        process = subprocess.Popen([sys.executable, str(Path(__file__).resolve())], stdin=subprocess.DEVNULL,
                                   stdout=log, stderr=log, start_new_session=True)
    (cache/'fast-models.pid').write_text(str(process.pid))
    print('Reprise parallèle lancée ; journal : services/mineru/.cache/fast-models.log')
    raise SystemExit(0)

import requests

settings = {}
for line in (ROOT/'.env').read_text().splitlines():
    key, sep, value = line.partition('=')
    if sep and key in ('HF_TOKEN', 'CAP_MINERU_HOME'):
        settings[key] = value.strip().strip('\"\'')
home = Path(settings.get('CAP_MINERU_HOME') or ROOT/'storage/app/private/mineru')
token = os.environ.get('HF_TOKEN') or settings.get('HF_TOKEN')
headers = {'Authorization': 'Bearer '+token} if token else {}
repo = 'opendatalab/MinerU-4_models_onnx'
bundle = home/'models/MinerU-4_models_onnx'
stage = home/'parallel-download'
stage.mkdir(parents=True, exist_ok=True)

def digest(path):
    result = hashlib.sha256()
    with path.open('rb') as handle:
        for block in iter(lambda: handle.read(4*1024*1024), b''):
            result.update(block)
    return result.hexdigest()

def run():
    # Arrêter uniquement le préparateur que ce dépôt a lancé, avant de reprendre ses fichiers.
    pid_file = cache/'models.pid'
    if pid_file.exists():
        pid = int(pid_file.read_text())
        command = Path(f'/proc/{pid}/cmdline')
        if command.exists() and str(HERE/'prepare.py').encode() in command.read_bytes():
            os.killpg(pid, signal.SIGTERM)
            time.sleep(1)
    metadata = requests.get('https://huggingface.co/api/models/'+repo+'?blobs=true', headers=headers, timeout=(15, 40))
    metadata.raise_for_status()
    commit = metadata.json()['sha']
    files = [item for item in metadata.json()['siblings'] if item['rfilename'].endswith('.onnx')]
    jobs = []
    pending = []
    chunk_size = 8*1024*1024
    for item in files:
        name = item['rfilename']
        size = item['size']
        sha = item['lfs']['sha256']
        target = bundle/name
        if target.exists() and target.stat().st_size == size and digest(target) == sha:
            continue
        folder = stage/sha
        folder.mkdir(exist_ok=True)
        old = next((p for p in (bundle/'.cache/huggingface/download').rglob('*.incomplete') if sha in p.name), None)
        if old is not None:
            with old.open('rb') as source:
                for index in range(old.stat().st_size//chunk_size):
                    path = folder/f'{index}.chunk'
                    if not path.exists():
                        path.write_bytes(source.read(chunk_size))
                    else:
                        source.seek(chunk_size, 1)
        count = (size+chunk_size-1)//chunk_size
        for index in range(count):
            start = index*chunk_size
            end = min(size, start+chunk_size)-1
            path = folder/f'{index}.chunk'
            if not path.exists() or path.stat().st_size != end-start+1:
                jobs.append((name, commit, size, index, start, end, path))
        pending.append((target, folder, count, sha))
    print(f'{len(pending)} modèles à compléter, {len(jobs)} blocs ; six connexions au maximum.', flush=True)

    def fetch(job):
        name, revision, size, index, start, end, path = job
        temporary = path.with_suffix('.part')
        for attempt in range(3):
            try:
                with requests.get('https://huggingface.co/'+repo+'/resolve/'+revision+'/'+name,
                    headers={**headers, 'Range': f'bytes={start}-{end}'}, stream=True, timeout=(15, 120)) as response:
                    response.raise_for_status()
                    if response.status_code != 206 or response.headers.get('Content-Range') != f'bytes {start}-{end}/{size}':
                        raise RuntimeError('La plage reçue ne correspond pas à la plage demandée.')
                    with temporary.open('wb') as output:
                        for block in response.iter_content(128*1024):
                            output.write(block)
                if temporary.stat().st_size != end-start+1:
                    raise RuntimeError('Bloc incomplet.')
                temporary.replace(path)
                return
            except (requests.RequestException, RuntimeError):
                if attempt == 2:
                    raise RuntimeError('Un bloc de modèle n’a pas pu être téléchargé.') from None
                time.sleep(2*(attempt+1))

    with ThreadPoolExecutor(max_workers=6) as pool:
        futures = [pool.submit(fetch, job) for job in jobs]
        for count, future in enumerate(as_completed(futures), 1):
            future.result()
            if count % 5 == 0 or count == len(jobs):
                print(f'Blocs supplémentaires reçus : {count}/{len(jobs)}', flush=True)
    for target, folder, count, sha in pending:
        complete = folder/'complete.onnx'
        with complete.open('wb') as output:
            for index in range(count):
                with (folder/f'{index}.chunk').open('rb') as part:
                    for block in iter(lambda: part.read(1024*1024), b''):
                        output.write(block)
        if digest(complete) != sha:
            raise RuntimeError('Empreinte SHA-256 incorrecte ; modèle non activé.')
        target.parent.mkdir(parents=True, exist_ok=True)
        complete.replace(target)
        print('SHA-256 vérifié : '+str(target.relative_to(bundle)), flush=True)
    # Le SDK officiel reconnaît les fichiers vérifiés et établit lui-même ses métadonnées.
    return subprocess.run([str(HERE/'.venv/bin/python'), str(HERE/'prepare.py')]).returncode

try:
    result = run()
except Exception as error:
    print('Reprise interrompue : '+type(error).__name__+'. Aucun modèle déclaré prêt.', flush=True)
    result = 1
(cache/'fast-models-result.json').write_text(json.dumps({'exit_code': result})+'\n')
raise SystemExit(result)
