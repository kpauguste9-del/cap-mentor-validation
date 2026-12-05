"""Recette réelle groupe/PPO/Gemini/Piper sur SQLite temporaire.
Consomme quelques appels au fournisseur déjà autorisé. N'utilise que des textes fictifs.
"""
import json,os,re,socket,subprocess,tempfile,time
from pathlib import Path
from urllib.request import urlopen
from playwright.sync_api import sync_playwright,expect
root=Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory(prefix='cap-group-browser-') as folder:
 db=Path(folder)/'test.sqlite';db.touch()
 with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
 url=f'http://127.0.0.1:{port}'
 env=dict(os.environ,APP_ENV='testing',APP_DEBUG='false',APP_URL=url,DB_CONNECTION='sqlite',DB_DATABASE=str(db),DB_URL='',SESSION_DRIVER='file',CACHE_STORE='array',MAIL_MAILER='array',CAP_MENTOR_GROUP_ENABLED='true',CAP_MENTOR_SIMULATION_ENABLED='true',CAP_MENTOR_STT_ENABLED='false',CAP_MENTOR_VOICE_ENABLED='true')
 subprocess.run(['php','artisan','migrate','--force'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
 account=json.loads(subprocess.check_output(['php','tests/browser/training_fixture.php'],cwd=root,env=env))
 with (Path(folder)/'server.log').open('w') as log:
  server=subprocess.Popen(['php','artisan','serve','--host=127.0.0.1',f'--port={port}','--no-reload'],cwd=root,env=env,stdout=log,stderr=log)
  try:
   for _ in range(80):
    try:urlopen(url,timeout=1).close();break
    except OSError:time.sleep(.15)
   with sync_playwright() as p:
    browser=p.chromium.launch(executable_path='/snap/brave/current/opt/brave.com/brave/brave',args=['--no-sandbox','--disable-dev-shm-usage']);context=browser.new_context(viewport={'width':1440,'height':1000});page=context.new_page();errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.add_init_script("window.microphones=0;navigator.mediaDevices.getUserMedia=async()=>{window.microphones++;throw new Error('Unexpected microphone')};window.plays=0;let original=HTMLMediaElement.prototype.play;HTMLMediaElement.prototype.play=async function(){await original.call(this);window.plays++}")
    page.goto(url+'/login');page.locator('[name=email]').fill(account['email']);page.locator('[name=password]').fill(account['password']);page.get_by_role('button',name='Se connecter',exact=True).click();page.wait_for_url('**/dashboard');page.goto(url+'/simulation')
    expect(page.get_by_label('Objectif de la séance de groupe',exact=False)).to_be_visible()
    with page.expect_response(lambda r:r.url.endswith('/simulation') and r.request.method=='POST',timeout=30000) as start:
     page.get_by_role('button',name=re.compile('Classe de trois élèves')).click()
    run=start.value.json();assert run['group']['controller']['kind']=='ppo',run
    expect(page.get_by_role('heading',name='Votre groupe fictif',exact=True)).to_be_visible()
    expect(page.locator('#simulation-privacy-reminder')).to_be_visible()
    page.wait_for_function('window.plays>0',timeout=30000)
    initial_voice_plays=page.evaluate('window.plays')
    sources=[]
    def reply(text,target):
     page.get_by_label('Je m’adresse à',exact=False).select_option(target);page.get_by_label('Votre réponse',exact=True).fill(text)
     with page.expect_response(lambda r:r.url.endswith('/tour') and r.request.method=='POST',timeout=170000) as response:
      page.get_by_role('button',name='Répondre',exact=True).click()
     assert response.value.status==200,(response.value.status,response.value.text())
     state=response.value.json();assert state['group']['controller']['kind']=='ppo'
     assert state['messages'][-2]['addressee']==target
     assert target=='all' or state['messages'][-1]['speaker'] in [target,'group']
     sources.append(state['group']['generation_mode']);return state
    first=reply('Inès, prends ton temps. Peux-tu expliquer une première étape ?','ines')
    assert first['messages'][-1]['speaker']=='ines'
    second=reply('Prenons un exemple ensemble : un demi et deux quarts représentent la même quantité. Qui peut reformuler ?','all')
    # A failed request must not discard the teacher's writing or advance the stored revision.
    text='Sami, merci. Essayons une étape ensemble. Comment représentes-tu un demi ?'
    page.get_by_label('Je m’adresse à',exact=False).select_option('sami');page.get_by_label('Votre réponse',exact=True).fill(text)
    page.route('**/simulation/*/tour',lambda route:route.abort());page.get_by_role('button',name='Répondre',exact=True).click();expect(page.get_by_role('alert').first).to_be_visible();expect(page.get_by_label('Votre réponse',exact=True)).to_have_value(text);page.unroute('**/simulation/*/tour')
    third=reply(text,'sami');assert third['revision']==3
    page.reload();expect(page.get_by_role('heading',name='Votre groupe fictif',exact=True)).to_be_visible();expect(page.get_by_text(text,exact=True)).to_be_visible()
    page.get_by_role('button',name='Terminer et voir le bilan',exact=True).click();expect(page.get_by_role('heading',name='Bilan pédagogique',exact=True)).to_be_visible(timeout=30000)
    expect(page.get_by_text('Prochaine mise en situation',exact=True)).to_have_count(0)
    page.screenshot(path=str(root/'docs/apercu/groupe-rl-desktop.png'),full_page=True)
    page.set_viewport_size({'width':390,'height':844});assert page.evaluate('document.documentElement.scrollWidth<=innerWidth');page.screenshot(path=str(root/'docs/apercu/groupe-rl-mobile.png'),full_page=True)
    assert page.evaluate('window.microphones')==0;assert not errors,errors
    print(json.dumps({'group':'passed','controller':third['group']['controller'],'turns':third['group']['turn'],'generation_modes':sources,'initial_voice_plays':initial_voice_plays,'mobile_width':390},ensure_ascii=False),flush=True)
    browser.close()
  finally:server.terminate();server.wait(timeout=10)
