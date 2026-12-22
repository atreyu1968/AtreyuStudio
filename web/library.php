<?php
declare(strict_types=1);
require_once __DIR__.'/EditorialFiles.php';
function desktop_write(string $path,string $s):void {
    $tmp=$path.'.new';
    if(file_put_contents($tmp,$s)!==strlen($s)||!rename($tmp,$path))throw new RuntimeException('No se pudo guardar el archivo. Comprueba el espacio disponible.');
}
function desktop_allowed(string $p):bool {
    if(preg_match('~^editorial-files/doc_[a-f0-9]{16}\.(?:pdf|png|jpe?g|webp|docx|odt|txt|md|epub)$~D',$p))return true;
    return (bool)preg_match('~^(?:(?:publishers|author-photos|covers|print-covers)/[^/\\\\:*?"<>|\x00-\x1f]+\.(?:png|jpe?g|webp)|(?:manuscripts|drafts)/[\w-]+\.md|epubs/[^/\\\\:*?"<>|\x00-\x1f]+\.epub|print-interiors/[\w-]+\.pdf)$~iuD',$p);
}
function desktop_export():void {
    $db=load_db();$db['admin']=null;
    $name=tempnam(STORAGE_DIR.'/tmp','copy');
    try{
        $z=new ZipArchive();
        if($z->open($name,ZipArchive::OVERWRITE)!==true)throw new RuntimeException('No se pudo crear el ZIP.');
        $z->addFromString('storage/database.json',json_encode($db,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        foreach(glob(STORAGE_DIR.'/*/*') as $file){
            $rel=basename(dirname($file)).'/'.basename($file);
            if(!is_file($file)||is_link($file)||!desktop_allowed($rel))continue;
            if(!$z->addFile($file,'storage/'.$rel))throw new RuntimeException('No se pudo incluir '.$rel);
        }
        if(!$z->close())throw new RuntimeException('No se pudo guardar la copia.');
        header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="Atreyu-'.date('Y-m-d-Hi').'.zip"');header('Content-Length: '.filesize($name));readfile($name);
    }finally{@unlink($name);}
    exit;
}
function desktop_import():void {
    check_csrf();
    $old=load_db();
    $zip=new ZipArchive();
    $file=$_FILES['backup']['tmp_name']??'';
    if(!$file||$zip->open($file)!==true)throw new RuntimeException('Selecciona una copia válida en ZIP de hasta 1 GB.');
    $prefix=$zip->locateName('storage/database.json')===false?'':'storage/';
    $index=$zip->statName($prefix.'database.json');
    if(!$index||$index['size']>67108864)throw new RuntimeException('Falta database.json en la raíz o dentro de storage.');
    $db=json_decode($zip->getFromName($prefix.'database.json'),true,128,JSON_THROW_ON_ERROR);
    foreach(['projects','publishers','authors','series','builds'] as $k)if(!is_array($db[$k]??null))throw new RuntimeException('La copia no contiene una biblioteca válida.');
    $db['admin']=$old['admin'];
    $files=[];
    foreach(['drafts','projects','publishers','authors','series','builds','print_packages','print_publications','print_editions','editorial_files'] as $k){
        foreach(($db[$k]??[]) as $i=>$item){
            if(!is_array($item)||!preg_match('/^[\w-]{1,96}$/D',$item['id']??''))throw new RuntimeException('Registro incorrecto en '.$k);
            if($k==='editorial_files'&&(!editorial_item_valid($item)||!editorial_project($db,$item['project_id'])))throw new RuntimeException('Registro de archivo editorial no válido.');
            foreach(['logo','white_logo','photo','source_file','print_source','cover_file','path','interior_pdf','front_cover','author_photo','publisher_white_logo'] as $field){
                $p=$item[$field]??'';
                if($p===''||in_array($p,['assets/atreyu-logo.png','assets/atreyu-logo-white.png'],true))continue;
                if(!str_starts_with($p,'storage/')||!desktop_allowed(substr($p,8)))throw new RuntimeException('Ruta incompatible en la biblioteca.');
                $rel=substr($p,8);
                if($field==='path'&&$k==='builds'){
                    $dest='epubs/'.$item['id'].'.epub';$db[$k][$i]['path']='storage/'.$dest;
                }else $dest=$rel;
                $files[$dest]=$rel;
            }
        }
    }
    $stage=LIBRARY_BASE.'/'.uid('import');$before=LIBRARY_BASE.'/anterior-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
    if(!mkdir($stage,0700))throw new RuntimeException('No hay espacio para importar.');
    if(file_put_contents($stage.'/.htaccess',"Require all denied\n")===false){@rmdir($stage);throw new RuntimeException('No se pudo proteger el directorio de restauración.');}
    if(!is_file(STORAGE_DIR.'/.htaccess'))throw new RuntimeException('Protege storage con .htaccess antes de restaurar.');
    try{
        $total=0;
        foreach($files as $dest=>$rel){
            $key=$prefix.$rel;$stat=$zip->statName($key);
            if(!$stat)throw new RuntimeException('Copia incompleta. Falta '.$rel);
            $total+=$stat['size'];
            if($total>4294967296||$stat['size']>536870912)throw new RuntimeException('La biblioteca supera el tamaño admitido.');
            if(!is_dir(dirname($stage.'/'.$dest)))mkdir(dirname($stage.'/'.$dest),0700);
            $src=$zip->getStream($key);$out=fopen($stage.'/'.$dest,'xb');
            if(!$src||!$out)throw new RuntimeException('No se puede extraer '.$rel);
            $n=stream_copy_to_stream($src,$out,$stat['size']+1);fclose($src);fclose($out);
            if($n!==$stat['size']||hash_file('crc32b',$stage.'/'.$dest)!==sprintf('%08x',$stat['crc']))throw new RuntimeException('Archivo incompleto en la copia.');
        }
        $zip->close();
        desktop_write($stage.'/database.json',json_encode($db,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        if(!rename(STORAGE_DIR,$before))throw new RuntimeException('Cierra los archivos abiertos de la biblioteca y vuelve a intentarlo.');
        if(!rename($stage,STORAGE_DIR)){
            if(!rename($before,STORAGE_DIR))throw new RuntimeException('Biblioteca anterior conservada en '.$before);
            throw new RuntimeException('No se pudo activar la copia.');
        }
    }finally{
        if(is_dir($stage)){
            foreach(glob($stage.'/*/*') as $f)@unlink($f);
            foreach(glob($stage.'/*') as $f)is_dir($f)?@rmdir($f):@unlink($f);
            @unlink($stage.'/.htaccess');@rmdir($stage);
        }
    }
    json_response(['ok'=>true,'previous'=>basename($before)]);
}
function desktop_actions(string $action):void {
    editorial_actions($action);
    if($action==='save_draft'){
        check_csrf();$db=load_db();
        $id=($_POST['project_id']??'')?:uid('proj');
        $file=$_FILES['manuscript']??[];
        if(empty($file['tmp_name'])||$file['size']>MAX_MANUSCRIPT_BYTES)throw new RuntimeException('Falta el manuscrito o supera los 25 MB.');
        $p=['id'=>$id,'updated_at'=>gmdate('c'),'source_file'=>'storage/drafts/'.$id.'.md'];
        foreach(['title','author_name','author_id','publisher_id','series_id','language','year','legal_notice_mode','legal_notice_custom','website_mode','mode'] as $k)$p[$k]=trim((string)($_POST[$k]??''));
        $p['website']=safe_url($_POST['custom_website']??'');
        $pr=find_record($db['projects'],$id);
        $p['cover_file']=$db['drafts'][$id]['cover_file']??$pr['cover_file']??'';
        if($p['mode']==='final'&&!empty($_FILES['cover']['tmp_name'])){
            $img=$_FILES['cover'];
            if($img['size']>MAX_IMAGE_BYTES)throw new RuntimeException('La portada supera 20 MB.');
            $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][getimagesize($img['tmp_name'])['mime']??'']??'';
            if(!$ext)throw new RuntimeException('Portada no válida.');
            $p['cover_file']='storage/covers/'.$id.'-draft.'.$ext;
            desktop_write(LIBRARY_BASE.'/'.$p['cover_file'],file_get_contents($img['tmp_name']));
        }
        desktop_write(LIBRARY_BASE.'/'.$p['source_file'],file_get_contents($file['tmp_name']));
        $db['drafts'][$id]=$p;save_db($db);
        json_response(['ok'=>true,'draft'=>$p]);
    }
    if($action==='backup_zip')desktop_export();
    if($action==='restore_zip')desktop_import();
    if(in_array($action,['source','cover'],true)){
        $db=load_db();$id=$_GET['id']??$_POST['id']??'';$pr=$db['drafts'][$id]??find_record($db['projects'],$id);
        $rel=$pr[$action==='source'?'source_file':'cover_file']??'';
        $p=LIBRARY_BASE.'/'.$rel;
        if(!$rel||!is_file($p))json_response(['ok'=>false,'error'=>'El proyecto no conserva este archivo.'],404);
        if($action==='source')json_response(['ok'=>true,'text'=>file_get_contents($p)]);
        header('Content-Type: '.(getimagesize($p)['mime']??'application/octet-stream'));if(!empty($_GET['download']))header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode(clean_filename(($pr['title']??'Portada').'-ebook.'.pathinfo($p,PATHINFO_EXTENSION))));readfile($p);exit;
    }
}
