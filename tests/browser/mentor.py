"""Parcours réel de l'agent sur base isolée ; nécessite le moteur déjà démarré.

CAP_BROWSER désigne un Chromium/Brave disponible. Aucun appel fournisseur simulé.
"""
import json
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import time
from urllib.request import urlopen

from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory(prefix='cap-mentor-browser-') as folder:
    database = Path(folder) / 'test.sqlite'
    database.touch()
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    url = f'http://127.0.0.1:{port}'
    env = {**os.environ, 'APP_ENV': 'testing', 'APP_URL': url, 'DB_CONNECTION': 'sqlite',
           'DB_DATABASE': str(database), 'DB_URL': '', 'SESSION_DRIVER': 'file',
           'CACHE_STORE': 'array', 'CAP_RAG_EMBEDDINGS': 'none', 'CAP_ORCHESTRATOR_ROUTER': 'rules',
           'CAP_MENTOR_AGENT': 'local', 'CAP_RAG_ANSWERS': 'local', 'CAP_MENTOR_VOICE_ENABLED': 'true', 'CAP_MENTOR_SIMULATION_ENABLED': 'true', 'MAIL_MAILER': 'array'}
    subprocess.run(['php', 'artisan', 'migrate', '--force'], cwd=root, env=env, check=True, capture_output=True)
    account = json.loads(subprocess.check_output(['php', 'tests/browser/mentor_fixture.php'], cwd=root, env=env))
    with (Path(folder)/'server.log').open('w') as log:
        server = subprocess.Popen(['php', 'artisan', 'serve', '--host=127.0.0.1', f'--port={port}', '--no-reload'],
                                  cwd=root, env=env, stdout=log, stderr=log)
        try:
            for attempt in range(50):
                try:
                    urlopen(url, timeout=1).close()
                    break
                except OSError:
                    time.sleep(0.1)
            with sync_playwright() as p:
                browser = p.chromium.launch(executable_path=os.environ.get('CAP_BROWSER', '/snap/brave/current/opt/brave.com/brave/brave'),
                                            args=['--no-sandbox', '--disable-dev-shm-usage'])
                context = browser.new_context(viewport={'width': 1440, 'height': 1000})
                page = context.new_page()
                page.goto(url+'/login')
                page.locator('[name=email]').fill(account['email'])
                page.locator('[name=password]').fill(account['password'])
                page.get_by_role('button', name='Se connecter', exact=True).click()
                page.wait_for_url('**/dashboard')
                page.get_by_role('link', name='Mon mentor', exact=True).click()
                expect(page.get_by_role('heading', name='Un pas concret pour votre prochain cours.')).to_be_visible()

                def ask(target, text):
                    target.get_by_label('Votre question', exact=True).fill(text)
                    with target.expect_response(lambda r: '/mentor/questions' in r.url and r.request.method == 'POST', timeout=180000) as received:
                        target.get_by_role('button', name='Envoyer la question').click()
                    response = received.value
                    assert response.status == 200, (response.status, response.text())
                    result = response.json()
                    assert result['messages'][-1]['mode'] == 'local', 'Le repli ne valide pas un essai fournisseur.'
                    expect(target.get_by_label('Votre question', exact=True)).to_have_value('')
                    return result

                first = ask(page, 'Un parent me reproche mon retard au premier cours. Comment ouvrir cet échange ?')
                assert first['messages'][-1]['agent'] == 'mentor'
                page.reload()
                expect(page.get_by_text(first['messages'][0]['text'], exact=True)).to_be_visible()
                second = ask(page, 'Que dit mon cours sur la dérivée du produit ?')
                assert second['messages'][-1]['agent'] == 'documentaliste'
                assert second['messages'][-1]['sources'][0]['title'] == 'Cours de recette'
                page.get_by_role('button', name='Source 1 : Cours de recette', exact=False).last.click()
                expect(page.get_by_label('Sources de la réponse')).to_contain_text('Dérivée du produit')

                page.route('**/mentor/questions', lambda route: route.abort())
                draft = 'Comment préparer mon prochain échange avec un parent ?'
                page.get_by_label('Votre question', exact=True).fill(draft)
                page.get_by_role('button', name='Envoyer la question').click()
                expect(page.get_by_role('alert')).to_be_visible()
                expect(page.get_by_label('Votre question', exact=True)).to_have_value(draft)
                page.unroute('**/mentor/questions')
                ask(page, draft)

                page.set_viewport_size({'width': 390, 'height': 844})
                assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth'), 'Débordement à 390 px.'
                assert page.evaluate('document.documentElement.scrollHeight < 2200'), 'Conversation sans hauteur bornée sur téléphone.'
                output = root/'docs/apercu'
                output.mkdir(parents=True, exist_ok=True)
                page.screenshot(path=str(output/'mentor-mobile.png'), full_page=True)
                page.set_viewport_size({'width': 1440, 'height': 1000})
                page.screenshot(path=str(output/'mentor-desktop.png'), full_page=True)
                page.get_by_role('button', name='Effacer l’échange').click()
                expect(page.get_by_role('heading', name='Qu’aimeriez-vous travailler aujourd’hui ?')).to_be_visible()
                print('Navigateur : connexion, réponses Gemini réelles, sources, reprise, panne réseau sans perte de saisie, suppression et largeur 390 px validés.')
                # Lecture réelle : on observe play(), sans remplacer le moteur audio.
                page.add_init_script("""window.audioPlayCount=0;
                    const realPlay=HTMLMediaElement.prototype.play;
                    HTMLMediaElement.prototype.play=async function(){
                        await realPlay.call(this); window.audioPlayCount++;
                    };""")
                page.goto(url+'/simulation')
                with page.expect_response(lambda r: '/audio/0' in r.url, timeout=90000) as audio:
                    page.get_by_role('button',name='Nadia · Parent inquiet',exact=False).click()
                opening=audio.value
                assert opening.status==200,(opening.status,opening.text())
                assert opening.body()[:4]==b'RIFF' and len(opening.body())>1000
                page.wait_for_function('window.audioPlayCount > 0',timeout=30000)
                page.get_by_label('Votre réponse',exact=True).fill('Je comprends votre inquiétude. Sami a réussi à comparer des fractions avec un dessin. Nous pouvons reprendre un exemple ensemble puis vérifier ce qu’il fait seul.')
                with page.expect_response(lambda r: '/tour' in r.url and r.request.method=='POST',timeout=180000) as turn:
                    page.get_by_role('button',name='Répondre',exact=True).click()
                assert turn.value.status==200,(turn.value.status,turn.value.text())
                answer=turn.value.json()
                assert answer['messages'][-1]['role']=='assistant'
                page.wait_for_function('window.audioPlayCount > 1',timeout=90000)
                assert page.get_by_role('alert').count()==0
                page.screenshot(path=str(output/'simulation-voix-active.png'),full_page=True)
                print('Simulation : WAV réel, lecture navigateur et réponse générée puis vocalisée validés.',flush=True)
                browser.close()
        finally:
            server.terminate()
            server.wait(timeout=10)
