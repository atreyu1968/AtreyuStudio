<?php
declare(strict_types=1);

function editorial_kinds(): array {
    return [
        'cover_paperback'=>['pdf','png','jpg','jpeg','webp'],
        'cover_hardcover'=>['pdf','png','jpg','jpeg','webp'],
        'dossier_general'=>['pdf','docx','odt','txt','md'],
        'dossier_epub'=>['pdf','docx','odt','txt','md'],
        'dossier_paperback'=>['pdf','docx','odt','txt','md'],
        'dossier_hardcover'=>['pdf','docx','odt','txt','md'],
        'epub_kdp'=>['epub'],
        'epub_complete'=>['epub'],
    ];
}
function editorial_project(array $db,string $id): bool {
    return isset($db['drafts'][$id]) || find_record($db['projects'],$id)!==null;
}
function editorial_item_valid(array $row): bool {
    $id=$row['id']??''; $kind=$row['kind']??''; $path=$row['path']??'';
    $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
    return is_string($id)&&preg_match('/^doc_[a-f0-9]{16}$/D',$id)
        &&isset(editorial_kinds()[$kind])&&in_array($ext,editorial_kinds()[$kind],true)
        &&$path==="storage/editorial-files/$id.$ext"
        &&is_string($row['name']??null)&&!preg_match('/[\/\\\\\x00-\x1f\x7f]/',$row['name'])
        &&preg_match('/^[a-zA-Z0-9_-]{1,96}$/D',$row['project_id']??'');
}
function editorial_validate_file(string $file,string $ext): void {
    $h=fopen($file,'rb');$head=fread($h,16);fclose($h);
    if($ext==='pdf') {if(!str_starts_with($head,'%PDF-'))throw new RuntimeException('No parece un archivo PDF.');return;}
    if(in_array($ext,['jpg','jpeg','png','webp'],true)){
        $mime=@getimagesize($file)['mime']??'';
        $expected=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$ext];
        if($mime!==$expected)throw new RuntimeException('La imagen no coincide con su extensión.');return;
    }
    if(in_array($ext,['epub','docx','odt'],true)){
        $z=new ZipArchive();if($z->open($file,ZipArchive::RDONLY)!==true)throw new RuntimeException('El documento no es un contenedor válido.');
        $ok=false;
        if($ext==='epub')$ok=$z->getFromName('mimetype',64)==='application/epub+zip'&&$z->locateName('META-INF/container.xml')!==false;
        if($ext==='docx')$ok=$z->locateName('[Content_Types].xml')!==false&&$z->locateName('word/document.xml')!==false;
        if($ext==='odt')$ok=$z->getFromName('mimetype',128)==='application/vnd.oasis.opendocument.text'&&$z->locateName('content.xml')!==false;
        $z->close();if(!$ok)throw new RuntimeException('El contenido no coincide con el formato seleccionado.');return;
    }
    $text=file_get_contents($file);
    if($text===false||str_contains($text,"\0")||!mb_check_encoding($text,'UTF-8'))throw new RuntimeException('El texto debe estar en UTF-8.');
}
function editorial_actions(string $action): void {
    if(!in_array($action,['editorial_list','editorial_upload','editorial_download','editorial_delete'],true))return;
    $db=load_db();
    if($action==='editorial_list'||$action==='editorial_upload'){
        $pid=(string)($_POST['project_id']??'');
        if(!editorial_project($db,$pid))json_response(['ok'=>false,'error'=>'Guarda primero la obra.'],404);
        if($action==='editorial_list'){
            json_response(['ok'=>true,'files'=>array_values(array_filter($db['editorial_files'],fn($x)=>$x['project_id']===$pid))]);
        }
        check_csrf();
        $kind=(string)($_POST['kind']??'');$allowed=editorial_kinds()[$kind]??[];
        $file=$_FILES['document']??[];
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||$file['size']<=0||$file['size']>100*1024*1024)throw new RuntimeException('Selecciona un archivo válido de hasta 100 MB.');
        $name=basename(str_replace('\\','/',(string)$file['name']));
        $name=mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]/u','',$name)??''),0,220);
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if(!in_array($ext,$allowed,true))throw new RuntimeException('Formato no admitido para esta categoría: '.implode(', ',$allowed).'.');
        editorial_validate_file($file['tmp_name'],$ext);
        $id=uid('doc');$path="storage/editorial-files/$id.$ext";
        $row=['id'=>$id,'project_id'=>$pid,'kind'=>$kind,'path'=>$path,'name'=>$name,'size'=>(int)$file['size'],'label'=>mb_substr(trim((string)($_POST['label']??'')),0,160),'created_at'=>gmdate('c')];
        if(!editorial_item_valid($row))throw new RuntimeException('Nombre de archivo no válido.');
        $dest=LIBRARY_BASE.'/'.$path;
        if(!move_uploaded_file($file['tmp_name'],$dest))throw new RuntimeException('No se pudo guardar el archivo.');
        $db['editorial_files'][]=$row;
        try{save_db($db);}catch(Throwable $e){@unlink($dest);throw $e;}
        json_response(['ok'=>true,'file'=>$row]);
    }
    $id=(string)($_GET['id']??$_POST['id']??'');
    $row=find_record($db['editorial_files'],$id);
    if(!$row||!editorial_item_valid($row))json_response(['ok'=>false,'error'=>'Archivo no encontrado.'],404);
    $path=LIBRARY_BASE.'/'.$row['path'];
    if($action==='editorial_download'){
        if(!is_file($path))json_response(['ok'=>false,'error'=>'Archivo no encontrado en disco.'],404);
        header('Content-Type: application/octet-stream');
        header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($row['name']));
        header('Content-Length: '.filesize($path));readfile($path);exit;
    }
    check_csrf();$db['editorial_files']=array_values(array_filter($db['editorial_files'],fn($x)=>$x['id']!==$id));save_db($db);
    if(is_file($path))@unlink($path);
    json_response(['ok'=>true]);
}
