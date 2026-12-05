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
               CAP_MENTOR_ALLOW_LOCAL_ACTIVATION='true', CAP_COACH_ENABLED='true', CAP_MENTOR_VOICE_ENABLED='false', CAP_RAG_ANSWERS='extractive')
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
                page.goto(url+'/login')
                expect(page.locator('select[name=interface_locale]')).to_be_visible()
                page.locator('[name=email]').fill(account['email'])
                page.locator('[name=password]').fill(account['password'])
                page.get_by_role('button',name='Se connecter',exact=True).click()
                page.wait_for_url('**/dashboard')
                output=root/'docs/apercu'
                output.mkdir(exist_ok=True)
                # Recette explicite du démarrage du vrai service, sans génération payante.
                subprocess.run(['systemctl','--user','stop','cap-mentor-engine.service'],check=True)
                try:
                    page.get_by_role('button',name='Activer le modèle',exact=True).click()
                    dialog=page.get_by_role('dialog')
                    expect(dialog.get_by_text('Modèle arrêté',exact=True)).to_be_visible(timeout=10000)
                    with page.expect_response(lambda r: '/modele/activer' in r.url) as activation:
                        dialog.get_by_role('button',name='Activer le modèle',exact=True).click()
                    assert activation.value.status==202
                    expect(dialog.get_by_text('Modèle actif',exact=True)).to_be_visible(timeout=70000)
                    expect(dialog.get_by_text('Voix des simulations active',exact=True)).to_be_visible()
                    assert subprocess.run(['systemctl','--user','is-active','--quiet','cap-mentor-engine.service']).returncode==0
                    page.set_viewport_size({'width':390,'height':844})
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                    page.screenshot(path=str(output/'activation-modele-mobile.png'),full_page=True)
                    page.keyboard.press('Escape')
                    page.locator('select[name=interface_locale]').select_option('ar')
                    catalog=json.loads((root/'resources/js/locales/ar.json').read_text())
                    page.get_by_role('button',name=catalog['Activer le modèle'],exact=True).click()
                    expect(page.get_by_role('dialog').get_by_text(catalog['Modèle actif'],exact=True)).to_be_visible(timeout=10000)
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                    assert not errors,errors
                    assert not external,external
                    print('Démarrage réel via le bouton, modèle et voix actifs, 390 px et arabe validés.',flush=True)
                finally:
                    subprocess.run(['systemctl','--user','start','cap-mentor-engine.service'],check=True)
                browser.close()
        finally:
            server.terminate()
            server.wait(timeout=10)
