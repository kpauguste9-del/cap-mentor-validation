"""Vérifie la lecture du MP4 exporté dans le navigateur et capture des images clés."""
import json
from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1];out=root/'output/demo'
(out/'Voir-la-demo.html').write_text('''<!doctype html><html lang="fr"><meta charset="utf-8"><title>Cap Mentor — Démonstration</title><style>body{margin:0;background:#101927;color:#fff;font-family:Arial;padding:4vh 5vw}h1{font-size:28px}span{color:#ff681b}p{color:#c9d4e4}video{width:100%;max-height:78vh;background:#000;border-radius:12px}a{color:#ff8a4e}</style><h1>Cap<span>Mentor</span> · Démonstration</h1><p>Présentation de l’application · sans voix · données fictives</p><video controls preload="metadata" poster="scene-01.png" src="Cap-Mentor-Demo.mp4"></video><p><a href="Cap-Mentor-Demo.mp4" download>Télécharger la vidéo MP4</a></p></html>''')
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/snap/brave/current/opt/brave.com/brave/brave',args=['--no-sandbox']);page=browser.new_page(viewport={'width':1600,'height':1000});page.goto((out/'Voir-la-demo.html').as_uri());v=page.locator('video');page.wait_for_function('document.querySelector("video").readyState>=1');info=v.evaluate('(v)=>({duration:v.duration,width:v.videoWidth,height:v.videoHeight,audioTracks:v.audioTracks?.length??null})');assert info['width']==1920 and info['height']==1080;assert info['duration']>60
 v.evaluate('(v)=>{v.muted=true;return v.play()}');page.wait_for_function('document.querySelector("video").currentTime>1');v.evaluate('(v)=>v.pause()')
 for i,t in enumerate([5,info['duration']/2,info['duration']-5]):
  v.evaluate('(v,t)=>v.currentTime=t',t);page.wait_for_timeout(1000);page.screenshot(path=str(out/f'controle-video-{i+1}.png'))
 (out/'validation.json').write_text(json.dumps(info,indent=2));print(json.dumps(info));browser.close()
