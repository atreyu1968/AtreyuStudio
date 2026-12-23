#!/usr/bin/env python3
"""Offline update for cPanel with shell access. Run from a maintenance window."""
from pathlib import Path
import argparse,zipfile,shutil,tempfile,hashlib,os,time
p=argparse.ArgumentParser();p.add_argument('package');p.add_argument('site');p.add_argument('backup_directory');p.add_argument('--apply',action='store_true');p.add_argument('--sha256',help='SHA-256 del ZIP obtenido separadamente desde GitHub Actions');a=p.parse_args()
site=Path(a.site).resolve();backup=Path(a.backup_directory).resolve()
if a.apply and not a.sha256:raise SystemExit('Para aplicar la actualización es obligatorio comprobar el SHA-256 publicado.')
if a.sha256:
    with open(a.package,'rb') as f:actual=hashlib.file_digest(f,'sha256').hexdigest()
    if actual.lower()!=a.sha256.lower():raise SystemExit('SHA-256 no coincide. No se modificará la instalación.')
if not (site/'config.php').is_file() or not (site/'api.php').is_file() or not (site/'storage').is_dir():raise SystemExit('No parece una instalación existente.')
if backup==site or site in backup.parents or backup in site.parents:raise SystemExit('La copia debe estar fuera de la raíz pública.')
with zipfile.ZipFile(a.package) as z:
    entries=z.infolist();names=[i.filename for i in entries if not i.is_dir()]
    if len(names)!=len(set(names)) or len(names)>20000 or sum(i.file_size for i in entries)>512*1024*1024 or any((i.external_attr>>16)&0o170000==0o120000 for i in entries):raise SystemExit('ZIP duplicado, demasiado grande o con enlaces simbólicos.')
    if any(n.startswith('/') or ':' in n or '..' in Path(n).parts or '\\' in n for n in names):raise SystemExit('ZIP con rutas no válidas.')
    files=[n for n in names if not n.startswith('storage/') and n not in ['.htaccess','.user.ini','web-library-location.php']]
    if not {'api.php','config.php','index.php','Creative.php'}.issubset(files):raise SystemExit('Paquete incompleto.')
    print('Archivos que se actualizarán:',len(files),'· storage, montaje Drive y credenciales preservados.')
    if not a.apply: print('Modo comprobación. Para ejecutar, añade --apply tras cerrar sesiones.');raise SystemExit(0)
    if (site/'ATREYU-BIBLIOTECA-EN-USO.txt').exists():raise SystemExit('Cierra la biblioteca compartida antes de actualizar.')
    backup.mkdir(parents=True,exist_ok=True);target=Path(tempfile.mkdtemp(prefix='atreyu-'+time.strftime('%Y%m%d-%H%M%S')+'-',dir=backup));os.chmod(target,0o700)
    shutil.copytree(site,target,dirs_exist_ok=True,symlinks=True);os.chmod(target,0o700)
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
        marker='# ATREYU CREATIVE 3.0 RC3'
        if marker not in old:ht.write_text(old+'\n'+marker+'\n<FilesMatch "^(Creative\\.php|LocalBenchmark\\.php|EditorialPreflight\\.php|benchmark-fixture\\.json|prompts\\.json|library\\.php|EditorialFiles\\.php|SharedLibrary\\.php|SharedGuard\\.php|WebLibraryExport\\.php|web-library-location\\.php|\\.atreyu-write\\.lock|\\.creative\\.lock)$">\nRequire all denied\n</FilesMatch>\n',encoding='utf-8')
    except Exception:
        for n in reversed(applied):
            original=target/n
            if original.exists():shutil.copy2(original,site/n)
            else:(site/n).unlink(missing_ok=True)
        if (target/'.htaccess').exists():shutil.copy2(target/'.htaccess',site/'.htaccess')
        else:(site/'.htaccess').unlink(missing_ok=True)
        raise
    print('Actualización aplicada. Copia:',target)
