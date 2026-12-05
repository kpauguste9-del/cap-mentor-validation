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
               CAP_EEF_ENABLED='true', CAP_MENTOR_AGENT='scripted', CAP_COACH_DRIVER='scripted', CAP_MENTOR_SIMULATION_ENABLED='true',
               CAP_COACH_ENABLED='true', CAP_MENTOR_VOICE_ENABLED='false', CAP_RAG_ANSWERS='extractive')
    subprocess.run(['php','artisan','migrate','--force'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
    account=json.loads(subprocess.check_output(['php','tests/browser/eef_fixture.php'],cwd=root,env=env))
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
                page.goto(url+'/mentor')
                expect(page.get_by_text('Référentiel EEF',exact=False)).to_be_visible()
                def ask(text):
                    page.get_by_label('Votre question',exact=True).fill(text)
                    with page.expect_response(lambda r: '/mentor/questions' in r.url and r.request.method=='POST',timeout=30000) as received:
                        page.get_by_role('button',name='Envoyer la question',exact=True).click()
                    assert received.value.status==200
                    return received.value.json()['messages'][-1]
                answer=ask('Comment aider mes élèves à planifier et vérifier leur compréhension ?')
                assert answer['corpus']=='eef' and answer['mode']=='extractive' and answer['sources']
                panel=page.get_by_label('Sources de la réponse',exact=True)
                expect(panel.get_by_text('Score de pertinence BM25',exact=False).first).to_be_visible()
                link=panel.get_by_role('link',name='Ouvrir le PDF à cette page',exact=True).first
                href=link.get_attribute('href')
                response=context.request.get(url+href.split('#')[0])
                assert response.status==200 and response.body().startswith(b'%PDF')
                first=answer['sources'][0]
                page.get_by_role('button',name='Source '+str(first['n'])+' : '+first['title'],exact=True).first.click()
                page.evaluate('window.scrollTo(0,0)')
                page.screenshot(path=str(output/'mentor-eef-sources.png'),full_page=True)
                page.set_viewport_size({'width':390,'height':844})
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                page.screenshot(path=str(output/'mentor-eef-mobile.png'),full_page=True)
                outside=ask('Qui est le président de la France ?')
                assert outside['abstained'] and outside['sources']==[]
                assert not errors,errors
                assert not external,external
                print('RAG EEF : corpus réel sur base isolée, question française, extraits hors ligne, scores, PDF à la page et abstention hors sujet, 390 px validés.',flush=True)
                browser.close()
        finally:
            server.terminate()
            server.wait(timeout=10)
