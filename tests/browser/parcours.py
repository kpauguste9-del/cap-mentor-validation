from playwright.sync_api import sync_playwright, expect
from pathlib import Path
import os, re, time, socket, subprocess, tempfile
from contextlib import contextmanager
from urllib.request import urlopen

@contextmanager
def isolated_application():
    with tempfile.TemporaryDirectory(prefix='cap-parcours-') as folder:
        db = Path(folder) / 'db.sqlite'
        db.touch()
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', 0))
            port = probe.getsockname()[1]
        url = f'http://127.0.0.1:{port}'
        env = dict(os.environ, APP_ENV='testing', APP_URL=url, DB_CONNECTION='sqlite',
                   DB_URL='', DB_DATABASE=str(db), LOG_CHANNEL='stderr', MAIL_MAILER='log',
                   MAIL_LOG_CHANNEL='stderr', CAP_MENTOR_EXTERNAL_AI_ALLOWED='false',
                   CACHE_STORE='array', SESSION_DRIVER='database', QUEUE_CONNECTION='sync')
        subprocess.run(['php','artisan','migrate','--force'],env=env,check=True,stdout=subprocess.DEVNULL)
        log = Path(folder) / 'server.log'
        with log.open('w') as stream, subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','.',
                '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
                cwd='public', env=env, stdout=stream, stderr=stream) as server:
            try:
                for _ in range(80):
                    try:
                        urlopen(url, timeout=1).close()
                        break
                    except OSError:
                        time.sleep(.1)
                yield url,log
            finally:
                server.terminate()

def open_profile(page):
    if not page.get_by_label('Objectif prioritaire').is_visible():
        page.locator('.cap-home-profile > summary').click()

with isolated_application() as (url, mail_log), sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get('CAP_BROWSER','/snap/brave/current/opt/brave.com/brave/brave'),args=['--no-sandbox'])
    context=browser.new_context(viewport={'width':390,'height':844})
    page=context.new_page()
    page.goto(url)
    page.get_by_role('link',name='Créer mon compte').first.click()
    page.locator('[name=name]').fill('Enseignant de recette')
    page.locator('[name=email]').fill(f'recette-{time.time_ns()}@example.test')
    for field in ['password','password_confirmation']:
        page.locator(f'[name={field}]').fill('Recette-test-local-493!')
    page.get_by_role('button',name='Créer mon compte').first.click()
    page.wait_for_url('**/email/verify')
    log=mail_log.read_text().replace('=3D', '=').replace('=\n', '')
    links=re.findall(r'https?://[^/\s]+/email/verify/\d+/[a-f0-9]+\?expires=\d+&signature=[a-f0-9]+',log)
    page.goto(links[-1].replace('&amp;','&').rstrip(').'))
    page.get_by_label('Expérience d’enseignement').select_option('pratique')
    expect(page.get_by_text('Votre parcours est enregistré.')).to_be_visible()
    page.reload()
    expect(page.get_by_label('Expérience d’enseignement')).to_have_value('pratique')
    page.get_by_label('Années de pratique').fill('2')
    page.get_by_label('Objectif prioritaire').select_option('confiance')
    expect(page.get_by_text('Votre parcours est enregistré.')).to_be_visible()
    expect(page.get_by_role('heading',name='Créer le lien dès la première séance.')).to_be_visible()
    page.reload()
    open_profile(page)
    expect(page.get_by_label('Années de pratique')).to_have_value('2')
    assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth')
    print('Chromium mobile 390 px : inscription, vérification, sauvegarde, recommandation et reprise validées.')
    second = page.context.new_page()
    second.goto(page.url)
    open_profile(second)
    page.route('**/mon-parcours/brouillon', lambda route: route.abort())
    page.get_by_label('Objectif prioritaire').select_option('feedback')
    expect(page.get_by_text('Connexion interrompue. Réessayez.')).to_be_visible()
    page.unroute('**/mon-parcours/brouillon')
    page.get_by_role('button',name='Enregistrer mon parcours').click()
    expect(page.get_by_role('heading',name='Un retour utile, un élève qui avance.')).to_be_visible()
    second.get_by_label('Objectif prioritaire').select_option('comprehension')
    expect(second.get_by_role('button',name='Recharger le profil')).to_be_visible()
    second.on('dialog', lambda dialog: dialog.accept())
    second.get_by_role('button',name='Recharger le profil').click()
    open_profile(second)
    expect(second.get_by_label('Objectif prioritaire')).to_have_value('feedback')
    print('Interruption réseau, nouvelle tentative et conflit entre onglets validés.')
    second.get_by_role('link', name='Commencer le diagnostic').click()
    second.get_by_role('radio').last.check()
    second.get_by_role('button', name='Valider ma réponse').click()
    expect(second.get_by_text('1 sur 3 situations traitées')).to_be_visible()
    second.reload()
    expect(second.get_by_text('1 sur 3 situations traitées')).to_be_visible()
    for count in [2, 3]:
        second.get_by_role('radio').first.check()
        second.get_by_role('button', name='Valider ma réponse').click()
        expect(second.get_by_text(f'{count} sur 3 situations traitées')).to_be_visible()
    expect(second.get_by_role('heading', name='Mon bilan initial')).to_be_visible()
    assert second.locator('article').count() == 3
    print('Diagnostic mobile : reprise, trois réponses et bilan confirmés.')
    second.get_by_role('link', name='Retour à mon parcours').click()
    expect(second.get_by_role('link', name='Relire mon bilan')).to_be_visible()
    from urllib.parse import urljoin
    second.goto(urljoin(second.url, '/formation'))
    expect(second.get_by_role('heading',name='La confiance, ça s’apprend.')).to_be_visible()
    second.goto(urljoin(second.url, '/atelier'))
    second.get_by_label('Nom de la fiche').fill('Révision des fractions')
    second.locator('label').filter(has=second.locator('input[value="revision"]')).click()
    second.get_by_role('button',name='Créer la fiche').click()
    expect(second.get_by_label('Titre de la fiche')).to_have_value('Révision des fractions')
    editor=second.locator('.monaco-editor textarea').first
    editor.focus()
    second.keyboard.press('Control+End')
    second.keyboard.type('% test de reprise')
    second.get_by_role('button',name='Enregistrer',exact=True).click()
    expect(second.get_by_role('link',name='Télécharger la source .tex enregistrée')).to_have_attribute('href', re.compile(r'/sources/2$'))
    second.reload()
    source=second.get_by_role('link',name='Télécharger la source .tex').get_attribute('href')
    assert '% test de reprise' in context.request.get(urljoin(second.url,source)).text()
    print('Atelier mobile : création depuis un modèle, édition, version et export validés.')
