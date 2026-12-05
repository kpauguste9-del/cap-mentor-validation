"""Parcours professeur écrit, aucun accès micro. Moteur conversation/voix simulé ; DB isolée."""
import io,json,os,socket,subprocess,tempfile,threading,time,wave
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from pathlib import Path
from urllib.request import urlopen
from playwright.sync_api import sync_playwright,expect
root=Path(__file__).resolve().parents[2]
calls=[];buffer=io.BytesIO()
with wave.open(buffer,'wb') as f:f.setparams((1,2,16000,0,'NONE','not compressed'));f.writeframes(b'\0\0'*16000)
class Engine(BaseHTTPRequestHandler):
 def log_message(self,*args):pass
 def do_POST(self):
  assert self.headers.get('Authorization')=='Bearer '+'x'*40
  payload=json.loads(self.rfile.read(int(self.headers.get('Content-Length','0'))));calls.append((self.path,payload))
  if self.path=='/audio':data=buffer.getvalue();kind='audio/wav'
  elif self.path=='/turn':data=json.dumps({'text':'Un exemple concret aiderait Sami. Que proposez-vous ?','emotion':'open'}).encode();kind='application/json'
  elif self.path=='/health':data=json.dumps({'status':'ok','backend':'test','model':'fixture','voice':True}).encode();kind='application/json'
  else:self.send_error(500);return
  self.send_response(200);self.send_header('Content-Type',kind);self.end_headers();self.wfile.write(data)
engine=ThreadingHTTPServer(('127.0.0.1',0),Engine);threading.Thread(target=engine.serve_forever,daemon=True).start()
with tempfile.TemporaryDirectory(prefix='cap-written-browser-') as folder:
 db=Path(folder)/'test.sqlite';db.touch()
 with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
 url=f'http://127.0.0.1:{port}'
 env=dict(os.environ,APP_ENV='testing',APP_DEBUG='false',APP_URL=url,DB_CONNECTION='sqlite',DB_DATABASE=str(db),DB_URL='',SESSION_DRIVER='file',CACHE_STORE='array',MAIL_MAILER='array',CAP_MENTOR_EXTERNAL_AI_ALLOWED='false',CAP_COACH_ENABLED='true',CAP_COACH_DRIVER='scripted',CAP_MENTOR_SIMULATION_ENABLED='true',CAP_MENTOR_STT_ENABLED='true',CAP_MENTOR_VOICE_ENABLED='true',CAP_MENTOR_ENGINE_PORT=str(engine.server_port),CAP_MENTOR_ENGINE_TOKEN='x'*40)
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
    page.add_init_script("window.microphoneRequests=0;window.deviceEnumerations=0;navigator.mediaDevices.getUserMedia=async()=>{window.microphoneRequests++;throw new Error('Unexpected microphone')};navigator.mediaDevices.enumerateDevices=async()=>{window.deviceEnumerations++;return []}")
    page.goto(url+'/login');page.locator('[name=email]').fill(account['email']);page.locator('[name=password]').fill(account['password']);page.get_by_role('button',name='Se connecter',exact=True).click();page.wait_for_url('**/dashboard');page.goto(url+'/simulation');page.get_by_role('button',name='Nadia · Parent inquiet',exact=False).click()
    expect(page.get_by_text('Vous répondez uniquement par écrit. Aucun microphone n’est utilisé.',exact=True)).to_be_visible()
    expect(page.get_by_role('button',name='Dicter ma réponse',exact=True)).to_have_count(0)
    page.get_by_label('Votre réponse',exact=True).fill('Je vous propose de revoir un exemple ensemble.')
    page.get_by_role('button',name='Répondre',exact=True).click();expect(page.get_by_text('Un exemple concret aiderait Sami. Que proposez-vous ?',exact=True)).to_be_visible(timeout=10000)
    expect(page.get_by_label('Votre réponse',exact=True)).to_have_value('')
    expect(page.locator('#simulation-privacy-reminder')).to_contain_text('Élève A')
    expect(page.get_by_label('Votre réponse',exact=True)).to_have_attribute('aria-describedby','simulation-privacy-reminder')
    assert page.evaluate('window.microphoneRequests===0&&window.deviceEnumerations===0')
    assert any(path=='/turn' for path,data in calls);assert not any(path=='/transcribe' for path,data in calls)
    page.set_viewport_size({'width':390,'height':844});assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    page.screenshot(path=str(root/'docs/apercu/simulation-professeur-ecrit.png'),full_page=True)
    for route in ['/mentor','/bibliotheque','/coach']:
     page.goto(url+route)
     if route=='/coach':page.get_by_role('button',name='Commencer l’échange',exact=True).click()
     print('Rappel de confidentialité : '+route,flush=True)
     expect(page.locator('p:visible').filter(has_text='Confidentialité · loi 09-08').first).to_be_visible()
     assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),route
    page.goto(url+'/simulation');page.locator('#simulation-privacy-reminder').scroll_into_view_if_needed()
    page.screenshot(path=str(root/'docs/apercu/confidentialite-simulation-mobile.png'),full_page=True)
    assert not errors,errors;print('Professeur écrit : vraie sauvegarde de l’échange, moteur/voix simulés, zéro accès micro/énumération/transcription même ancien flag STT actif, desktop/390 px.',flush=True)
    browser.close()
  finally:server.terminate();server.wait(timeout=10);engine.shutdown()
