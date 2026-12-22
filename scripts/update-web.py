#!/usr/bin/env python3
"""Offline update for cPanel with shell access. Run from a maintenance window."""
from pathlib import Path
import argparse,zipfile,shutil,tempfile,hashlib,os,time
p=argparse.ArgumentParser();p.add_argument('package');p.add_argument('site');p.add_argument('backup_directory');p.add_argument('--apply',action='store_true');a=p.parse_args()
site=Path(a.site).resolve();backup=Path(a.backup_directory).resolve()
if not (site/'config.php').is_file() or not (site/'api.php').is_file() or not (site/'storage').is_dir():raise SystemExit('No parece una instalación existente.')
if backup==site or site in backup.parents:raise SystemExit('La copia debe estar fuera de la raíz pública.')
with zipfile.ZipFile(a.package) as z:
    names=[i.filename for i in z.infolist() if not i.is_dir()]
    if any(n.startswith('/') or '..' in Path(n).parts or '\\' in n for n in names):raise SystemExit('ZIP con rutas no válidas.')
    files=[n for n in names if not n.startswith('storage/') and n not in ['.htaccess','.user.ini','web-library-location.php']]
    if not {'api.php','config.php','index.php','Creative.php'}.issubset(files):raise SystemExit('Paquete incompleto.')
    print('Archivos que se actualizarán:',len(files),'· storage, montaje Drive y credenciales preservados.')
    if not a.apply: print('Modo comprobación. Para ejecutar, añade --apply tras cerrar sesiones.');raise SystemExit(0)
    if (site/'ATREYU-BIBLIOTECA-EN-USO.txt').exists():raise SystemExit('Cierra la biblioteca compartida antes de actualizar.')
    backup.mkdir(parents=True,exist_ok=True);target=backup/('atreyu-'+time.strftime('%Y%m%d-%H%M%S'))
    shutil.copytree(site,target)
    applied=[]
    try:
        for n in files:
            path=site/n
            if site not in path.resolve().parents:raise RuntimeError('Ruta fuera del sitio')
            path.parent.mkdir(parents=True,exist_ok=True)
            data=z.read(n);fd,tmp=tempfile.mkstemp(dir=path.parent,prefix='.atreyu-update-')
            try:
                with os.fdopen(fd,'wb') as out:out.write(data)
                os.chmod(tmp,path.stat().st_mode&0o777 if path.exists() else 0o644)
                os.replace(tmp,path);applied.append(n)
            finally:
                if os.path.exists(tmp):os.unlink(tmp)
        # Preserve administrator custom directives. Add minimal access protection if not present.
        ht=site/'.htaccess';old=ht.read_text(encoding='utf-8') if ht.exists() else ''
        marker='# ATREYU CREATIVE 3.0 RC1'
        if marker not in old:ht.write_text(old+'\n'+marker+'\n<FilesMatch "^(Creative\\.php|prompts\\.json|library\\.php|EditorialFiles\\.php|SharedLibrary\\.php|WebLibraryExport\\.php|web-library-location\\.php|\\.atreyu-write\\.lock|\\.creative\\.lock)$">\nRequire all denied\n</FilesMatch>\n',encoding='utf-8')
    except Exception:
        for n in reversed(applied):
            original=target/n
            if original.exists():shutil.copy2(original,site/n)
            else:(site/n).unlink(missing_ok=True)
        if (target/'.htaccess').exists():shutil.copy2(target/'.htaccess',site/'.htaccess')
        raise
    print('Actualización aplicada. Copia:',target)
