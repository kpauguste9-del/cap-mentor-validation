"""Installe MinerU dans son environnement dédié ; --detach conserve la progression."""
import json
import os
from pathlib import Path
import subprocess
import sys
import signal
import time

HERE = Path(__file__).resolve().parent
cache = HERE / '.cache'
cache.mkdir(exist_ok=True)
if '--restart-cache' in sys.argv:
    pid_file = cache/'install.pid'
    if pid_file.exists():
        pid = int(pid_file.read_text())
        command = Path(f'/proc/{pid}/cmdline')
        if command.exists() and str(Path(__file__).resolve()).encode() in command.read_bytes():
            os.killpg(pid, signal.SIGTERM)
            time.sleep(1)
    sys.argv.append('--detach')
if '--detach' in sys.argv:
    with (cache/'install.log').open('a') as log:
        process = subprocess.Popen([sys.executable, str(Path(__file__).resolve())], stdin=subprocess.DEVNULL,
                                   stdout=log, stderr=log, start_new_session=True)
    (cache/'install.pid').write_text(str(process.pid))
    print('Installation isolée lancée. Journal : services/mineru/.cache/install.log')
else:
    # Les liens PyPI peuvent être préférés à --find-links à version identique.
    # Installer explicitement les roues déjà obtenues avant de résoudre le reste.
    wheels = sorted(str(p) for p in (cache/'wheels').glob('*.whl'))
    if wheels:
        result = subprocess.run([sys.executable, '-m', 'pip', '--python', str(HERE/'.venv/bin/python'),
                                 'install', '--no-deps', '--no-index', *wheels])
        if result.returncode:
            raise SystemExit(result.returncode)
    command = [sys.executable, '-m', 'pip', '--python', str(HERE/'.venv/bin/python'), 'install',
               '--cache-dir', str(cache/'pip'), '--find-links', str(cache/'wheels'),
               '--timeout', '120', '--resume-retries', '5', '-r', str(HERE/'requirements.txt')]
    result = subprocess.run(command)
    (cache/'install-result.json').write_text(json.dumps({'exit_code': result.returncode})+'\n')
    raise SystemExit(result.returncode)
