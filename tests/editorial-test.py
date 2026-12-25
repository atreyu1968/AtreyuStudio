import os,subprocess,tempfile,pathlib,zipfile,xml.etree.ElementTree as ET,json,re,shutil
root=pathlib.Path(__file__).resolve().parents[1]
for side in ['web','Atreyu/estudio']:
  with tempfile.TemporaryDirectory() as t:
    temp=pathlib.Path(t);site=temp/'site';shutil.copytree(root/'dist'/side,site);out=temp/'out';out.mkdir();data=temp/'data';data.mkdir()
    subprocess.run(['php',str(root/'tests/migration-test.php'),str(site),str(data),'1.6.7-cpanel' if side=='web' else '2.2.1-desktop'],check=True)
    subprocess.run(['php',str(root/'tests/editorial-test.php'),str(site),str(out),str(data)],check=True)
    for mode in ['kdp','final']:
      with zipfile.ZipFile(out/(mode+'.epub')) as z:
        assert z.testzip() is None
        assert z.infolist()[0].filename=='mimetype' and z.infolist()[0].compress_type==0
        opf=ET.fromstring(z.read('OEBPS/package.opf'));ns={'o':'http://www.idpf.org/2007/opf'}
        items=opf.findall('o:manifest/o:item',ns);files={i.attrib['href'] for i in items}
        assert all('OEBPS/'+f in z.namelist() for f in files)
        assert any(i.get('properties')=='cover-image' for i in items)==(mode=='final')
        assert len([n for n in z.namelist() if re.search(r'/section-\d+\.xhtml$',n)])==8
        for n in z.namelist():
          if n.endswith(('.xhtml','.opf','.ncx','.xml')):ET.fromstring(z.read(n))
    path=str(out/'interior.pdf');info=subprocess.check_output(['pdfinfo',path],text=True);fonts=subprocess.check_output(['pdffonts',path],text=True);text=subprocess.check_output(['pdftotext','-layout',path,'-'],text=True)
    report=json.loads((out/'report.json').read_text())
    pages=int(re.search(r'Pages:\s+(\d+)',info).group(1));assert pages==report['page_count'] and pages%2==0
    assert re.search(r'Page size:\s+432 x 648 pts',info),info
    assert len(fonts.splitlines())>2 and all(' yes ' in line for line in fonts.splitlines()[2:]),fonts
    assert 'relicario de ámbar' in text or 'relicario de\n' in text
    assert re.search(r'\w-\s*\n\s*\w',text), 'no observed hyphenation'
    print('PASS independent Poppler PDF check',side,pages,'pages, 6×9, embedded fonts, Spanish text and hyphenation')
    with zipfile.ZipFile(out/'converted.epub') as final, zipfile.ZipFile(out/'kdp.epub') as original:
        for name in original.namelist():
            if name!='OEBPS/package.opf': assert original.read(name)==final.read(name)
        assert final.read('OEBPS/images/cover.png')==(site/'assets/atreyu-logo.png').read_bytes()
        assert ET.fromstring(final.read('OEBPS/package.opf')).find('o:spine/o:itemref',ns).get('idref')=='cover'
    if shutil.which('mobitool'):
        (out/'readback').mkdir()
        subprocess.run(['mobitool','-e','-o',str(out/'readback'),str(out/'converted.azw3')],check=True)
        with zipfile.ZipFile(out/'readback'/'converted.epub') as z:
            pages=[z.read(n) for n in z.namelist() if n.endswith('.html')]
            assert len(pages)==14 and b''.join(pages).count('relicario de ámbar'.encode())==176
            assert len(ET.fromstring(z.read(next(n for n in z.namelist() if n.endswith('.ncx')))).findall('.//{*}navPoint'))==9
            assert (site/'assets/atreyu-logo.png').read_bytes() in [z.read(n) for n in z.namelist() if n.endswith('.png')]
    if os.getenv('TEST_CALIBRE'):
        subprocess.run(['ebook-convert',str(out/'converted.azw3'),str(out/'roundtrip.epub')],check=True)
        with zipfile.ZipFile(out/'roundtrip.epub') as z:
            assert b'relicario' in b''.join(z.read(n) for n in z.namelist() if n.endswith(('html','htm')))
