"""Prépare les caches LuaLaTeX de confiance, isolés puis copiés pour chaque compilation."""
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
cache = root / 'storage/app/private/latex-font-cache'
cache.mkdir(parents=True, exist_ok=True)
source = r'''\documentclass{article}
\usepackage{ProfCollege}
\begin{document}
\RepresenterEntier{2517}
\end{document}
'''
with tempfile.TemporaryDirectory(prefix='cap-latex-fonts-') as folder:
    work = Path(folder)
    (work/'main.tex').write_text(source)
    sandbox = ['/usr/bin/bwrap','--ro-bind','/usr','/usr','--symlink','usr/bin','/bin',
        '--symlink','usr/lib','/lib','--symlink','usr/lib64','/lib64','--ro-bind','/etc','/etc',
        '--ro-bind-try','/var/lib/texmf','/var/lib/texmf','--proc','/proc','--dev','/dev',
        '--tmpfs','/tmp','--bind',str(cache),'/font-cache','--bind',str(work),'/work',
        '--chdir','/work','--unshare-all','--die-with-parent','--new-session','--clearenv',
        '--setenv','PATH','/usr/bin','--setenv','HOME','/tmp','--setenv','TERM','dumb',
        '--setenv','TEXMFVAR','/font-cache','--setenv','TEXMFCACHE','/font-cache',
        '--setenv','openin_any','r','--setenv','openout_any','p']
    subprocess.run(sandbox+['/usr/bin/luaotfload-tool','--update','--quiet'],check=True,timeout=180)
    subprocess.run(sandbox+['/usr/bin/lualatex','-no-shell-escape','-interaction=nonstopmode',
        '-halt-on-error','main.tex'],check=True,timeout=90,stdout=subprocess.DEVNULL)
    output = root/'output/pdf/profcollege'
    output.mkdir(parents=True,exist_ok=True)
    (output/'representer-entier-2517.tex').write_text(source)
    (output/'representer-entier-2517.pdf').write_bytes((work/'main.pdf').read_bytes())
print('Caches LuaLaTeX préparés ; exemple ProfCollege compilé.')
