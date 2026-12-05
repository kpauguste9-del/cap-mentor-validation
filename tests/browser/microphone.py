"""Recette réelle Silero + Whisper local, micro Chromium alimenté par un WAV fictif.
Pas d'appel au LLM : la dictée reste un brouillon jusqu'à Répondre.
Préparer /tmp/cap-micro-sample.wav avec une phrase française et du silence final.
"""
import json,os,socket,subprocess,tempfile,time
from pathlib import Path
from urllib.request import urlopen
from playwright.sync_api import sync_playwright,expect
root=Path(__file__).resolve().parents[2]
sample=Path(os.environ.get('CAP_TEST_MIC_AUDIO','/tmp/cap-micro-sample.wav'))
assert sample.is_file(),'Préparer le WAV de recette.'
with tempfile.TemporaryDirectory(prefix='cap-micro-browser-') as folder:
 db=Path(folder)/'test.sqlite';db.touch()
 with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
 url=f'http://127.0.0.1:{port}'
 env=dict(os.environ,APP_ENV='testing',APP_URL=url,DB_CONNECTION='sqlite',DB_DATABASE=str(db),DB_URL='',SESSION_DRIVER='file',CACHE_STORE='array',APP_DEBUG='false',MAIL_MAILER='array',CAP_MENTOR_EXTERNAL_AI_ALLOWED='false',CAP_MENTOR_AGENT='scripted',CAP_COACH_DRIVER='scripted',CAP_MENTOR_SIMULATION_ENABLED='true',CAP_MENTOR_STT_ENABLED='true',CAP_MENTOR_VOICE_ENABLED='true')
 subprocess.run(['php','artisan','migrate','--force'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
 account=json.loads(subprocess.check_output(['php','tests/browser/training_fixture.php'],cwd=root,env=env))
 with (Path(folder)/'server.log').open('w') as log:
  server=subprocess.Popen(['php','artisan','serve','--host=127.0.0.1',f'--port={port}','--no-reload'],cwd=root,env=env,stdout=log,stderr=log)
  try:
   for _ in range(80):
    try:urlopen(url,timeout=1).close();break
    except OSError:time.sleep(.15)
   with sync_playwright() as p:
    browser=p.chromium.launch(executable_path='/snap/brave/current/opt/brave.com/brave/brave',args=['--no-sandbox','--disable-dev-shm-usage','--use-fake-ui-for-media-stream','--use-fake-device-for-media-stream','--use-file-for-fake-audio-capture='+str(sample)])
    context=browser.new_context(viewport={'width':1440,'height':1000},permissions=['microphone']);page=context.new_page();errors=[];external=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.on('request',lambda r:external.append(r.url) if r.url.startswith('http') and not r.url.startswith(url+'/') else None)
    page.add_init_script('''window.capturedStreams=[];let original=navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);navigator.mediaDevices.getUserMedia=async(...args)=>{let s=await original(...args);window.capturedStreams.push(s);return s};window.media=[];let play=HTMLMediaElement.prototype.play;HTMLMediaElement.prototype.play=function(){window.media.push(this);return play.call(this)};window.pauses=0;let pause=HTMLMediaElement.prototype.pause;HTMLMediaElement.prototype.pause=function(){window.pauses++;return pause.call(this)}''')
    page.add_init_script("let originalFetch=window.fetch;window.fetch=function(input,options){if(typeof input==='string'&&input.includes('/transcription')&&options?.body instanceof FormData)window.lastTranscriptionLanguage=options.body.get('language');return originalFetch.call(this,input,options)}")
    page.goto(url+'/login');page.locator('[name=email]').fill(account['email']);page.locator('[name=password]').fill(account['password']);page.get_by_role('button',name='Se connecter',exact=True).click();page.wait_for_url('**/dashboard');page.goto(url+'/simulation')
    page.get_by_role('button',name='Nadia · Parent inquiet',exact=False).click()
    expect(page.get_by_label('Votre réponse',exact=True)).to_be_visible()
    page.wait_for_function('window.media.some(m=>!m.paused)',timeout=30000)
    before=page.evaluate('window.capturedStreams.length');assert before==0
    page.get_by_label('Votre réponse',exact=True).fill('Mon introduction.')
    page.evaluate("document.documentElement.lang='en'")
    uploads_before_finish=[];page.on('request',lambda r:uploads_before_finish.append(r) if '/transcription' in r.url else None)
    page.get_by_role('button',name='Dicter ma réponse',exact=True).click()
    assert page.evaluate('window.media.every(m=>m.paused)'), 'La voix du personnage doit être arrêtée avant la capture.'
    with page.expect_response(lambda r:'/transcription' in r.url,timeout=150000) as result:
     page.wait_for_function('window.capturedStreams.length>0',timeout=30000)
     expect(page.get_by_text('Parole détectée : le personnage vous laisse parler.',exact=True)).to_be_visible(timeout=30000)
     assert page.evaluate('window.media.every(m=>m.paused)')
     expect(page.get_by_text('Pause détectée : continuez ou terminez la dictée.',exact=True)).to_be_visible(timeout=20000)
     assert not uploads_before_finish,'Une hésitation ne doit pas soumettre la phrase.'
     page.get_by_role('button',name='Terminer la dictée',exact=True).click()
     expect(page.get_by_role('button',name='Transcription en cours…',exact=True)).to_be_visible(timeout=30000)
     page.evaluate("Object.defineProperty(document,'hidden',{configurable:true,get:()=>true});document.dispatchEvent(new Event('visibilitychange'))")
    assert result.value.status==200,(result.value.status,result.value.text())
    assert page.evaluate('window.lastTranscriptionLanguage')=='fr'
    expect(page.get_by_text('Filtre renforcé indisponible : réduction du bruit du navigateur utilisée.',exact=True)).to_have_count(0)
    assert page.evaluate('window.capturedStreams[0].getAudioTracks()[0].getSettings().autoGainControl') is False
    page.wait_for_function('document.querySelector("#simulation-reply").value.length>25',timeout=5000)
    page.evaluate("Object.defineProperty(document,'hidden',{configurable:true,get:()=>false});document.dispatchEvent(new Event('visibilitychange'))")
    text=page.get_by_label('Votre réponse',exact=True).input_value();assert text.startswith('Mon introduction.') and ('inquiétude' in text.lower() or 'difficulté' in text.lower()),text
    expect(page.get_by_role('button',name='Dicter ma réponse',exact=True)).to_be_enabled()
    preview=page.get_by_label('Réécouter ma prise',exact=True)
    expect(preview).to_be_visible()
    page.wait_for_function("document.querySelector('audio[controls]')?.readyState>=1")
    assert preview.evaluate('(a)=>a.duration')>4
    preview.evaluate('(a)=>a.play()');page.wait_for_timeout(300);preview.evaluate('(a)=>a.pause()')

    assert page.evaluate('window.capturedStreams.every(s=>s.getTracks().every(t=>t.readyState==="ended"))')
    # No automatic submission to the conversation.
    assert page.locator('#simulation-reply').input_value()==text
    page.set_viewport_size({'width':390,'height':844});assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    (root/'docs/apercu').mkdir(exist_ok=True);page.screenshot(path=str(root/'docs/apercu/microphone-mobile.png'),full_page=True)
    page.set_viewport_size({'width':1440,'height':1000})
    # Navigation destroys a newly activated microphone even before a full utterance.
    page.get_by_role('button',name='Dicter ma réponse',exact=True).click();page.wait_for_function('window.capturedStreams.length>1',timeout=10000)
    page.get_by_role('link',name='Vue d’ensemble',exact=True).click();page.wait_for_url('**/dashboard')
    assert page.evaluate('window.capturedStreams.every(s=>s.getTracks().every(t=>t.readyState==="ended"))')
    # A real Silero run over a pure tone does not validate speech; manual finish must still submit captured audio.
    import wave,math,struct
    tone=Path(folder)/'tone.wav'
    with wave.open(str(tone),'wb') as f:
     f.setparams((1,2,16000,0,'NONE','not compressed'));f.writeframes(b''.join(struct.pack('<h',int(5000*math.sin(2*math.pi*1000*i/16000))) for i in range(16000*8)))
    manual_browser=p.chromium.launch(executable_path='/snap/brave/current/opt/brave.com/brave/brave',args=['--no-sandbox','--disable-dev-shm-usage','--use-fake-ui-for-media-stream','--use-fake-device-for-media-stream','--use-file-for-fake-audio-capture='+str(tone)])
    manual=manual_browser.new_context(storage_state=context.storage_state());manual_page=manual.new_page();manual_page.on('pageerror',lambda e:errors.append(str(e)))
    uploads=[]
    manual_page.route('**/transcription',lambda route:(uploads.append(route.request),route.fulfill(status=200,content_type='application/json',body='{"text":"Test du mode manuel."}'))[-1])
    manual_page.goto(url+'/simulation');manual_page.get_by_label('Réduction du bruit renforcée',exact=True).uncheck();manual_page.get_by_role('button',name='Dicter ma réponse',exact=True).click()
    manual_page.wait_for_function('document.querySelector("meter")?.value>0.1',timeout=30000)
    manual_page.wait_for_timeout(600)
    expect(manual_page.get_by_text('Micro actif : je vous écoute.',exact=True)).to_be_visible()
    manual_page.get_by_role('button',name='Terminer la dictée',exact=True).click()
    expect(manual_page.get_by_label('Votre réponse',exact=True)).to_have_value('Test du mode manuel.')
    assert len(uploads)==1
    # Muted input: explicit error rather than silently returning to idle, and no upload.
    manual_page.add_init_script('let original=navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);navigator.mediaDevices.getUserMedia=async(...args)=>{let s=await original(...args);s.getTracks().forEach(t=>t.enabled=false);return s}')
    manual_page.reload();manual_page.get_by_role('button',name='Dicter ma réponse',exact=True).click()
    expect(manual_page.get_by_text('Micro actif : je vous écoute.',exact=True)).to_be_visible(timeout=30000)
    manual_page.wait_for_timeout(500);manual_page.get_by_role('button',name='Terminer la dictée',exact=True).click()
    expect(manual_page.get_by_text('Aucun signal vocal exploitable. Vérifiez le microphone sélectionné et son volume.',exact=True)).to_be_visible()
    assert len(uploads)==1
    manual_browser.close()
    denied_browser=p.chromium.launch(executable_path='/snap/brave/current/opt/brave.com/brave/brave',args=['--no-sandbox','--disable-dev-shm-usage','--use-fake-device-for-media-stream'])
    denied=denied_browser.new_context(storage_state=context.storage_state())
    other=denied.new_page();other.goto(url+'/simulation')
    cdp=denied.new_cdp_session(other);info=cdp.send('Target.getTargetInfo')['targetInfo']
    cdp.send('Browser.setPermission',{'permission':{'name':'microphone'},'setting':'denied','origin':url,'browserContextId':info['browserContextId']})
    assert other.evaluate("navigator.permissions.query({name:'microphone'}).then(p=>p.state)")=='denied'
    other.get_by_role('button',name='Dicter ma réponse',exact=True).click()
    expect(other.get_by_text('Accès au microphone refusé. Autorisez-le dans votre navigateur ou utilisez le clavier.',exact=True)).to_be_visible(timeout=30000)
    expect(other.get_by_label('Votre réponse',exact=True)).to_be_enabled();denied.close();denied_browser.close()
    assert not errors,errors;assert not external,external
    print('Silero réel + Whisper local : phrase entière après une pause, français indépendant de la langue UI, réécoute réelle, onglet masqué sans perte de texte, fin manuelle sans validation Silero (réponse STT simulée), entrée muette sans envoi, sélection micro,  dictée française ajoutée au brouillon, pas d’envoi automatique, micro libéré après dictée et navigation, 390 px, aucune erreur JS ou requête externe.',flush=True)
    browser.close()
  finally:server.terminate();server.wait(timeout=10)
