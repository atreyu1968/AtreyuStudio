"""Real offline update: fake site and package, no actual production data."""
import tempfile, pathlib, zipfile, subprocess, hashlib, sys
root=pathlib.Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as t:
    temp=pathlib.Path(t);site=temp/'site';site.mkdir();(site/'storage').mkdir()
    (site/'storage/database.json').write_text('{"private":"fictional"}')
    (site/'config.php').write_text('old config');(site/'api.php').write_text('old api')
    (site/'.htaccess').write_text('# custom directive');(site/'web-library-location.php').write_text('local profile')
    pkg=temp/'update.zip'
    with zipfile.ZipFile(pkg,'w') as z:
        for name,text in {'config.php':'new config','api.php':'new api','index.php':'index','Creative.php':'code','storage/database.json':'must not replace','web-library-location.php':'must not replace'}.items():z.writestr(name,text)
    digest=hashlib.sha256(pkg.read_bytes()).hexdigest()
    base=[sys.executable,str(root/'scripts/update-web.py'),str(pkg),str(site),str(temp/'backups')]
    def run(*a,ok=True):
        p=subprocess.run(base+list(a),capture_output=True,text=True);assert (p.returncode==0)==ok,(p.stdout,p.stderr);return p
    run('--apply',ok=False);run('--apply','--sha256','0'*64,ok=False)
    assert (site/'api.php').read_text()=='old api'
    run('--sha256',digest)
    assert (site/'api.php').read_text()=='old api'
    run('--apply','--sha256',digest)
    assert (site/'api.php').read_text()=='new api'
    assert (site/'storage/database.json').read_text()=='{"private":"fictional"}'
    assert (site/'web-library-location.php').read_text()=='local profile'
    assert '# custom directive' in (site/'.htaccess').read_text()
    backups=list((temp/'backups').iterdir());assert len(backups)==1 and (backups[0]/'api.php').read_text()=='old api'
    with zipfile.ZipFile(pkg,'a') as z:z.writestr('../outside','no')
    run('--sha256',hashlib.sha256(pkg.read_bytes()).hexdigest(),ok=False)
    assert not (temp/'outside').exists()
    print('PASS: update hash, dry-run, backup, preservation of data/config, traversal rejection.')
