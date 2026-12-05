"""Mesure locale RNNoise sur voix fictive + bruit ajouté. Pas de génération LLM.
La réponse STT est simulée pour isoler la mesure audio ; les samples/filtre sont réels.
"""
import array,base64,io,json,math,os,random,socket,subprocess,tempfile,time,wave
from pathlib import Path
from urllib.request import urlopen
from playwright.sync_api import sync_playwright,expect
root=Path(__file__).resolve().parents[2]
sample=Path(os.environ.get('CAP_TEST_MIC_AUDIO','/tmp/cap-micro-sample.wav'))
with wave.open(str(sample),'rb') as f:
 assert f.getframerate()==16000 and f.getnchannels()==1;original=array.array('h',f.readframes(f.getnframes()))
rng=random.Random(42);noisy=array.array('h',(max(-32768,min(32767,round(value+800*math.sin(2*math.pi*50*i/16000)+rng.uniform(-400,400)))) for i,value in enumerate(original)))
def rms(samples,start,end):
 values=samples[int(start*16000):int(end*16000)];return math.sqrt(sum((v/32768)**2 for v in values)/len(values))
with tempfile.TemporaryDirectory(prefix='cap-noise-test-') as folder:
 folder=Path(folder);sound=folder/'noisy.wav'
 with wave.open(str(sound),'wb') as f:f.setparams((1,2,16000,0,'NONE','not compressed'));f.writeframes(noisy.tobytes())
 db=folder/'test.sqlite';db.touch()
 with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
 url=f'http://127.0.0.1:{port}'
 env=dict(os.environ,APP_ENV='testing',APP_DEBUG='false',APP_URL=url,DB_CONNECTION='sqlite',DB_DATABASE=str(db),DB_URL='',SESSION_DRIVER='file',CACHE_STORE='array',MAIL_MAILER='array',CAP_MENTOR_EXTERNAL_AI_ALLOWED='false',CAP_MENTOR_AGENT='scripted',CAP_MENTOR_SIMULATION_ENABLED='true',CAP_MENTOR_STT_ENABLED='true',CAP_MENTOR_VOICE_ENABLED='false')
 subprocess.run(['php','artisan','migrate','--force'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
 account=json.loads(subprocess.check_output(['php','tests/browser/training_fixture.php'],cwd=root,env=env))
 with (folder/'server.log').open('w') as log:
  server=subprocess.Popen(['php','artisan','serve','--host=127.0.0.1',f'--port={port}','--no-reload'],cwd=root,env=env,stdout=log,stderr=log)
  try:
   for _ in range(80):
    try:urlopen(url,timeout=1).close();break
    except OSError:time.sleep(.15)
   with sync_playwright() as p:
    browser=p.chromium.launch(executable_path='/snap/brave/current/opt/brave.com/brave/brave',args=['--no-sandbox','--disable-dev-shm-usage','--use-fake-ui-for-media-stream','--use-fake-device-for-media-stream','--use-file-for-fake-audio-capture='+str(sound)])
    context=browser.new_context(permissions=['microphone']);page=context.new_page();errors=[];external=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.on('request',lambda r:external.append(r.url) if r.url.startswith('http') and not r.url.startswith(url+'/') else None)
    page.route('**/transcription',lambda route:route.fulfill(status=200,content_type='application/json',body='{"text":"Essai audio fictif."}'))
    page.goto(url+'/login');page.locator('[name=email]').fill(account['email']);page.locator('[name=password]').fill(account['password']);page.get_by_role('button',name='Se connecter',exact=True).click();page.wait_for_url('**/dashboard');page.goto(url+'/simulation');page.get_by_role('button',name='Nadia · Parent inquiet',exact=False).click()
    results={}
    for enabled in [True,False]:
     checkbox=page.get_by_label('Réduction du bruit renforcée',exact=True);checkbox.set_checked(enabled)
     page.get_by_role('button',name='Dicter ma réponse',exact=True).click()
     expect(page.get_by_text('Micro actif : je vous écoute.',exact=True)).to_be_visible(timeout=30000)
     page.wait_for_timeout(8000)
     page.get_by_role('button',name='Terminer la dictée',exact=True).click()
     expect(page.get_by_role('button',name='Dicter ma réponse',exact=True)).to_be_enabled(timeout=10000)
     expect(page.get_by_text('Filtre renforcé indisponible : réduction du bruit du navigateur utilisée.',exact=True)).to_have_count(0)
     blob=page.get_by_label('Réécouter ma prise',exact=True).get_attribute('src')
     encoded=page.evaluate("async url=>{let b=new Uint8Array(await(await fetch(url)).arrayBuffer());let s='';for(let x of b)s+=String.fromCharCode(x);return btoa(s)}",blob)
     raw=base64.b64decode(encoded)
     with wave.open(io.BytesIO(raw),'rb') as f:signal=array.array('h',f.readframes(f.getnframes()))
     key='rnnoise' if enabled else 'browser_only';results[key]={'noise_rms':rms(signal,.6,1.2),'speech_rms':rms(signal,2.5,4.5),'duration':len(signal)/16000}
     Path('/tmp/cap-noise-'+key+'.wav').write_bytes(raw)
    results['input_noise_rms']=rms(noisy,.6,1.2)
    results['noise_reduction_db']=20*math.log10(results['input_noise_rms']/max(results['rnnoise']['noise_rms'],1e-9))
    assert results['noise_reduction_db']>8,results
    assert results['rnnoise']['speech_rms']>.01,results
    assert not errors,errors;assert not external,external
    Path('/tmp/cap-noise-metrics.json').write_text(json.dumps(results,indent=2));print(json.dumps(results),flush=True)
    browser.close()
  finally:server.terminate();server.wait(timeout=10)
