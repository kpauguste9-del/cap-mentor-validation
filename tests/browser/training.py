"""Recette du dashboard et des médias originaux sur une base SQLite temporaire.
Pas d'appel fournisseur. Les fichiers privés sont lus sans modifier les originaux.
"""
import json
import os
from pathlib import Path
import socket
import sqlite3
import sys
import subprocess
import tempfile
import time
from urllib.request import urlopen
from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[2]
manifest = root/'storage/app/private/course-imports/manifest.json'
output = root/'docs/apercu'
output.mkdir(parents=True, exist_ok=True)
with tempfile.TemporaryDirectory(prefix='cap-training-browser-') as folder:
    database = Path(folder)/'test.sqlite'
    database.touch()
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    url = f'http://127.0.0.1:{port}'
    env = {**os.environ, 'APP_ENV': 'testing', 'APP_URL': url, 'DB_CONNECTION': 'sqlite',
           'DB_DATABASE': str(database), 'DB_URL': '', 'SESSION_DRIVER': 'file',
           'CACHE_STORE': 'array', 'CAP_MENTOR_EXTERNAL_AI_ALLOWED': 'false',
           'CAP_MENTOR_VOICE_ENABLED': 'false', 'CAP_MENTOR_AGENT': 'scripted', 'CAP_RAG_ANSWERS': 'extractive', 'MAIL_MAILER': 'array'}
    def artisan(*args):
        return subprocess.check_output(['php', 'artisan', *args], cwd=root, env=env)
    artisan('migrate', '--force')
    artisan('cap:import-training', str(manifest), '--publish')
    account = json.loads(subprocess.check_output(['php', 'tests/browser/training_fixture.php'], cwd=root, env=env))
    connection = sqlite3.connect(database)
    connection.row_factory = sqlite3.Row
    rows = connection.execute('select id, position from training_modules order by position').fetchall()
    assert [row['position'] for row in rows] == [0, 1, 2, 3, 8]
    assert connection.execute('select count(*) from lessons').fetchone()[0] == 12
    assert connection.execute('select count(*) from training_readings').fetchone()[0] == 15
    first, second = rows[0]['id'], rows[1]['id']
    lesson = connection.execute('select id from lessons where training_module_id=? order by position', (first,)).fetchone()[0]
    next_lesson = connection.execute('select id from lessons where training_module_id=? order by position', (second,)).fetchone()[0]
    reading = connection.execute('select id from training_readings where module_id=?', (first,)).fetchone()[0]
    questions = json.loads(connection.execute('select questions from training_quizzes where module_id=?', (first,)).fetchone()[0])
    errors = []
    with (Path(folder)/'server.log').open('w') as log:
        server = subprocess.Popen(['php', 'artisan', 'serve', '--host=127.0.0.1', f'--port={port}', '--no-reload'], cwd=root, env=env, stdout=log, stderr=log)
        try:
            for _ in range(80):
                try:
                    urlopen(url, timeout=1).close()
                    break
                except OSError:
                    time.sleep(.1)
            with sync_playwright() as p:
                browser = p.chromium.launch(executable_path=os.environ.get('CAP_BROWSER', '/snap/brave/current/opt/brave.com/brave/brave'), args=['--no-sandbox', '--disable-dev-shm-usage'])
                context = browser.new_context(viewport={'width': 1440, 'height': 1050}, timezone_id='Africa/Casablanca')
                page = context.new_page()
                page.on('pageerror', lambda error: errors.append(str(error)))
                print('Recette : connexion et dashboard', flush=True)
                page.goto(url+'/login')
                page.locator('[name=email]').fill(account['email'])
                page.locator('[name=password]').fill(account['password'])
                page.get_by_role('button', name='Se connecter', exact=True).click()
                page.wait_for_url('**/dashboard')
                expect(page.get_by_role('heading', name='Mes ateliers')).to_be_visible()
                assert page.locator('.cap-home-workshop').count() == 3
                page.get_by_label('Expérience d’enseignement').select_option('pratique')
                page.get_by_label('Années de pratique').fill('4')
                page.get_by_label('Objectif prioritaire').select_option('confiance')
                expect(page.get_by_role('status')).to_contain_text('Votre parcours est enregistré.')
                page.reload()
                expect(page.get_by_role('heading', name='Créer le lien dès la première séance.')).to_be_visible()
                assert page.locator('.cap-home-hero-image').evaluate('(image) => image.complete && image.naturalWidth > 0')
                assert page.evaluate('document.fonts.check("16px Manrope")')
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output/'dashboard-desktop.png'), full_page=True)
                page.set_viewport_size({'width': 390, 'height': 844})
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'Dashboard : débordement mobile'
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output/'dashboard-mobile.png'), full_page=True)
                page.set_viewport_size({'width': 1440, 'height': 1050})
                page.goto(url+'/formation')
                assert page.locator('.course-catalog > article').count() == 5
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output/'formation-desktop.png'), full_page=True)
                assert context.request.get(url+f'/formation/{next_lesson}/video').status == 403
                print('Recette : lecture vidéo et complétion', flush=True)
                page.goto(url+f'/formation/{lesson}')
                video = page.locator('video')
                page.wait_for_function('document.querySelector("video").readyState >= 1', timeout=30000)
                assert video.evaluate('(v) => Number.isFinite(v.duration) && v.duration > 0')
                video.evaluate('(v) => v.play()')
                page.wait_for_function('document.querySelector("video").currentTime > 1', timeout=30000)
                video.evaluate('(v) => v.pause()')
                with page.expect_response(lambda response: '/progression' in response.url and response.request.method == 'PUT' and response.request.post_data_json.get('completed') is True, timeout=30000) as saved:
                    page.get_by_role('button', name='Marquer comme terminé').click()
                assert saved.value.status == 204, (saved.value.status, saved.value.text())
                expect(page.get_by_role('button', name='Capsule terminée')).to_be_disabled()
                page.reload()
                expect(page.get_by_role('button', name='Capsule terminée')).to_be_disabled()
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output/'formation-video.png'), full_page=True)
                print('Recette : lecteur PDF local', flush=True)
                page.goto(url+f'/formation/lectures/{reading}')
                pdf = context.request.get(url+f'/formation/lectures/{reading}/pdf')
                assert pdf.status == 200 and pdf.body().startswith(b'%PDF-')
                assert 'private' in pdf.headers['cache-control']
                expect(page.locator('canvas[data-rendered=true]')).to_be_visible(timeout=30000)
                page.get_by_text('Lire le texte de la page', exact=True).click()
                expect(page.locator('.course-pdf-text p')).to_contain_text('miroir')
                page.get_by_text('Lire le texte de la page', exact=True).click()
                page.get_by_role('button', name='Page suivante', exact=True).click()
                expect(page.get_by_text('Page 2 / 3', exact=True)).to_be_visible()
                expect(page.locator('canvas[data-rendered=true]')).to_be_visible(timeout=30000)
                page.get_by_role('button', name='Page précédente', exact=True).click()
                expect(page.get_by_text('Page 1 / 3', exact=True)).to_be_visible()
                page.get_by_role('button', name='J’ai terminé cette lecture').click()
                expect(page.get_by_role('button', name='Lecture terminée')).to_be_disabled()
                page.reload()
                expect(page.get_by_role('button', name='Lecture terminée')).to_be_disabled()
                page.evaluate('window.scrollTo(0, 0)')
                expect(page.locator('canvas[data-rendered=true]')).to_be_visible(timeout=30000)
                page.screenshot(path=str(output/'formation-reading.png'), full_page=True)
                print('Recette : échec, panne réseau et réussite du premier quiz', flush=True)
                page.goto(url+f'/formation/modules/{first}/quiz')
                def fill_quiz(correct):
                    for question in questions:
                        answer = question['correct'] if correct else next(option['id'] for option in question['options'] if option['id'] != question['correct'])
                        page.locator(f'input[name="{question["id"]}"][value="{answer}"]').check()
                    page.get_by_role('button', name='Valider mes réponses').click()
                page.route('**/formation/modules/*/quiz', lambda route: route.abort() if route.request.method == 'POST' else route.continue_())
                fill_quiz(False)
                expect(page.get_by_role('alert')).to_be_visible()
                assert page.locator('input:checked').count() == 5, 'Les réponses doivent survivre à une panne réseau.'
                page.unroute('**/formation/modules/*/quiz')
                page.get_by_role('button', name='Valider mes réponses').click()
                expect(page.get_by_role('heading', name='Encore un pas pour valider ce module.')).to_be_visible()
                assert context.request.get(url+f'/formation/{next_lesson}/video').status == 403
                page.get_by_role('button', name='Revoir le quiz').click()
                fill_quiz(True)
                expect(page.get_by_role('heading', name='Module validé !')).to_be_visible()
                assert context.request.get(url+f'/formation/{next_lesson}').status == 200
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output/'formation-quiz-result.png'), full_page=True)
                page.get_by_role('button', name='Revoir le quiz').click()
                expect(page.get_by_text('Module déjà validé : vos accès et vos acquis restent conservés.')).to_be_visible()
                # Réimporter les mêmes originaux ne réinitialise ni activités, ni quiz, ni acquis.
                artisan('cap:import-training', str(manifest), '--publish')
                assert connection.execute('select count(*) from lessons').fetchone()[0] == 12
                assert connection.execute('select count(*) from training_readings').fetchone()[0] == 15
                assert connection.execute('select count(*) from training_quizzes').fetchone()[0] == 5
                assert connection.execute('select count(*) from training_attempts').fetchone()[0] == 2
                assert connection.execute('select count(*) from training_unlocks').fetchone()[0] == 2
                page.reload()
                expect(page.get_by_text('Module déjà validé : vos accès et vos acquis restent conservés.')).to_be_visible()
                page.set_viewport_size({'width': 390, 'height': 844})
                page.get_by_role('button', name='Voir le programme').click()
                expect(page.get_by_role('navigation', name='Programme de formation')).to_be_visible()
                page.get_by_role('button', name='Masquer le programme').click()
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'Quiz : débordement mobile'
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output/'formation-quiz-mobile.png'), full_page=True)
                page.goto(url+f'/formation/{lesson}')
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'Vidéo : débordement mobile'
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output/'formation-video-mobile.png'), full_page=True)
                if '--smoke' not in sys.argv:
                    # Vérifier la chaîne des cinq quiz et tous les médias réellement reçus.
                    print('Recette : validation des quatre quiz suivants', flush=True)
                    for module_row in rows[1:]:
                        module_id = module_row['id']
                        bank = json.loads(connection.execute('select questions from training_quizzes where module_id=?', (module_id,)).fetchone()[0])
                        page.goto(url+f'/formation/modules/{module_id}/quiz')
                        for question in bank:
                            page.locator(f'input[name="{question["id"]}"][value="{question["correct"]}"]').check()
                        page.get_by_role('button', name='Valider mes réponses').click()
                        expect(page.get_by_role('heading', name='Module validé !')).to_be_visible()
                    print('Recette : métadonnées des 12 vidéos originales', flush=True)
                    for video_row in connection.execute('select id from lessons order by id').fetchall():
                        page.goto(url+f'/formation/{video_row["id"]}')
                        page.wait_for_function('document.querySelector("video").readyState >= 1', timeout=30000)
                        assert page.locator('video').evaluate('(v) => Number.isFinite(v.duration) && v.duration > 0')
                    print('Recette : rendu des 15 PDF originaux', flush=True)
                    for reading_row in connection.execute('select id from training_readings order by id').fetchall():
                        page.goto(url+f'/formation/lectures/{reading_row["id"]}')
                        expect(page.locator('canvas[data-rendered=true]')).to_be_visible(timeout=30000)
                        assert not page.get_by_role('alert').count()
                    page.get_by_role('button', name='Agrandir le PDF').click()
                    expect(page.locator('canvas[data-rendered=true]')).to_be_visible(timeout=30000)
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'PDF : débordement mobile'
                    page.evaluate('window.scrollTo(0, 0)')
                    page.screenshot(path=str(output/'formation-reading-mobile.png'), full_page=True)
                connection.execute("insert into lessons (module, title, objective, transcript, published) values ('Complément', 'Leçon indépendante de recette', 'Observer', 'Texte', 1)")
                connection.commit()
                page.goto(url+'/formation')
                page.get_by_role('link', name='Leçon indépendante de recette', exact=False).click()
                expect(page.get_by_role('heading', name='Leçon indépendante de recette')).to_be_visible()
                assert not errors, errors
                browser.close()
                print(('Recette ciblée finale réussie.' if '--smoke' in sys.argv else 'Recette complète réussie.') + ' Dashboard, vidéo, PDF paginé, quiz, accès permanents, réseau et téléphone 390 px. Aucun appel fournisseur.')
        finally:
            server.terminate()
            server.wait(timeout=10)
            connection.close()
