<?php
declare(strict_types=1);
// Exercise actual old catalogue shape and preservation with current app, per platform.
$root=realpath($argv[1]);$data=$argv[2];$oldVersion=$argv[3];putenv('ATREYU_DIR='.$data);
require $root.'/config.php';
ensure_storage();
$legacy=initial_database();
$legacy['meta']=['version'=>$oldVersion,'created_at'=>'2024-01-01T00:00:00Z'];
unset($legacy['creative_projects'],$legacy['print_publications']);
$legacy['authors']=[['id'=>'aut_test','name'=>'Autor ficticio','biography'=>'Biografía previa']];
$legacy['projects']=[['id'=>'p_test','title'=>'Obra ficticia','source_file'=>'storage/manuscripts/p_test.md']];
$legacy['builds']=[['id'=>'b_test','project_id'=>'p_test','path'=>'storage/epubs/b_test.epub']];
$legacy['admin']=['username'=>'test-local','password_hash'=>'fixture-not-real'];
file_put_contents(STORAGE_DIR.'/manuscripts/p_test.md','# Manuscrito ficticio');
file_put_contents(STORAGE_DIR.'/epubs/b_test.epub','fixture-not-an-epub');
$raw=json_encode($legacy,JSON_UNESCAPED_UNICODE);file_put_contents(DATA_FILE,$raw);
$db=load_db();
function expect($v,$msg){if(!$v)throw new RuntimeException($msg);echo "PASS $msg\n";}
expect($db['creative_projects']===[]&&$db['meta']['creative_schema']===3,'creative migration schema');
expect($db['authors'][0]['biographies']['es']==='Biografía previa'&&$db['projects'][0]['title']==='Obra ficticia'&&$db['builds'][0]['id']==='b_test','legacy catalogue preserved');
expect(file_get_contents(STORAGE_DIR.'/manuscripts/p_test.md')==='# Manuscrito ficticio'&&file_get_contents(STORAGE_DIR.'/epubs/b_test.epub')==='fixture-not-an-epub','legacy files untouched');
expect($db['admin']===$legacy['admin'],'credentials preserved locally');
$backup=STORAGE_DIR.'/backups/migrations/'.hash('sha256',$raw).'.json';
expect(is_file($backup)&&file_get_contents($backup)===$raw,'exact previous catalogue snapshot');
$before=file_get_contents(DATA_FILE);load_db();expect(file_get_contents(DATA_FILE)===$before&&count(glob(STORAGE_DIR.'/backups/migrations/*.json'))===1,'migration idempotent');
