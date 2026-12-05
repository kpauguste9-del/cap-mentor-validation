"""Exporte la capture navigateur silencieuse en MP4 H.264 1080p.
Usage : python3 scripts/export-demo.py /chemin/ffmpeg
"""
import json, subprocess, sys
from pathlib import Path
root=Path(__file__).resolve().parents[1];out=root/'output/demo';ffmpeg=sys.argv[1]
chapters=json.loads((out/'chapitres.json').read_text())
cut_start=next(c['seconds'] for c in chapters if c['title']=='Du modèle au PDF')+7
cut_end=next(c['seconds'] for c in chapters if c['title']=='Le résultat : un PDF utilisable')-5
cut_end=max(cut_start,cut_end)
removed=cut_end-cut_start
for c in chapters:
    if c['seconds']>=cut_end: c['seconds']-=removed
(out/'chapitres-montage.json').write_text(json.dumps(chapters,ensure_ascii=False,indent=2))
metadata=[';FFMETADATA1','title=Cap Mentor — Démonstration','comment=Capture réelle sur base temporaire. Recherche EEF extractive, sans génération externe. Sans piste audio. Temps d’attente de compilation raccourci.']
for i,chapter in enumerate(chapters):
    if i+1<len(chapters):
        metadata += ['[CHAPTER]','TIMEBASE=1/1000',f'START={int(chapter["seconds"]*1000)}',f'END={int(chapters[i+1]["seconds"]*1000)}','title='+chapter['title']]
(out/'chapitres.ffmetadata').write_text('\n'.join(metadata)+'\n')
subprocess.run([ffmpeg,'-y','-i',str(out/'capture.webm'),'-i',str(out/'chapitres.ffmetadata'),'-map_metadata','1','-map_chapters','1','-an','-filter_complex',f'[0:v]split[a][b];[a]trim=end={cut_start},setpts=PTS-STARTPTS[x];[b]trim=start={cut_end},setpts=PTS-STARTPTS[y];[x][y]concat=n=2:v=1:a=0,scale=1920:1080:flags=lanczos,setsar=1[v]','-map','[v]','-r','24','-c:v','libx264','-preset','ultrafast','-crf','20','-pix_fmt','yuv420p','-movflags','+faststart',str(out/'Cap-Mentor-Demo.mp4')],check=True)
subprocess.run([ffmpeg,'-v','error','-i',str(out/'Cap-Mentor-Demo.mp4'),'-f','null','-'],check=True)
print('MP4 exporté et décodé sans erreur.',flush=True)
