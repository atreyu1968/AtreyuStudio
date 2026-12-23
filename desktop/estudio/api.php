<?php
declare(strict_types=1);

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (PHP_VERSION_ID >= 70300) {
    session_set_cookie_params(['httponly'=>true,'secure'=>$isHttps,'samesite'=>'Strict','path'=>'/']);
} else {
    session_set_cookie_params(0, '/', '', $isHttps, true);
}
session_start();
require_once __DIR__.'/config.php';
require_once __DIR__.'/MarkdownBook.php';
require_once __DIR__.'/EpubBuilder.php';
require_once __DIR__.'/PrintInteriorBuilder.php';
require_once __DIR__.'/PrintPublications.php';

$action=$_GET['action'] ?? $_POST['action'] ?? '';
$localAccess=defined('ATREYU_TRUSTED_DESKTOP')&&ATREYU_TRUSTED_DESKTOP===true;
if($localAccess && empty($_SESSION['authenticated'])){
    session_regenerate_id(true);
    $_SESSION['authenticated']=true;
    $_SESSION['username']=trim((string)getenv('ATREYU_WINDOWS_USER'))?:'usuario local';
    csrf_token();
}

try {
    // Lecturas pueden activar migraciones: serializar también bootstrap/status y exportación.
    $writer = fopen(LIBRARY_BASE."/.atreyu-write.lock", "c");
    if (!$writer || !flock($writer, LOCK_EX)) throw new RuntimeException("Biblioteca ocupada.");
    register_shutdown_function(static function() use ($writer) { flock($writer, LOCK_UN); fclose($writer); });
    foreach(['id','project_id','build_id'] as $key)if(isset($_POST[$key])&&!preg_match('/^[a-zA-Z0-9_-]{0,96}$/D',(string)$_POST[$key]))throw new RuntimeException('Identificador no válido.');
    if($action==='status') {
        $db=load_db();
        json_response(['ok'=>true,'setup'=>$localAccess||!empty($db['admin']),'local_access'=>$localAccess,'authenticated'=>!empty($_SESSION['authenticated']),'version'=>APP_VERSION]);
    }
    if($localAccess&&in_array($action,['setup','login'],true))json_response(['ok'=>true,'csrf'=>csrf_token()]);
    if($action==='setup') {
        $db=load_db(); if(!empty($db['admin'])) json_response(['ok'=>false,'error'=>'La aplicación ya está configurada.'],409);
        $user=trim((string)($_POST['username']??'')); $pass=(string)($_POST['password']??'');
        if((function_exists('mb_strlen') ? mb_strlen($user,'UTF-8') : strlen($user))<3 || strlen($pass)<10) json_response(['ok'=>false,'error'=>'El usuario debe tener al menos 3 caracteres y la contraseña al menos 10.'],422);
        $db['admin']=['username'=>$user,'password_hash'=>password_hash($pass,PASSWORD_DEFAULT),'created_at'=>gmdate('c')]; save_db($db);
        session_regenerate_id(true); $_SESSION['authenticated']=true; $_SESSION['username']=$user; csrf_token();
        json_response(['ok'=>true,'csrf'=>$_SESSION['csrf']]);
    }
    if($action==='login') {
        $db=load_db(); $u=trim((string)($_POST['username']??'')); $p=(string)($_POST['password']??'');
        if(empty($db['admin'])||!hash_equals((string)$db['admin']['username'],$u)||!password_verify($p,(string)$db['admin']['password_hash'])) json_response(['ok'=>false,'error'=>'Usuario o contraseña incorrectos.'],401);
        session_regenerate_id(true); $_SESSION['authenticated']=true; $_SESSION['username']=$u; $csrf=csrf_token(); json_response(['ok'=>true,'csrf'=>$csrf]);
    }
    if($action==='logout') { require_auth(); check_csrf(); session_destroy(); json_response(['ok'=>true]); }

    require_auth();
    require_once __DIR__."/Creative.php";
    creative_dispatch($action);
    require_once __DIR__.'/library.php';
    desktop_actions($action);

    if($action==='bootstrap') {
        $db=load_db();
        $publishers=$db['publishers'];
        foreach($publishers as &$p){
            $p['logo_url']=$p['logo']?('api.php?action=publisher_logo&id='.rawurlencode($p['id'])):'';
            $p['white_logo_url']=!empty($p['white_logo'])?('api.php?action=publisher_white_logo&id='.rawurlencode($p['id'])):'';
        } unset($p);
        $authors=$db['authors'];
        foreach($authors as &$a){
            $photoPath=!empty($a['photo'])?(LIBRARY_BASE.'/'.ltrim((string)$a['photo'],'/')):'';
            $a['photo_exists']=$photoPath!=='' && is_file($photoPath);
            $a['photo_url']=$a['photo_exists']?('api.php?action=author_photo&id='.rawurlencode($a['id']).'&v='.rawurlencode((string)($a['photo_updated_at']??$a['updated_at']??''))):'';
        } unset($a);
        json_response(['ok'=>true,'csrf'=>csrf_token(),'languages'=>app_languages(),'publishers'=>$publishers,'authors'=>$authors,'series'=>$db['series'],'projects'=>$db['projects'],'drafts'=>$db['drafts']??[],'builds'=>$db['builds'],'print_editions'=>$db['print_editions']??[],'print_packages'=>$db['print_packages']??[],'print_publications'=>print_pub_catalog($db),'settings'=>$db['settings'],'diagnostics'=>[
            'php'=>PHP_VERSION,'json'=>true,'file_uploads'=>(bool)ini_get('file_uploads'),'upload_max_filesize'=>ini_get('upload_max_filesize'),'post_max_size'=>ini_get('post_max_size'),'writable'=>is_writable(STORAGE_DIR),'library_path'=>LIBRARY_BASE,'shared'=>getenv('ATREYU_SHARED')==='1'
        ]]);
    }
    if($action==='publisher_logo') {
        $db=load_db(); $p=find_record($db['publishers'],(string)($_GET['id']??'')); if(!$p||empty($p['logo'])){http_response_code(404);exit;}
        $path=(substr($p['logo'],0,7)==='assets/')?__DIR__.'/'.$p['logo']:LIBRARY_BASE.'/'.ltrim($p['logo'],'/');
        if(!is_file($path)){http_response_code(404);exit;} $info=@getimagesize($path); header('Content-Type: '.($info['mime']??'application/octet-stream')); header('Cache-Control: private, max-age=300'); readfile($path); exit;
    }
    if($action==='publisher_white_logo' || $action==='download_publisher_white_logo') {
        $db=load_db(); $p=find_record($db['publishers'],(string)($_GET['id']??'')); if(!$p||empty($p['white_logo'])){http_response_code(404);exit;}
        $path=(substr((string)$p['white_logo'],0,7)==='assets/')?__DIR__.'/'.$p['white_logo']:LIBRARY_BASE.'/'.ltrim((string)$p['white_logo'],'/');
        if(!is_file($path)){http_response_code(404);exit;} $info=@getimagesize($path);
        header('Content-Type: '.($info['mime']??'application/octet-stream')); header('Cache-Control: private, max-age=300');
        if($action==='download_publisher_white_logo') header('Content-Disposition: attachment; filename*=UTF-8\'\''.rawurlencode(clean_filename($p['name'].' - sello blanco.'.pathinfo($path,PATHINFO_EXTENSION))));
        readfile($path); exit;
    }
    if($action==='author_photo' || $action==='download_author_photo') {
        $db=load_db(); $a=find_record($db['authors'],(string)($_GET['id']??'')); if(!$a||empty($a['photo'])){http_response_code(404);exit;}
        $path=LIBRARY_BASE.'/'.ltrim((string)$a['photo'],'/'); if(!is_file($path)){http_response_code(404);exit;} $info=@getimagesize($path);
        header('Content-Type: '.($info['mime']??'application/octet-stream')); header('Cache-Control: private, max-age=300');
        if($action==='download_author_photo') header('Content-Disposition: attachment; filename*=UTF-8\'\''.rawurlencode(clean_filename($a['name'].' - foto autor.'.pathinfo($path,PATHINFO_EXTENSION))));
        readfile($path); exit;
    }
    if($action==='save_publisher') {
        check_csrf(); $db=load_db();
        $id=trim((string)($_POST['id']??'')); $existing=$id?find_record($db['publishers'],$id):null; if(!$id)$id=uid('pub');
        $name=trim((string)($_POST['name']??'')); $holder=trim((string)($_POST['copyright_holder']??''));
        $languages=json_decode((string)($_POST['languages']??'[]'),true); if(!is_array($languages))$languages=[]; $languages=array_values(array_intersect(array_keys(app_languages()),$languages));
        if($name===''||$holder===''||!$languages) json_response(['ok'=>false,'error'=>'Nombre, titular de derechos y al menos un idioma son obligatorios.'],422);
        $texts=json_decode((string)($_POST['texts']??'{}'),true); if(!is_array($texts))$texts=[];
        $logo=$existing['logo']??''; $whiteLogo=$existing['white_logo']??'';
        if(!empty($_FILES['logo']['tmp_name'])) {
            if($_FILES['logo']['size']>MAX_IMAGE_BYTES) json_response(['ok'=>false,'error'=>'El logotipo supera el tamaño máximo.'],422);
            $info=@getimagesize($_FILES['logo']['tmp_name']); $mime=$info['mime']??''; $ext=$mime==='image/jpeg'?'jpg':($mime==='image/png'?'png':($mime==='image/webp'?'webp':'')); if(!$ext)json_response(['ok'=>false,'error'=>'Logo no válido. Use PNG, JPG o WEBP.'],422);
            $rel='storage/publishers/'.slugify($name).'-'.substr($id,-6).'.'.$ext; $abs=LIBRARY_BASE.'/'.$rel; if(!move_uploaded_file($_FILES['logo']['tmp_name'],$abs))throw new RuntimeException('No se pudo guardar el logotipo.'); @chmod($abs,0640); $logo=$rel;
        }
        if(!empty($_FILES['white_logo']['tmp_name'])) {
            if($_FILES['white_logo']['size']>MAX_IMAGE_BYTES) json_response(['ok'=>false,'error'=>'El sello blanco supera el tamaño máximo.'],422);
            $info=@getimagesize($_FILES['white_logo']['tmp_name']); $mime=$info['mime']??''; $ext=$mime==='image/jpeg'?'jpg':($mime==='image/png'?'png':($mime==='image/webp'?'webp':''));
            if(!$ext)json_response(['ok'=>false,'error'=>'Sello blanco no válido. Use PNG, JPG o WEBP.'],422);
            $rel='storage/publishers/'.slugify($name).'-white-'.substr($id,-6).'.'.$ext; $abs=LIBRARY_BASE.'/'.$rel;
            if(!move_uploaded_file($_FILES['white_logo']['tmp_name'],$abs))throw new RuntimeException('No se pudo guardar el sello blanco.'); @chmod($abs,0640); $whiteLogo=$rel;
        }
        $record=['id'=>$id,'name'=>$name,'copyright_holder'=>$holder,'logo'=>$logo,'white_logo'=>$whiteLogo,'languages'=>$languages,'texts'=>$texts,'created_at'=>$existing['created_at']??gmdate('c'),'updated_at'=>gmdate('c')];
        $found=false; foreach($db['publishers'] as $k=>$p) if($p['id']===$id){$db['publishers'][$k]=$record;$found=true;break;} if(!$found)$db['publishers'][]=$record; save_db($db); json_response(['ok'=>true,'publisher'=>$record]);
    }
    if($action==='delete_publisher') {
        check_csrf(); $db=load_db(); $id=(string)($_POST['id']??''); if($id==='pub_atreyu')json_response(['ok'=>false,'error'=>'La editorial inicial puede editarse, pero no eliminarse.'],422);
        foreach($db['projects'] as $pr) if(($pr['publisher_id']??'')===$id)json_response(['ok'=>false,'error'=>'No se puede eliminar: está usada por proyectos.'],409);
        $db['publishers']=array_values(array_filter($db['publishers'],function($p) use ($id){ return $p['id']!==$id; })); save_db($db); json_response(['ok'=>true]);
    }
    if($action==='save_author') {
        check_csrf(); $db=load_db(); $id=trim((string)($_POST['id']??'')); $existing=$id?find_record($db['authors'],$id):null; if(!$id)$id=uid('auth');
        $name=trim((string)($_POST['name']??'')); $website=safe_url($_POST['website']??''); if($name==='')json_response(['ok'=>false,'error'=>'El seudónimo/nombre de autor es obligatorio.'],422);
        $biographies=json_decode((string)($_POST['biographies']??'{}'),true); if(!is_array($biographies))$biographies=[];
        $cleanBios=[]; foreach(array_keys(app_languages()) as $lang){$bio=trim((string)($biographies[$lang]??'')); if($bio!=='')$cleanBios[$lang]=mb_substr_safe($bio,0,1600);}
        $photo=$existing['photo']??'';
        $photoUpdatedAt=$existing['photo_updated_at']??($existing['updated_at']??null);
        $upload=$_FILES['photo']??null;
        if(is_array($upload)) {
            $uploadError=(int)($upload['error']??UPLOAD_ERR_NO_FILE);
            if($uploadError!==UPLOAD_ERR_NO_FILE && $uploadError!==UPLOAD_ERR_OK) {
                $limit=(string)ini_get('upload_max_filesize');
                $messages=[
                    UPLOAD_ERR_INI_SIZE=>'La imagen supera el límite de subida configurado en PHP ('.$limit.').',
                    UPLOAD_ERR_FORM_SIZE=>'La imagen supera el tamaño permitido por el formulario.',
                    UPLOAD_ERR_PARTIAL=>'La imagen solo se recibió parcialmente. Vuelva a intentarlo.',
                    UPLOAD_ERR_NO_TMP_DIR=>'El servidor no dispone de directorio temporal para subidas.',
                    UPLOAD_ERR_CANT_WRITE=>'El servidor no pudo escribir la imagen en disco.',
                    UPLOAD_ERR_EXTENSION=>'Una extensión de PHP bloqueó la subida de la imagen.'
                ];
                json_response(['ok'=>false,'error'=>$messages[$uploadError]??('Error de subida de imagen (código '.$uploadError.').')],422);
            }
            if($uploadError===UPLOAD_ERR_OK) {
                if((int)($upload['size']??0)<=0) json_response(['ok'=>false,'error'=>'La imagen recibida está vacía.'],422);
                if((int)$upload['size']>MAX_IMAGE_BYTES) json_response(['ok'=>false,'error'=>'La imagen del autor supera el tamaño máximo de 20 MB.'],422);
                $tmp=(string)($upload['tmp_name']??'');
                if($tmp==='' || !is_uploaded_file($tmp)) json_response(['ok'=>false,'error'=>'La imagen no llegó correctamente al servidor.'],422);
                $info=@getimagesize($tmp); $mime=$info['mime']??''; $ext=$mime==='image/jpeg'?'jpg':($mime==='image/png'?'png':($mime==='image/webp'?'webp':''));
                if(!$ext)json_response(['ok'=>false,'error'=>'Imagen de autor no válida. Use JPG, PNG o WEBP.'],422);
                $photoDir=STORAGE_DIR.'/author-photos';
                if(!is_dir($photoDir) && !mkdir($photoDir,0750,true) && !is_dir($photoDir)) throw new RuntimeException('No se pudo crear la carpeta de imágenes de autor.');
                if(!is_writable($photoDir)) throw new RuntimeException('La carpeta storage/author-photos no tiene permisos de escritura.');
                $rel='storage/author-photos/'.$id.'.'.$ext; $abs=LIBRARY_BASE.'/'.$rel;
                $oldAbs=$photo?(LIBRARY_BASE.'/'.ltrim((string)$photo,'/')):'';
                if(!move_uploaded_file($tmp,$abs)) throw new RuntimeException('No se pudo guardar la imagen del autor en el servidor.');
                @chmod($abs,0640);
                if($oldAbs!=='' && $oldAbs!==$abs && is_file($oldAbs) && strpos(realpath(dirname($oldAbs))?:'', realpath($photoDir)?:'__never__')===0) @unlink($oldAbs);
                $photo=$rel; $photoUpdatedAt=gmdate('c');
            }
        }
        $r=['id'=>$id,'name'=>$name,'website'=>$website,'photo'=>$photo,'photo_updated_at'=>$photoUpdatedAt,'biographies'=>$cleanBios,'created_at'=>$existing['created_at']??gmdate('c'),'updated_at'=>gmdate('c')];
        $found=false; foreach($db['authors'] as $k=>$a)if($a['id']===$id){$db['authors'][$k]=$r;$found=true;break;} if(!$found)$db['authors'][]=$r; save_db($db); json_response(['ok'=>true,'author'=>$r]);
    }
    if($action==='remove_author_photo') {
        check_csrf(); $db=load_db(); $id=(string)($_POST['id']??'');
        $found=false;
        foreach($db['authors'] as $k=>$a) {
            if(($a['id']??'')!==$id) continue;
            $found=true; $rel=(string)($a['photo']??'');
            if($rel!=='') {
                $abs=LIBRARY_BASE.'/'.ltrim($rel,'/');
                $allowed=realpath(STORAGE_DIR.'/author-photos'); $parent=realpath(dirname($abs));
                if($allowed && $parent && strpos($parent,$allowed)===0 && is_file($abs)) @unlink($abs);
            }
            $db['authors'][$k]['photo']='';
            $db['authors'][$k]['photo_updated_at']=gmdate('c');
            $db['authors'][$k]['updated_at']=gmdate('c');
            break;
        }
        if(!$found) json_response(['ok'=>false,'error'=>'Autor no encontrado.'],404);
        save_db($db); json_response(['ok'=>true]);
    }
    if($action==='delete_author') {
        check_csrf(); $db=load_db(); $id=(string)($_POST['id']??''); foreach($db['series'] as $s)if(($s['author_id']??'')===$id)json_response(['ok'=>false,'error'=>'El autor tiene series asociadas.'],409); foreach($db['projects'] as $p)if(($p['author_id']??'')===$id)json_response(['ok'=>false,'error'=>'El autor tiene proyectos asociados.'],409); $db['authors']=array_values(array_filter($db['authors'],function($a) use ($id){ return $a['id']!==$id; }));save_db($db);json_response(['ok'=>true]);
    }
    if($action==='save_series') {
        check_csrf();$db=load_db();$id=trim((string)($_POST['id']??''));$existing=$id?find_record($db['series'],$id):null;if(!$id)$id=uid('ser');$name=trim((string)($_POST['name']??''));$authorId=(string)($_POST['author_id']??'');$website=safe_url($_POST['website']??'');if($name===''||!find_record($db['authors'],$authorId))json_response(['ok'=>false,'error'=>'Nombre de serie y autor válido son obligatorios.'],422);$r=['id'=>$id,'name'=>$name,'author_id'=>$authorId,'website'=>$website,'created_at'=>$existing['created_at']??gmdate('c'),'updated_at'=>gmdate('c')];$found=false;foreach($db['series'] as $k=>$s)if($s['id']===$id){$db['series'][$k]=$r;$found=true;break;}if(!$found)$db['series'][]=$r;save_db($db);json_response(['ok'=>true,'series'=>$r]);
    }
    if($action==='delete_series') {check_csrf();$db=load_db();$id=(string)($_POST['id']??'');foreach($db['projects'] as $p)if(($p['series_id']??'')===$id)json_response(['ok'=>false,'error'=>'La serie tiene proyectos asociados.'],409);$db['series']=array_values(array_filter($db['series'],function($s) use ($id){ return $s['id']!==$id; }));save_db($db);json_response(['ok'=>true]);}

    if($action==='analyze') {
        check_csrf(); if(empty($_FILES['manuscript']['tmp_name']))json_response(['ok'=>false,'error'=>'Seleccione un manuscrito Markdown.'],422); if($_FILES['manuscript']['size']>MAX_MANUSCRIPT_BYTES)json_response(['ok'=>false,'error'=>'El manuscrito supera el tamaño permitido.'],422);
        $lang=(string)($_POST['language']??'es'); $raw=(string)file_get_contents($_FILES['manuscript']['tmp_name']); $book=MarkdownBook::parse($raw,$lang);
        $partCount=0;$dateCount=0;foreach($book->sections as $sec){if(($sec['type']??'')==='part')$partCount++;foreach(($sec['meta']??[]) as $m)if(($m['kind']??'')==='date')$dateCount++;}
        json_response(['ok'=>true,'analysis'=>['title'=>$book->title,'author'=>$book->author,'language'=>$book->language,'sections'=>count($book->sections),'parts'=>$partCount,'opening_dates'=>$dateCount,'section_titles'=>array_column($book->sections,'title')]]);
    }
    if($action==='generate') {
        check_csrf();$db=load_db();if(empty($_FILES['manuscript']['tmp_name']))json_response(['ok'=>false,'error'=>'Falta el manuscrito Markdown.'],422);if($_FILES['manuscript']['size']>MAX_MANUSCRIPT_BYTES)json_response(['ok'=>false,'error'=>'El manuscrito supera el tamaño máximo.'],422);
        $language=(string)($_POST['language']??'es');if(!isset(app_languages()[$language]))json_response(['ok'=>false,'error'=>'Idioma no válido.'],422);
        $publisher=find_record($db['publishers'],(string)($_POST['publisher_id']??''));if(!$publisher)json_response(['ok'=>false,'error'=>'Editorial no válida.'],422);if(!in_array($language,$publisher['languages']??[],true))json_response(['ok'=>false,'error'=>'La editorial seleccionada no está asignada a ese idioma.'],422);
        $author=find_record($db['authors'],(string)($_POST['author_id']??''));$series=find_record($db['series'],(string)($_POST['series_id']??''));
        $raw=(string)file_get_contents($_FILES['manuscript']['tmp_name']);$book=MarkdownBook::parse($raw,$language);
        $title=trim((string)($_POST['title']??$book->title));$authorName=trim((string)($_POST['author_name']??($author['name']??$book->author)));$year=(int)($_POST['year']??date('Y'));$mode=(string)($_POST['mode']??'kdp');
        $legalNoticeMode=(string)($_POST['legal_notice_mode']??'');if(!in_array($legalNoticeMode,['fiction','historical','none','custom'],true))json_response(['ok'=>false,'error'=>'Debe seleccionar expresamente la naturaleza de la obra antes de generar el EPUB.'],422);$legalNoticeCustom=trim((string)($_POST['legal_notice_custom']??''));if($legalNoticeMode==='custom'&&$legalNoticeCustom==='')json_response(['ok'=>false,'error'=>'Debe escribir la declaración legal personalizada.'],422);
        $projectId=trim((string)($_POST['project_id']??''));$project=$projectId?find_record($db['projects'],$projectId):null;if(!$projectId)$projectId=uid('proj');
        if($mode!=='kdp'&&$mode!=='final')$mode='kdp';$coverPath=null;$coverRel=$db['drafts'][$projectId]['cover_file']??$project['cover_file']??'';
        if($mode==='final'){
            if(empty($_FILES['cover']['tmp_name'])&&$coverRel!==''&&is_file(LIBRARY_BASE.'/'.$coverRel)){$coverPath=LIBRARY_BASE.'/'.$coverRel;}else{if(empty($_FILES['cover']['tmp_name']))json_response(['ok'=>false,'error'=>'En EPUB final debe seleccionar una portada.'],422);if($_FILES['cover']['size']>MAX_IMAGE_BYTES)json_response(['ok'=>false,'error'=>'La portada supera el tamaño máximo.'],422);$info=@getimagesize($_FILES['cover']['tmp_name']);$mime=$info['mime']??'';$ext=$mime==='image/jpeg'?'jpg':($mime==='image/png'?'png':($mime==='image/webp'?'webp':''));if(!$ext)json_response(['ok'=>false,'error'=>'Portada no válida. Use JPG, PNG o WEBP.'],422);$coverRel='storage/covers/'.$projectId.'.'.$ext;$coverPath=LIBRARY_BASE.'/'.$coverRel;if(!move_uploaded_file($_FILES['cover']['tmp_name'],$coverPath))throw new RuntimeException('No se pudo guardar la portada.');@chmod($coverPath,0640);}
        }
        $websiteMode=(string)($_POST['website_mode']??'author');$website='';if($websiteMode==='series'&&$series)$website=$series['website']??'';elseif($websiteMode==='custom')$website=$_POST['custom_website']??'';else$website=$author['website']??($_POST['author_website']??'');$website=safe_url($website);
        $filename=clean_filename($title.' - '.$authorName.' - '.$publisher['name'].' - '.($mode==='kdp'?'KDP':'EPUB Final').'.epub');$buildId=uid('build');$output=STORAGE_DIR.'/epubs/'.$buildId.'.epub';
        $builder=new EpubBuilder($book,$publisher,['language'=>$language,'title'=>$title,'author'=>$authorName,'year'=>$year,'website'=>$website,'mode'=>$mode,'cover_path'=>$coverPath,'legal_notice_mode'=>$legalNoticeMode,'legal_notice_custom'=>$legalNoticeCustom]);$result=$builder->build($output);
        $saveSource=($_POST['save_manuscript']??'1')==='1';$sourceRel=$project['source_file']??'';if($saveSource){$sourceRel='storage/manuscripts/'.$projectId.'.md';desktop_write(LIBRARY_BASE.'/'.$sourceRel,$raw);@chmod(LIBRARY_BASE.'/'.$sourceRel,0640);}
        $pr=['id'=>$projectId,'title'=>$title,'author_id'=>$author['id']??'','author_name'=>$authorName,'series_id'=>$series['id']??'','publisher_id'=>$publisher['id'],'language'=>$language,'year'=>$year,'website_mode'=>$websiteMode,'website'=>$website,'legal_notice_mode'=>$legalNoticeMode,'legal_notice_custom'=>$legalNoticeCustom,'source_file'=>$sourceRel,'cover_file'=>$coverRel,'updated_at'=>gmdate('c'),'created_at'=>$project['created_at']??gmdate('c')];$found=false;foreach($db['projects'] as $k=>$p)if($p['id']===$projectId){$db['projects'][$k]=$pr;$found=true;break;}if(!$found)$db['projects'][]=$pr;
        $versionSource='';
        if($saveSource){
            $versionSource='storage/manuscripts/'.$buildId.'.md';
            desktop_write(LIBRARY_BASE.'/'.$versionSource,$raw);
        }
        $build=['source_file'=>$versionSource,'id'=>$buildId,'project_id'=>$projectId,'title'=>$title,'author'=>$authorName,'publisher'=>$publisher['name'],'publisher_id'=>$publisher['id'],'author_id'=>$author['id']??'','series_id'=>$series['id']??'','language'=>$language,'year'=>$year,'mode'=>$mode,'legal_notice_mode'=>$legalNoticeMode,'filename'=>$filename,'path'=>'storage/epubs/'.basename($output),'uuid'=>$result['uuid'],'sections'=>$result['sections'],'validation'=>$result['report'],'is_published'=>false,'publication_date'=>'','publication_updated_at'=>null,'created_at'=>gmdate('c')];array_unshift($db['builds'],$build);
        if($saveSource&&isset($db['drafts'][$projectId])){unset($db['drafts'][$projectId]);}
        save_db($db);json_response(['ok'=>true,'project'=>$pr,'build'=>$build,'print_publications'=>print_pub_catalog($db)]);
    }
    if($action==='download') {
        $db=load_db();$b=find_record($db['builds'],(string)($_GET['id']??''));if(!$b){http_response_code(404);exit;}$path=LIBRARY_BASE.'/'.ltrim($b['path'],'/');if(!is_file($path)){http_response_code(404);exit;}header('Content-Type: application/epub+zip');header('Content-Disposition: attachment; filename*=UTF-8\'\''.rawurlencode($b['filename']));header('Content-Length: '.filesize($path));readfile($path);exit;
    }
    if($action==='delete_build') {check_csrf();$db=load_db();$id=(string)($_POST['id']??'');$b=find_record($db['builds'],$id);if($b&&is_file(LIBRARY_BASE.'/'.ltrim($b['path'],'/')))@unlink(LIBRARY_BASE.'/'.ltrim($b['path'],'/'));$db['builds']=array_values(array_filter($db['builds'],function($x) use ($id){ return $x['id']!==$id; }));save_db($db);json_response(['ok'=>true]);}
    if($action==='prepare_print_package') {
        check_csrf();
        $db=load_db();
        $buildId=trim((string)($_POST['build_id']??''));
        $build=find_record($db['builds'],$buildId);
        if(!$build) json_response(['ok'=>false,'error'=>'Seleccione un EPUB/proyecto válido.'],422);
        $project=find_record($db['projects'],(string)($build['project_id']??''));
        if(!$project) json_response(['ok'=>false,'error'=>'No se encontró el proyecto asociado al EPUB.'],404);
        $publisher=find_record($db['publishers'],(string)($build['publisher_id']??$project['publisher_id']??''));
        if(!$publisher) json_response(['ok'=>false,'error'=>'No se encontró la editorial asociada.'],404);
        $authorProfile=find_record($db['authors'],(string)($build['author_id']??$project['author_id']??''));
        $backCoverMode=(string)($_POST['back_cover_mode']??'editorial');
        if(!in_array($backCoverMode,['editorial','minimal'],true))$backCoverMode='editorial';
        $bookReview=trim((string)($_POST['book_review']??''));
        $bookReview=mb_substr_safe($bookReview,0,1800);
        $useAuthorPhoto=($_POST['use_author_photo']??'1')==='1';
        $useAuthorBio=($_POST['use_author_bio']??'1')==='1';

        $paper=(string)($_POST['paper']??'cream');
        if(!in_array($paper,['cream','white'],true)) $paper='cream';
        $finish=(string)($_POST['finish']??'matte');
        if(!in_array($finish,['matte','glossy'],true)) $finish='matte';

        $raw='';
        if(!empty($_FILES['manuscript']['tmp_name'])) {
            if($_FILES['manuscript']['size']>MAX_MANUSCRIPT_BYTES) json_response(['ok'=>false,'error'=>'El manuscrito supera el tamaño permitido.'],422);
            $raw=(string)file_get_contents($_FILES['manuscript']['tmp_name']);
            $sourceRel='storage/manuscripts/'.$buildId.'-print.md';
            desktop_write(LIBRARY_BASE.'/'.$sourceRel,$raw);@chmod(LIBRARY_BASE.'/'.$sourceRel,0640);
            foreach($db['builds'] as $k=>$x) if(($x['id']??'')===$buildId){$db['builds'][$k]['print_source']=$sourceRel;break;}
        } else {
            $sourceRel=(string)($build['print_source']??$build['source_file']??$project['source_file']??'');
            $sourcePath=$sourceRel!==''?LIBRARY_BASE.'/'.ltrim($sourceRel,'/'):'';
            if($sourcePath===''||!is_file($sourcePath)) json_response(['ok'=>false,'error'=>'Este proyecto no conserva el manuscrito. Seleccione el archivo Markdown una vez para preparar la edición impresa.'],422);
            $raw=(string)file_get_contents($sourcePath);
        }
        $language=(string)($build['language']??$project['language']??'es');
        $book=MarkdownBook::parse($raw,$language);
        $interiorRel='storage/print-interiors/'.$buildId.'-6x9.pdf';
        $interiorAbs=LIBRARY_BASE.'/'.$interiorRel;
        $alignment=($_POST['print_alignment']??'justify')==='left'?'left':'justify';
        $hyphenation=($_POST['print_hyphenation']??'1')==='1' && $alignment==='justify';
        $maxHyphens=max(1,min(3,(int)($_POST['print_max_hyphens']??2)));
        $widows=($_POST['print_widows']??'1')==='1';
        $builder=new PrintInteriorBuilder($book,$publisher,[
            'alignment'=>$alignment,'hyphenation'=>$hyphenation,'max_hyphens'=>$maxHyphens,'widows'=>$widows,
            'language'=>$language,
            'title'=>(string)($build['title']??$project['title']??$book->title),
            'author'=>(string)($build['author']??$project['author_name']??$book->author),
            'year'=>(int)($build['year']??$project['year']??date('Y')),
            'website'=>(string)($project['website']??''),
            'legal_notice_mode'=>(string)($build['legal_notice_mode']??$project['legal_notice_mode']??'none'),
            'legal_notice_custom'=>(string)($project['legal_notice_custom']??'')
        ]);
        $interior=$builder->build($interiorAbs);
        $pages=(int)$interior['page_count'];

        $factorIn=$paper==='cream'?0.0025:0.002252;
        $spinePbIn=$pages*$factorIn;
        $pb=[
            'available'=>$pages>=24 && $pages<=($paper==='cream'?776:828),
            'spine_in'=>$spinePbIn,
            'spine_mm'=>$spinePbIn*25.4,
            'cover_width_in'=>12.25+$spinePbIn,
            'cover_height_in'=>9.25,
        ];
        $pb['cover_width_mm']=$pb['cover_width_in']*25.4;$pb['cover_height_mm']=$pb['cover_height_in']*25.4;
        $pb['px_width']=(int)ceil($pb['cover_width_in']*300);$pb['px_height']=(int)ceil($pb['cover_height_in']*300);
        $pb['spine_text_allowed']=$pages>79;

        // KDP's public hardcover help specifies wrap/hinge/safe areas but delegates exact
        // dimensions to its calculator. These constants reproduce the current 6x9
        // calculator geometry (case board + 15 mm wrap) and are flagged in the UI so a
        // future KDP specification change is easy to spot.
        $spineHcMm=($pages*$factorIn*25.4)+4.8;
        $boardW=152.4+5.0;$boardH=228.6+6.0;
        $hc=[
            'available'=>$pages>=75 && $pages<=550,
            'spine_mm'=>$spineHcMm,
            'spine_in'=>$spineHcMm/25.4,
            'cover_width_mm'=>30.0+(2*$boardW)+$spineHcMm,
            'cover_height_mm'=>30.0+$boardH,
            'wrap_mm'=>15.0,'hinge_mm'=>10.0,'safe_edge_mm'=>16.0,
            'board_width_mm'=>$boardW,'board_height_mm'=>$boardH,
        ];
        $hc['cover_width_in']=$hc['cover_width_mm']/25.4;$hc['cover_height_in']=$hc['cover_height_mm']/25.4;
        $hc['px_width']=(int)ceil($hc['cover_width_in']*300);$hc['px_height']=(int)ceil($hc['cover_height_in']*300);

        $existing=null;foreach(($db['print_packages']??[]) as $x)if(($x['build_id']??'')===$buildId){$existing=$x;break;}
        $frontRel=(string)($existing['front_cover']??'');
        if(!empty($_FILES['front_cover']['tmp_name'])) {
            if($_FILES['front_cover']['size']>MAX_IMAGE_BYTES) json_response(['ok'=>false,'error'=>'La portada supera el tamaño máximo.'],422);
            $info=@getimagesize($_FILES['front_cover']['tmp_name']);$mime=$info['mime']??'';$ext=$mime==='image/jpeg'?'jpg':($mime==='image/png'?'png':($mime==='image/webp'?'webp':''));
            if(!$ext)json_response(['ok'=>false,'error'=>'Portada no válida. Use JPG, PNG o WEBP.'],422);
            $frontRel='storage/print-covers/'.$buildId.'.'.$ext;
            if(!move_uploaded_file($_FILES['front_cover']['tmp_name'],LIBRARY_BASE.'/'.$frontRel))throw new RuntimeException('No se pudo guardar la portada frontal.');@chmod(LIBRARY_BASE.'/'.$frontRel,0640);
        } elseif($frontRel===''&&!empty($project['cover_file'])&&is_file(LIBRARY_BASE.'/'.ltrim((string)$project['cover_file'],'/'))) {
            $src=LIBRARY_BASE.'/'.ltrim((string)$project['cover_file'],'/');$ext=strtolower(pathinfo($src,PATHINFO_EXTENSION));$frontRel='storage/print-covers/'.$buildId.'.'.$ext;@copy($src,LIBRARY_BASE.'/'.$frontRel);@chmod(LIBRARY_BASE.'/'.$frontRel,0640);
        }

        $authorPhoto=(string)($authorProfile['photo']??'');
        $bios=is_array($authorProfile['biographies']??null)?$authorProfile['biographies']:[];
        $authorBio=trim((string)($bios[$language]??''));
        if($authorBio===''&&$bios){foreach($bios as $bioCandidate){if(trim((string)$bioCandidate)!==''){$authorBio=trim((string)$bioCandidate);break;}}}
        $whiteLogo=(string)($publisher['white_logo']??'');
        if($backCoverMode==='minimal'){$useAuthorPhoto=false;$useAuthorBio=false;}
        if($authorPhoto===''||!is_file(LIBRARY_BASE.'/'.ltrim($authorPhoto,'/')))$useAuthorPhoto=false;
        if($authorBio==='')$useAuthorBio=false;
        $record=[
            'id'=>$existing['id']??uid('printpkg'),'build_id'=>$buildId,'project_id'=>$project['id'],'title'=>$build['title'],'author'=>$build['author'],'publisher'=>$build['publisher'],'publisher_id'=>$build['publisher_id'],'language'=>$language,
            'trim_width_mm'=>152.4,'trim_height_mm'=>228.6,'paper'=>$paper,'finish'=>$finish,'page_count'=>$pages,'gutter_mm'=>$interior['gutter_mm'],'print_preflight'=>$interior['preflight'],'interior_pdf'=>$interiorRel,'front_cover'=>$frontRel,'paperback'=>$pb,'hardcover'=>$hc,
            'back_cover_mode'=>$backCoverMode,'book_review'=>$bookReview,'use_author_photo'=>$useAuthorPhoto,'use_author_bio'=>$useAuthorBio,'author_id'=>$authorProfile['id']??'','author_photo'=>$authorPhoto,'author_biography'=>$authorBio,'publisher_white_logo'=>$whiteLogo,
            'created_at'=>$existing['created_at']??gmdate('c'),'updated_at'=>gmdate('c')
        ];
        $found=false;foreach(($db['print_packages']??[]) as $k=>$x)if(($x['build_id']??'')===$buildId){$db['print_packages'][$k]=$record;$found=true;break;}if(!$found)$db['print_packages'][]=$record;
        save_db($db);json_response(['ok'=>true,'print_package'=>$record]);
    }
    if($action==='download_print_interior') {
        $db=load_db();$r=find_record($db['print_packages']??[],(string)($_GET['id']??''));if(!$r||empty($r['interior_pdf'])){http_response_code(404);exit;}$path=LIBRARY_BASE.'/'.ltrim($r['interior_pdf'],'/');if(!is_file($path)){http_response_code(404);exit;}header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename*=UTF-8\'\''.rawurlencode(clean_filename($r['title'].' - interior 6x9 KDP.pdf')));header('Content-Length: '.filesize($path));readfile($path);exit;
    }
    if($action==='download_print_package_cover') {
        $db=load_db();$r=find_record($db['print_packages']??[],(string)($_GET['id']??''));if(!$r||empty($r['front_cover'])){http_response_code(404);exit;}$path=LIBRARY_BASE.'/'.ltrim($r['front_cover'],'/');if(!is_file($path)){http_response_code(404);exit;}$info=@getimagesize($path);header('Content-Type: '.($info['mime']??'application/octet-stream'));header('Content-Disposition: attachment; filename*=UTF-8\'\''.rawurlencode(clean_filename($r['title'].' - portada eBook.'.pathinfo($path,PATHINFO_EXTENSION))));header('Content-Length: '.filesize($path));readfile($path);exit;
    }
    if($action==='delete_print_package') {
        check_csrf();$db=load_db();$id=(string)($_POST['id']??'');$r=find_record($db['print_packages']??[],$id);if($r){foreach(['interior_pdf','front_cover'] as $f){if(!empty($r[$f])){$p=LIBRARY_BASE.'/'.ltrim($r[$f],'/');if(is_file($p))@unlink($p);}}}$db['print_packages']=array_values(array_filter($db['print_packages']??[],function($x) use($id){return ($x['id']??'')!==$id;}));save_db($db);json_response(['ok'=>true]);
    }

    if($action==='save_print_edition') {
        check_csrf();
        $db=load_db();
        $id=trim((string)($_POST['id']??''));
        $existing=$id?find_record($db['print_editions']??[],$id):null;
        if(!$id)$id=uid('print');
        $buildId=trim((string)($_POST['build_id']??''));
        $build=find_record($db['builds'],$buildId);
        if(!$build) json_response(['ok'=>false,'error'=>'Debe seleccionar un EPUB/proyecto válido.'],422);
        $binding=(string)($_POST['binding']??'paperback');
        if(!in_array($binding,['paperback','hardcover'],true)) json_response(['ok'=>false,'error'=>'Encuadernación no válida.'],422);
        $trimW=(float)($_POST['trim_width_mm']??0);$trimH=(float)($_POST['trim_height_mm']??0);
        $pages=(int)($_POST['page_count']??0);$interior=(string)($_POST['interior']??'bw');$paper=(string)($_POST['paper']??'white');$finish=(string)($_POST['finish']??'matte');
        if($trimW<=0||$trimH<=0||$pages<=0) json_response(['ok'=>false,'error'=>'Tamaño de corte y número de páginas son obligatorios.'],422);
        $spine=0.0;$totalW=0.0;$totalH=0.0;$dimensionSource='calculated';
        if($binding==='paperback') {
            if($pages<24||$pages>828) json_response(['ok'=>false,'error'=>'El número de páginas de tapa blanda está fuera del intervalo admitido por esta ficha.'],422);
            if($interior==='bw') {
                if($paper==='cream')$factor=0.0635; elseif($paper==='groundwood')$factor=0.0596; else $factor=0.0572;
            } elseif($interior==='premium_color') $factor=0.0596;
            elseif($interior==='standard_color') $factor=0.0572;
            else json_response(['ok'=>false,'error'=>'Tipo de interior no válido.'],422);
            $spine=$pages*$factor;
            $totalW=3.2+$trimW+$spine+$trimW+3.2;
            $totalH=3.2+$trimH+3.2;
        } else {
            if($pages<75||$pages>550) json_response(['ok'=>false,'error'=>'La tapa dura de KDP admite un intervalo de páginas más limitado; compruebe el calculador oficial.'],422);
            $totalW=(float)($_POST['hc_total_width']??0);$totalH=(float)($_POST['hc_total_height']??0);$spine=(float)($_POST['hc_spine_width']??0);
            if($totalW<=0||$totalH<=0||$spine<=0) json_response(['ok'=>false,'error'=>'Para tapa dura debe introducir las medidas exactas del Calculador de portadas KDP.'],422);
            $dimensionSource='kdp_calculator';
        }
        $frontRel=$existing['front_cover']??'';
        if(!empty($_FILES['front_cover']['tmp_name'])) {
            if($_FILES['front_cover']['size']>MAX_IMAGE_BYTES) json_response(['ok'=>false,'error'=>'La portada frontal supera el tamaño máximo.'],422);
            $info=@getimagesize($_FILES['front_cover']['tmp_name']);$mime=$info['mime']??'';$ext=$mime==='image/jpeg'?'jpg':($mime==='image/png'?'png':($mime==='image/webp'?'webp':''));
            if(!$ext)json_response(['ok'=>false,'error'=>'Portada frontal no válida. Use JPG, PNG o WEBP.'],422);
            $frontRel='storage/print-covers/'.$id.'.'.$ext;$frontPath=LIBRARY_BASE.'/'.$frontRel;
            if(!move_uploaded_file($_FILES['front_cover']['tmp_name'],$frontPath))throw new RuntimeException('No se pudo guardar la portada frontal.');@chmod($frontPath,0640);
        }
        if($frontRel==='') json_response(['ok'=>false,'error'=>'Debe aportar la portada frontal del eBook al menos la primera vez que guarda la ficha.'],422);
        $prompt=(string)($_POST['prompt']??'');
        $r=['id'=>$id,'build_id'=>$buildId,'project_id'=>$build['project_id']??'','title'=>$build['title'],'author'=>$build['author'],'publisher'=>$build['publisher'],'publisher_id'=>$build['publisher_id']??'','binding'=>$binding,'trim_width_mm'=>round($trimW,3),'trim_height_mm'=>round($trimH,3),'page_count'=>$pages,'interior'=>$interior,'paper'=>$paper,'finish'=>$finish,'spine_width_mm'=>round($spine,3),'cover_width_mm'=>round($totalW,3),'cover_height_mm'=>round($totalH,3),'dimension_source'=>$dimensionSource,'front_cover'=>$frontRel,'prompt'=>$prompt,'created_at'=>$existing['created_at']??gmdate('c'),'updated_at'=>gmdate('c')];
        $found=false;foreach(($db['print_editions']??[]) as $k=>$x)if(($x['id']??'')===$id){$db['print_editions'][$k]=$r;$found=true;break;}if(!$found)$db['print_editions'][]=$r;
        save_db($db);json_response(['ok'=>true,'print_edition'=>$r]);
    }
    if($action==='delete_print_edition') {
        check_csrf();$db=load_db();$id=(string)($_POST['id']??'');$r=find_record($db['print_editions']??[],$id);if($r&&!empty($r['front_cover'])&&is_file(LIBRARY_BASE.'/'.ltrim($r['front_cover'],'/')))@unlink(LIBRARY_BASE.'/'.ltrim($r['front_cover'],'/'));$db['print_editions']=array_values(array_filter($db['print_editions']??[],function($x) use ($id){return ($x['id']??'')!==$id;}));save_db($db);json_response(['ok'=>true]);
    }
    if($action==='download_print_cover') {
        $db=load_db();$r=find_record($db['print_editions']??[],(string)($_GET['id']??''));if(!$r||empty($r['front_cover'])){http_response_code(404);exit;}$path=LIBRARY_BASE.'/'.ltrim($r['front_cover'],'/');if(!is_file($path)){http_response_code(404);exit;}$info=@getimagesize($path);header('Content-Type: '.($info['mime']??'application/octet-stream'));header('Content-Disposition: attachment; filename*=UTF-8\'\''.rawurlencode(clean_filename($r['title'].' - portada eBook.'.pathinfo($path,PATHINFO_EXTENSION))));header('Content-Length: '.filesize($path));readfile($path);exit;
    }
    if($action==='save_print_publication') {
        check_csrf();$db=load_db();
        try{$row=print_pub_save($db,$_POST,(string)($_SESSION['username']??'administrador'));}
        catch(InvalidArgumentException $e){json_response(['ok'=>false,'error'=>$e->getMessage()],422);}
        save_db($db);json_response(['ok'=>true,'publication'=>$row,'print_publications'=>print_pub_catalog($db)]);
    }
    if($action==='list_print_publications') {json_response(['ok'=>true,'print_publications'=>print_pub_catalog(load_db())]);}
    if($action==='save_publication') {
        check_csrf();
        $db=load_db();
        $id=trim((string)($_POST['id']??''));
        $date=trim((string)($_POST['publication_date']??''));
        $published=(($_POST['is_published']??'0')==='1');
        if($id==='') json_response(['ok'=>false,'error'=>'Falta el identificador del EPUB.'],422);
        if($date!=='') {
            $dt=DateTime::createFromFormat('!Y-m-d',$date);
            $valid=$dt && $dt->format('Y-m-d')===$date;
            if(!$valid) json_response(['ok'=>false,'error'=>'La fecha de publicación no es válida.'],422);
        }
        if($published && $date==='') json_response(['ok'=>false,'error'=>'Para marcar un EPUB como publicado debe indicar la fecha de publicación.'],422);
        $found=false;
        foreach($db['builds'] as $k=>$build) {
            if(($build['id']??'')===$id) {
                $db['builds'][$k]['is_published']=$published;
                $db['builds'][$k]['publication_date']=$date;
                $db['builds'][$k]['publication_updated_at']=gmdate('c');
                $updated=$db['builds'][$k];
                $found=true;
                break;
            }
        }
        if(!$found) json_response(['ok'=>false,'error'=>'No se encontró el EPUB generado.'],404);
        save_db($db);
        json_response(['ok'=>true,'build'=>$updated]);
    }
    if($action==='export_data') { $db=load_db();$copy=$db;$copy['admin']=null;header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="atreyu-epub-studio-config-'.date('Ymd-His').'.json"');echo json_encode($copy,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit; }
    if($action==='save_settings') {check_csrf();$db=load_db();$year=(int)($_POST['default_year']??date('Y'));if($year<1900||$year>2200)json_response(['ok'=>false,'error'=>'Año predeterminado no válido.'],422);$db['settings']['default_year']=$year;$db['settings']['save_manuscript']=($_POST['save_manuscript']??'1')==='1';save_db($db);json_response(['ok'=>true]);}
    json_response(['ok'=>false,'error'=>'Acción desconocida.'],404);
} catch(Throwable $e) {
    json_response(['ok'=>false,'error'=>$e->getMessage()],500);
}
