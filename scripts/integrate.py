#!/usr/bin/env python3
"""Integrate additive module into an existing recovered distribution, not a live site."""
from pathlib import Path
import shutil,sys
ROOT=Path(__file__).resolve().parents[1]
def patch(root,desktop):
    root=Path(root)
    def replace(name,old,new):
        f=root/name;s=f.read_text(encoding='utf-8-sig')
        assert old in s, f'{name}: anchor not found: {old[:80]}'
        f.write_text(s.replace(old,new,1),encoding='utf-8')
    for name in ['Creative.php','creative-core.js','creative-ui.js','creative.css','prompts.json']:
        shutil.copyfile(ROOT/'creative'/name,root/name)
    replace('api.php','    require_auth();','    require_auth();\n    require_once __DIR__."/Creative.php";\n    creative_dispatch($action);')
    # The first eligible require_auth is the standalone request-wide gate.
    replace('config.php',"const APP_VERSION = '"+('2.2.0-desktop' if desktop else '1.6.7-cpanel')+"';","const APP_VERSION = '"+('3.0.0-rc4-desktop' if desktop else '3.0.0-rc4-cpanel')+"';")
    # Serialize database-changing requests across sessions using the same lock.
    # No lock on status/asset requests to avoid lock contention.
    replace('api.php','    require_once __DIR__."/Creative.php";','    if ($_SERVER["REQUEST_METHOD"] === "POST") {\n        $writer = fopen(LIBRARY_BASE."/.atreyu-write.lock", "c");\n        if (!$writer || !flock($writer, LOCK_EX)) throw new RuntimeException("Biblioteca ocupada.");\n        register_shutdown_function(static function() use ($writer) { flock($writer, LOCK_UN); fclose($writer); });\n    }\n    require_once __DIR__."/Creative.php";')
    replace('index.php','</head>','<link rel="stylesheet" href="creative.css?v=3.0.0-rc4"></head>')
    replace('index.php','<nav class="tabs">','<nav class="tabs"><button type="button" data-tab="creative" title="Estudio creativo"><span>Estudio creativo</span></button>')
    replace('index.php','<section class="tab-panel active"',(ROOT/'creative/creative-panel.html').read_text()+'\n<section class="tab-panel active"')
    replace('index.php','</body>','<script src="creative-core.js?v=3.0.0-rc4"></script><script src="creative-ui.js?v=3.0.0-rc4"></script></body>')
    if desktop:
        replace('router.php','desktop\\.(?:js|css)','desktop\\.(?:js|css)|creative(?:-core|-ui)?\\.(?:js|css)')
    else:
        f=root/'.htaccess';f.write_text(f.read_text()+'\n<FilesMatch "^(Creative\\.php|prompts\\.json|\\.atreyu-write\\.lock|\\.creative\\.lock)$">\nRequire all denied\n</FilesMatch>\n')
        replace('index.php','cPanel Edition · v1.6.5','cPanel Edition · 3.0 RC4')
if __name__=='__main__':
    patch(sys.argv[1],sys.argv[2]=='desktop')
