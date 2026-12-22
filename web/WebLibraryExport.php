<?php
declare(strict_types=1);
// Only called by authenticated api.php.
function web_zip_allowed(string $p): bool {
    if(preg_match('~^editorial-files/doc_[a-f0-9]{16}\.(?:pdf|png|jpe?g|webp|docx|odt|txt|md|epub)$~D',$p))return true;
    return (bool)preg_match('~^(?:(?:publishers|author-photos|covers|print-covers)/[^/\\\\:*?"<>|\x00-\x1f]+\.(?:png|jpe?g|webp)|(?:manuscripts|drafts)/[\w-]+\.md|epubs/[^/\\\\:*?"<>|\x00-\x1f]+\.epub|print-interiors/[\w-]+\.pdf)$~iuD',$p);
}
function web_export_library(): void {
    require_auth();
    if(!class_exists('ZipArchive'))throw new RuntimeException('Habilita la extensión PHP zip en cPanel para exportar la biblioteca completa.');
    $db=load_db();
    $revision=hash_file('sha256',DATA_FILE);
    $db['admin']=null; // Do not export the web password hash.
    $files=[];$storage=realpath(STORAGE_DIR);$total=0;
    foreach(['drafts','projects','publishers','authors','series','builds','print_packages','print_publications','print_editions','editorial_files'] as $k){
        foreach(($db[$k]??[]) as $item){
            foreach(['logo','white_logo','photo','source_file','print_source','cover_file','path','interior_pdf','front_cover','author_photo','publisher_white_logo'] as $field){
                $p=$item[$field]??'';
                if($p===''||in_array($p,['assets/atreyu-logo.png','assets/atreyu-logo-white.png'],true))continue;
                if(!is_string($p)||substr($p,0,8)!=='storage/'||!web_zip_allowed(substr($p,8)))throw new RuntimeException('Ruta de archivo no compatible: '.$k.' / '.$field);
                if(isset($files[$p]))continue;
                $abs=STORAGE_DIR.'/'.substr($p,8);$real=realpath($abs);
                if(!$real||!is_file($real)||is_link($abs)||strncmp($real,$storage.DIRECTORY_SEPARATOR,strlen($storage)+1)!==0)throw new RuntimeException('La biblioteca tiene un archivo vinculado que falta: '.$p.'. Revisa la obra antes de volver a exportar.');
                $size=filesize($real);$total+=$size;
                if($size>536870912||$total>4294967296)throw new RuntimeException('La biblioteca supera el tamaño admitido por la importación de escritorio.');
                $files[$p]=[$real,hash_file('sha256',$real)];
            }
        }
    }
    $tmp=tempnam(STORAGE_DIR.'/tmp','biblioteca-');
    if($tmp===false)throw new RuntimeException('No se pudo crear el archivo temporal.');
    register_shutdown_function(static function()use($tmp){@unlink($tmp);});
    try{
        $zip=new ZipArchive();
        if($zip->open($tmp,ZipArchive::OVERWRITE)!==true)throw new RuntimeException('No se pudo crear el ZIP.');
        $zip->addFromString('storage/database.json',json_encode($db,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        foreach($files as $rel=>$info)if(!$zip->addFile($info[0],$rel))throw new RuntimeException('No se pudo incluir '.$rel);
        if(!$zip->close())throw new RuntimeException('No se pudo terminar el ZIP. Comprueba el espacio del servidor.');
        if(hash_file('sha256',DATA_FILE)!==$revision)throw new RuntimeException('La biblioteca cambió durante la exportación. Cierra las demás sesiones y vuelve a intentarlo.');
        foreach($files as $rel=>$info)if(!is_file($info[0])||hash_file('sha256',$info[0])!==$info[1])throw new RuntimeException('Un archivo cambió durante la exportación: '.$rel);
        clearstatcache(true,$tmp);
        if(filesize($tmp)>1024*1024*1024)throw new RuntimeException('El ZIP supera 1 GB, límite de subida de escritorio.');
        header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="Atreyu-biblioteca-web-'.date('Y-m-d-Hi').'.zip"');header('Content-Length: '.filesize($tmp));header('Cache-Control: no-store');
        readfile($tmp);
    }finally{@unlink($tmp);}
    exit;
}
