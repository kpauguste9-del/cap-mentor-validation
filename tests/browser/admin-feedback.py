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
               CAP_COACH_ENABLED='true', CAP_MENTOR_VOICE_ENABLED='false', CAP_RAG_ANSWERS='extractive')
    subprocess.run(['php','artisan','migrate','--force'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
    account=json.loads(subprocess.check_output(['php','tests/browser/admin-feedback_fixture.php'],cwd=root,env=env))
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
                page.wait_for_url('**/two-factor-challenge')
                import base64, hashlib, hmac, struct
                counter=struct.pack('>Q',int(time.time())//30)
                digest=hmac.new(base64.b32decode(account['secret']),counter,hashlib.sha1).digest()
                offset=digest[-1]&15
                code=str((struct.unpack('>I',digest[offset:offset+4])[0]&0x7fffffff)%1000000).zfill(6)
                page.locator('input[name=code]').fill(code)
                page.locator('button[type=submit]').click()
                page.wait_for_url('**/dashboard')
                output=root/'docs/apercu'
                output.mkdir(exist_ok=True)
                page.get_by_role('link',name='Administration',exact=True).click()
                expect(page.get_by_role('heading',name='Retours pédagogiques et ressources')).to_be_visible()
                csv='Email;Commentaire;Source;Date;Note\n'+account['teacher_email']+';<b>Très clair</b>   et utile.;Élève;03/12/2026;4,5\n'
                csv+=csv.split('\n')[1]+'\n'
                csv+=account['teacher_email']+';Date invalide;Parent;31/02/2026;3\n'
                path=Path(folder)/'retours.csv';path.write_bytes(csv.encode('cp1252'))
                page.get_by_label('Fichier CSV',exact=True).set_input_files(str(path))
                page.get_by_role('button',name='Nettoyer et prévisualiser',exact=True).click()
                expect(page.get_by_role('heading',name='2. Vérifier et charger',exact=False)).to_be_visible()
                expect(page.get_by_text('Date invalide : utilisez JJ/MM/AAAA ou AAAA-MM-JJ.',exact=True)).to_be_visible()
                page.get_by_role('button',name='Charger les lignes sélectionnées',exact=False).click()
                expect(page.get_by_role('status')).to_contain_text('1 retours chargés · 1 doublons ignorés')
                expect(page.get_by_role('heading',name='Retours importés (1)',exact=True)).to_be_visible()
                page.get_by_text('Préparer un accompagnement',exact=True).click()
                page.get_by_label('Thème à confirmer',exact=True).select_option('etayage')
                page.get_by_label('Cadre de la situation sans données personnelles',exact=True).fill('Vérifier la compréhension avec un exemple guidé.')
                page.get_by_role('button',name='Valider pour l’accompagnement',exact=True).click()
                expect(page.get_by_text('Validé pour l’accompagnement',exact=True)).to_be_visible()
                page.set_viewport_size({'width':390,'height':844})
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                page.screenshot(path=str(output/'administration-feedbacks-mobile.png'),full_page=True)
                page.set_viewport_size({'width':1440,'height':1000})
                page.screenshot(path=str(output/'administration-feedbacks.png'),full_page=True)
                page.get_by_role('button',name='Documents EEF',exact=False).click()
                expect(page.get_by_role('heading',name='Documents EEF',exact=True)).to_be_visible()
                assert page.locator('a[href^="/admin/eef/"]').count()==7
                assert not errors,errors
                assert not external,external
                print('Administration : connexion MFA, CSV français Windows-1252, nettoyage, erreur de date, dédoublonnage, validation, EEF et mobile réussis.',flush=True)
                browser.close()
        finally:
            server.terminate()
            server.wait(timeout=10)
