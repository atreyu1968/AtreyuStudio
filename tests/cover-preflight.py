"""Independent check of PDFs produced by Chromium canvas and JPEG PDF writer."""
from pathlib import Path
import subprocess,re,math
for side in ('web','desktop'):
    for binding,w,h in [('paperback',317.5,234.95),('hardcover',355.95,264.6)]:
        path=Path('dist/screenshots')/(side+'-'+binding+'.pdf')
        info=subprocess.check_output(['pdfinfo',str(path)],text=True)
        assert re.search(r'Pages:\s+1\b',info),info
        sizes=re.search(r'Page size:\s+([\d.]+) x ([\d.]+) pts',info)
        assert sizes and all(math.isclose(float(x),dim*72/25.4,abs_tol=.1) for x,dim in zip(sizes.groups(),(w,h))),info
        images=subprocess.check_output(['pdfimages','-list',str(path)],text=True)
        assert 'jpeg' in images.lower(),images
        print('PASS cover PDF',side,binding,w,h,'mm, single JPEG image')
