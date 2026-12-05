"""Capture réelle de Cap Mentor, base temporaire et fournisseurs désactivés.
Exécuter avec services/cap-mentor-engine/.venv/bin/python scripts/record-demo.py.
"""
import json, os, socket, subprocess, tempfile, time, sqlite3
from pathlib import Path
from urllib.request import urlopen
from playwright.sync_api import sync_playwright, expect
root=Path(__file__).resolve().parents[1]
out=root/'output/demo'; out.mkdir(parents=True,exist_ok=True)
with tempfile.TemporaryDirectory(prefix='cap-demo-') as folder:
    folder=Path(folder); db=folder/'demo.sqlite'; db.touch()
    with socket.socket() as s: s.bind(('127.0.0.1',0)); port=s.getsockname()[1]
    url=f'http://127.0.0.1:{port}'
    env=dict(os.environ, APP_ENV='testing', APP_URL=url, DB_CONNECTION='sqlite', DB_DATABASE=str(db), DB_URL='', SESSION_DRIVER='file', CACHE_STORE='array', MAIL_MAILER='array', CAP_MENTOR_EXTERNAL_AI_ALLOWED='false', CAP_EEF_ENABLED='true', CAP_MENTOR_AGENT='scripted', CAP_COACH_DRIVER='scripted', CAP_MENTOR_SIMULATION_ENABLED='true', CAP_COACH_ENABLED='true', CAP_MENTOR_VOICE_ENABLED='false', CAP_RAG_ANSWERS='extractive', GOOGLE_CLIENT_ID='',GOOGLE_CLIENT_SECRET='')
    subprocess.run(['php','artisan','migrate','--force'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
    subprocess.run(['php','artisan','cap:import-training',str(root/'storage/app/private/course-imports/manifest.json'),'--publish'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
    account=json.loads(subprocess.check_output(['php','tests/browser/eef_fixture.php'],cwd=root,env=env))
    con=sqlite3.connect(db); con.execute("update users set name='Professeur Démo', email='demo@example.test'"); con.commit(); account['email']='demo@example.test'
    lesson=con.execute('select l.id from lessons l join training_modules m on m.id=l.training_module_id order by m.position,l.position limit 1').fetchone()[0]
    reading=con.execute('select r.id from training_readings r join training_modules m on m.id=r.module_id order by m.position,r.position limit 1').fetchone()[0]
    con.close()
    with (out/'capture.log').open('w') as log:
      server=subprocess.Popen(['php','artisan','serve','--host=127.0.0.1',f'--port={port}','--no-reload'],cwd=root,env=env,stdout=log,stderr=log)
      try:
        for _ in range(100):
          try: urlopen(url,timeout=1).close(); break
          except OSError: time.sleep(.15)
        with sync_playwright() as p:
          browser=p.chromium.launch(executable_path='/snap/brave/current/opt/brave.com/brave/brave',args=['--no-sandbox','--disable-dev-shm-usage'])
          # Authenticate outside the recording: no passwords appear in the film.
          auth=browser.new_context(); page=auth.new_page(); page.goto(url+'/login')
          page.locator('[name=email]').fill(account['email']); page.locator('[name=password]').fill(account['password'])
          page.get_by_role('button',name='Se connecter',exact=True).click(); page.wait_for_url('**/dashboard'); state=auth.storage_state(); auth.close()
          context=browser.new_context(storage_state=state,viewport={'width':1600,'height':900},record_video_dir=str(folder/'video'),record_video_size={'width':1600,'height':900},reduced_motion='reduce')
          context.add_init_script("try { localStorage?.setItem('appearance','light') } catch (_) {}")
          page=context.new_page(); original_wait=page.wait_for_timeout; page.wait_for_timeout=lambda ms: original_wait(ms*float(os.environ.get('DEMO_TIMING','1'))); errors=[]; page.on('pageerror',lambda e:errors.append(str(e)))
          chapters=[]; start=time.monotonic()
          def caption(title,subtitle):
            page.evaluate('''([title,subtitle])=>{document.querySelector('#demo-caption')?.remove();let el=document.createElement('div');el.id='demo-caption';el.style.cssText='position:fixed;bottom:0;left:0;right:0;height:88px;z-index:2147483647;background:#101927f5;color:white;border-top:3px solid #ef5608;padding:15px 36px;box-sizing:border-box;font-family:Arial,sans-serif;pointer-events:none;box-shadow:0 -8px 32px #0002';let t=document.createElement('div');t.textContent=title;t.style.cssText='font-size:22px;font-weight:700;margin-bottom:7px';let s=document.createElement('div');s.textContent=subtitle;s.style.cssText='font-size:17px;color:#d5dfec';el.append(t,s);document.body.append(el)}''',[title,subtitle])
            chapters.append({'seconds':round(time.monotonic()-start,1),'title':title}); print(title,flush=True)
          def scene(route,title,subtitle,hold=7):
            page.goto(url+route); page.wait_for_load_state('networkidle'); caption(title,subtitle); page.wait_for_timeout(hold*1000)
            page.screenshot(path=str(out/f'scene-{len(chapters):02d}.png'))
          scene('/','CAP MENTOR · Démonstration','Un espace pour préparer ses cours, se former et faire évoluer sa pratique.',6)
          scene('/dashboard','01 · Votre espace professeur','Retrouver ses outils et reprendre son parcours depuis un seul tableau de bord.',8)
          page.mouse.move(1200,500); page.mouse.wheel(0,480); page.wait_for_timeout(3500); page.mouse.wheel(0,-480); page.wait_for_timeout(1500)
          scene('/mentor','02 · Un mentor fondé sur des sources','Cette séquence utilise les extraits EEF, sans génération externe.',4)
          question=page.get_by_label('Votre question',exact=True); question.press_sequentially('Comment aider mes élèves à planifier et vérifier leur compréhension ?',delay=40)
          page.wait_for_timeout(1000)
          with page.expect_response(lambda r:'/mentor/questions' in r.url and r.request.method=='POST') as response:
            page.get_by_role('button',name='Envoyer la question',exact=True).click()
          answer=response.value.json()['messages'][-1]; assert answer['corpus']=='eef' and answer['sources'] and answer['mode']=='extractive'
          caption('Des passages cités et vérifiables','Les documents, les pages et les scores BM25 rendent la recherche consultable.'); page.wait_for_timeout(9000)
          source=answer['sources'][0]; page.get_by_role('button',name='Source '+str(source['n'])+' : '+source['title'],exact=True).first.click(); page.wait_for_timeout(5000); page.screenshot(path=str(out/'eef.png'))
          scene('/formation','03 · Se former à son rythme','Des modules structurés : vidéos, lectures PDF et quiz de progression.',7)
          scene(f'/formation/{lesson}','Des capsules vidéo intégrées','Consulter les ressources du module dans son espace de formation.',3)
          video=page.locator('video'); page.wait_for_function('document.querySelector("video").readyState>=1',timeout=30000);video.evaluate('(v)=>{v.muted=true;return v.play()}');page.wait_for_timeout(6500); page.wait_for_function('document.querySelector("video").currentTime>1',timeout=30000);video.evaluate('(v)=>v.pause()')
          scene(f'/formation/lectures/{reading}','Des lectures pour approfondir','Les PDF associés complètent les capsules de formation.',5)
          scene('/atelier','04 · Préparer une fiche de cours','Choisir un modèle et conserver ses documents dans l’atelier LaTeX.',3)
          page.get_by_label('Nom de la fiche').press_sequentially('Révision des fractions',delay=70)
          page.locator('label').filter(has=page.locator('input[value="revision"]')).click();page.get_by_role('button',name='Créer la fiche').click();page.wait_for_url('**/atelier/*');page.wait_for_timeout(1200)
          source=r"""\documentclass[11pt,a4paper]{article}
\usepackage[T1]{fontenc}
\usepackage[utf8]{inputenc}
\usepackage[french]{babel}
\usepackage[margin=2.5cm]{geometry}
\usepackage{amsmath,xcolor}
\definecolor{capblue}{HTML}{06499B}
\title{\color{capblue} Révision des fractions}
\author{Cap Mentor -- Fiche de démonstration}
\date{}
\begin{document}
\maketitle
\section*{Objectif de la séance}
Comparer, additionner et simplifier des fractions en expliquant chaque étape.
\section*{Notions essentielles}
Une fraction représente un partage en parts égales. Pour additionner deux fractions, on choisit un dénominateur commun.
\[\frac{1}{3}+\frac{1}{6}=\frac{2}{6}+\frac{1}{6}=\frac{3}{6}=\frac{1}{2}\]
\section*{À vous de jouer}
\begin{enumerate}
\item Simplifier $\frac{12}{18}$ et justifier votre réponse.
\item Calculer $\frac{3}{4}+\frac{1}{8}$.
\item Une classe a lu $\frac{2}{5}$ d'un livre lundi puis $\frac{1}{4}$ mardi. Quelle part reste-t-il à lire ?
\end{enumerate}
\section*{Vérifier sa compréhension}
Expliquez à un camarade pourquoi on ne peut pas additionner directement les dénominateurs. Puis vérifiez votre raisonnement avec un dessin.
\end{document}"""
          editor=page.locator('.monaco-editor textarea').first;editor.focus();page.keyboard.press('Control+Home');page.keyboard.press('Control+A');page.keyboard.insert_text(source)
          page.get_by_role('button',name='Enregistrer',exact=True).click();page.wait_for_timeout(1500)
          caption('Du modèle au PDF','Modifier la source, compiler et télécharger une fiche prête à utiliser.');page.wait_for_timeout(3500)
          page.get_by_role('button',name='Compiler',exact=True).click();expect(page.get_by_title('Aperçu PDF de la fiche')).to_be_visible(timeout=60000);page.wait_for_timeout(5000)
          # Validate real compiled PDF separately, even if native PDF plugin is unavailable.
          pdfsrc=page.get_by_title('Aperçu PDF de la fiche').get_attribute('src'); pdf=context.request.get(url+pdfsrc.split('#')[0]); assert pdf.status==200 and pdf.body().startswith(b'%PDF');(out/'fiche-demo.pdf').write_bytes(pdf.body());page.screenshot(path=str(out/'atelier.png'))
          # Show the actual compiled artifact in a presentation card: native PDF viewer is unavailable headless.
          import base64
          subprocess.run(['pdftoppm','-png','-singlefile','-scale-to','1000',str(out/'fiche-demo.pdf'),str(out/'fiche-demo')],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
          data=base64.b64encode((out/'fiche-demo.png').read_bytes()).decode()
          page.set_content('<html><body style="margin:0;background:#eaf0f7;display:flex;align-items:center;justify-content:center;height:100vh;font-family:Arial"><div style="margin-right:70px;max-width:430px"><div style="color:#ee5600;font-weight:bold;letter-spacing:3px">CAP MENTOR · ATELIER</div><h1 style="font-size:44px;color:#12365b">La fiche est prête.</h1><p style="font-size:23px;line-height:1.5;color:#4c6174">Le PDF réellement produit par la compilation, prêt à télécharger et à partager.</p></div><img style="height:740px;box-shadow:0 12px 50px #16355333" src="data:image/png;base64,'+data+'"></body></html>')
          caption('Le résultat : un PDF utilisable','Aperçu du fichier effectivement compilé pendant cette démonstration.');page.wait_for_timeout(6500);page.screenshot(path=str(out/'pdf-resultat.png'))
          scene('/simulation','05 · Des situations pour s’entraîner','Explorer les scénarios de simulation et les personnages proposés.',7)
          scene('/dashboard','CAP MENTOR · Préparer, pratiquer, progresser','Démonstration sur données fictives · aucune information personnelle affichée.',6)
          assert not errors,errors
          video_path=page.video.path();context.close();browser.close()
          import shutil;shutil.copy2(video_path,out/'capture.webm')
          (out/'chapitres.json').write_text(json.dumps(chapters,ensure_ascii=False,indent=2))
          print('Capture validée : EEF, vidéo et compilation PDF réels ; aucune erreur JavaScript.',flush=True)
      finally: server.terminate();server.wait(timeout=10)
