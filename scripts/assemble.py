#!/usr/bin/env python3
from pathlib import Path
import shutil,zipfile,io,hashlib,sys
ROOT=Path(__file__).resolve().parents[1]
OUT=Path(sys.argv[1]).resolve() if len(sys.argv)>1 else ROOT/'dist'
OUT.mkdir(parents=True,exist_ok=True)
asset_dir=ROOT/'assets-pack';data=b''.join(f.read_bytes() for f in sorted(asset_dir.glob('part-*')))
assert hashlib.sha256(data).hexdigest()==(asset_dir/'SHA256').read_text().strip(),'Assets corruptos'
for name,source in [('web',ROOT/'web'),('desktop',ROOT/'desktop'/'estudio')]:
    target=OUT/name if name=='web' else OUT/'Atreyu'/'estudio'
    shutil.copytree(source,target,dirs_exist_ok=True)
    with zipfile.ZipFile(io.BytesIO(data)) as z:z.extractall(target)
    for f in ['Kf8.php','KindleExport.php','Creative.php','SharedGuard.php','EditorialPreflight.php','LocalBenchmark.php','benchmark-fixture.json','creative-core.js','creative-ui.js','print-tools.js','creative.css','prompts.json']:shutil.copyfile(ROOT/'creative'/f,target/f)
    page=target/'index.php';s=page.read_text(encoding='utf-8');start=s.index('<section id="tab-creative"');end=s.index('</section>',start)+10;page.write_text(s[:start]+(ROOT/'creative'/'creative-panel.html').read_text(encoding='utf-8')+s[end:],encoding='utf-8')
    app=target/'app.js'
    js=app.read_text(encoding='utf-8')
    for label in ('Descargar EPUB','Descargar'):
        anchor='>'+label+'</a><button class="secondary"'
        assert anchor in js
        js=js.replace(anchor,'>'+label+'</a>${kindleButton(b)}<button class="secondary"',1)
    app.write_text(js+'\n'+(ROOT/'creative/kindle.js').read_text(encoding='utf-8'),encoding='utf-8')
    import re
    page.write_text(re.sub(r'app\.js\?v=[^"]+', 'app.js?v=3.0-exports2',page.read_text(encoding='utf-8')),encoding='utf-8')
    if name=='web':
        (target/'storage').mkdir(exist_ok=True)
        (target/'storage'/'.htaccess').write_text('Require all denied\n')
        (target/'storage'/'index.html').write_text('')
shutil.copytree(ROOT/'desktop'/'fuentes',OUT/'Atreyu'/'fuentes',dirs_exist_ok=True)
shutil.copyfile(ROOT/'desktop'/'Atreyu.exe.config',OUT/'Atreyu'/'Atreyu.exe.config')
print('Source trees assembled:',OUT)
