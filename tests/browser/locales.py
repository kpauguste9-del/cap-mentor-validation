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
                for locale in ['en','ar','ary','fr']:
                    page.locator('select[name=interface_locale]').select_option(locale)
                    expect(page.locator('html')).to_have_attribute('lang','ar-MA' if locale=='ary' else locale)
                    expect(page.locator('html')).to_have_attribute('dir','rtl' if locale in ('ar','ary') else 'ltr')
                    catalog=json.loads((root/f'resources/js/locales/{locale}.json').read_text())
                    expect(page.locator('a[data-sidebar=menu-button]').filter(has_text=catalog['Vue d’ensemble'])).to_be_visible()
                    expect(page.get_by_role('heading',name=catalog['Mes ateliers'],exact=True)).to_be_visible()
                    page.reload()
                    expect(page.locator('select[name=interface_locale]')).to_have_value(locale)
                    for route in ['/mentor','/formation','/simulation','/bibliotheque','/atelier','/coach','/settings/profile']:
                        response=page.goto(url+route)
                        assert response.status==200,(route,response.status)
                        expect(page.locator('select[name=interface_locale]')).to_have_value(locale)
                        assert page.locator('main').count()>0,route
                        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(locale,route,'débordement')
                    page.goto(url+'/dashboard')
                    page.screenshot(path=str(output/f'langue-{locale}-desktop.png'),full_page=True)
                    page.set_viewport_size({'width':390,'height':844})
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(locale,'mobile')
                    expect(page.locator('select[name=interface_locale]')).to_be_visible()
                    page.screenshot(path=str(output/f'langue-{locale}-mobile.png'),full_page=True)
                    page.set_viewport_size({'width':1440,'height':1000})
                    print('Langue '+locale+' : navigation, persistance et 390/1440 px validés.',flush=True)
                public=browser.new_context(viewport={'width':390,'height':844})
                public.add_cookies([{'name':'cap_locale','value':'ar','url':url}])
                public_page=public.new_page()
                public_page.on('pageerror',lambda error: errors.append(str(error)))
                for route in ['/','/login','/register']:
                    response=public_page.goto(url+route)
                    assert response.status==200,(route,response.status)
                    expect(public_page.locator('html')).to_have_attribute('dir','rtl')
                    expect(public_page.locator('select[name=interface_locale]')).to_have_value('ar')
                    assert public_page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(route,'public mobile')
                public_page.screenshot(path=str(output/'langue-ar-inscription-mobile.png'),full_page=True)
                public.close()
                print('Accueil, connexion et inscription en arabe : 390 px validés.',flush=True)
                assert not errors,errors
                assert not external,external
                browser.close()
        finally:
            server.terminate()
            server.wait(timeout=10)
