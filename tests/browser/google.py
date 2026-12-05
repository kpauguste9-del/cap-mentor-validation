"""Sélecteur de langue : parcours sur SQLite temporaire, sans appel fournisseur."""
import json
import os
import socket
import subprocess
import tempfile
import time
from pathlib import Path
from urllib.request import urlopen
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory(prefix='cap-locales-') as folder:
    database = Path(folder)/'test.sqlite'
    database.touch()
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    url = f'http://127.0.0.1:{port}'
    env = dict(os.environ, APP_ENV='testing', APP_URL=url, DB_CONNECTION='sqlite', DB_DATABASE=str(database), DB_URL='',
               SESSION_DRIVER='file', CACHE_STORE='array', MAIL_MAILER='array', CAP_MENTOR_EXTERNAL_AI_ALLOWED='false',
               CAP_MENTOR_AGENT='scripted', CAP_COACH_DRIVER='scripted', CAP_MENTOR_SIMULATION_ENABLED='true',
               GOOGLE_CLIENT_ID='', GOOGLE_CLIENT_SECRET='', CAP_COACH_ENABLED='true', CAP_MENTOR_VOICE_ENABLED='false', CAP_RAG_ANSWERS='extractive')
    subprocess.run(['php','artisan','migrate','--force'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
    account=json.loads(subprocess.check_output(['php','tests/browser/training_fixture.php'],cwd=root,env=env))
    with (Path(folder)/'server.log').open('w') as log:
        server=subprocess.Popen(['php','artisan','serve','--host=127.0.0.1',f'--port={port}','--no-reload'],cwd=root,env=env,stdout=log,stderr=log)
        try:
            for _ in range(80):
                try:
                    urlopen(url,timeout=1).close()
                    break
                except OSError:
                    time.sleep(.1)
            with sync_playwright() as p:
                browser=p.chromium.launch(executable_path=os.environ.get('CAP_BROWSER','/snap/brave/current/opt/brave.com/brave/brave'),args=['--no-sandbox','--disable-dev-shm-usage'])
                context=browser.new_context(viewport={'width':1440,'height':1000})
                page=context.new_page()
                errors=[]
                external=[]
                page.on('pageerror',lambda error: errors.append(str(error)))
                page.on('request',lambda request: external.append(request.url) if urlparse(request.url).scheme in ('http','https') and not request.url.startswith(url+'/') else None)
                output=root/'docs/apercu'
                output.mkdir(exist_ok=True)
                for route in ['/login','/register']:
                    page.goto(url+route)
                    expect(page.get_by_role('button',name='Se connecter avec Google',exact=True)).to_be_disabled()
                    expect(page.get_by_text('Connexion Google en attente de configuration.',exact=True)).to_be_visible()
                    page.set_viewport_size({'width':390,'height':844})
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                    page.screenshot(path=str(output/('google-'+route.strip('/')+'-mobile.png')),full_page=True)
                    page.set_viewport_size({'width':1440,'height':1000})
                assert not errors,errors
                assert not external,external
                print('Google : bouton visible et état non configuré explicite, connexion/inscription à 390 et 1440 px, aucune requête Google avant action.',flush=True)
                browser.close()
        finally:
            server.terminate()
            server.wait(timeout=10)
