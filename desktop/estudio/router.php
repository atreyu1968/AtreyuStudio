<?php
declare(strict_types=1);
$key=getenv('ATREYU_KEY');
if(!$key||!hash_equals($key,$_SERVER['HTTP_X_ATREYU']??'')||($_SERVER['HTTP_HOST']??'')!==getenv('ATREYU_HOST')||$_SERVER['REMOTE_ADDR']!=='127.0.0.1'){
    http_response_code(403);exit;
}
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self'");
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
$path=explode('?',$_SERVER['REQUEST_URI'],2)[0];
if($path==='/ready'){echo extension_loaded('mbstring')&&extension_loaded('zip')&&extension_loaded('dom')?'Atreyu-ready':'error';exit;}
if($path==='/'){require __DIR__.'/index.php';exit;}
if($path==='/api.php'){
    if(getenv('ATREYU_SHARED')==='1'){
        $lease=getenv('ATREYU_LEASE');
        $marker=@file_get_contents(getenv('ATREYU_DIR').'/ATREYU-BIBLIOTECA-EN-USO.txt');
        if(!$lease||!is_string($marker)||trim(strtok($marker,"\r\n"))!==$lease){
            http_response_code(409);header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>false,'error'=>'El aviso de uso de la biblioteca ha cambiado. Cierra Atreyu y revisa la sincronización de Drive.']);exit;
        }
    }
    session_save_path(getenv('ATREYU_SESSION_DIR') ?: getenv('ATREYU_DIR').'/temp');
    session_name('ATREYU'.substr(hash('sha256',$key),0,12));
    if(getenv('ATREYU_LOCAL_ACCESS')==='1')define('ATREYU_TRUSTED_DESKTOP',true);
    require __DIR__.'/api.php';exit;
}
if(preg_match('~^/(?:app\.(?:js|css)|desktop\.(?:js|css)|creative(?:-core|-ui)?\.(?:js|css)|print-tools\.js|assets/[a-zA-Z0-9_-]+\.(?:png|ico|svg)|samples/ejemplo\.md)$~D',$path)&&is_file(__DIR__.$path)){
    $types=['js'=>'text/javascript','css'=>'text/css','png'=>'image/png','svg'=>'image/svg+xml','ico'=>'image/x-icon','md'=>'text/plain'];
    header('Content-Type: '.$types[pathinfo($path,PATHINFO_EXTENSION)]);readfile(__DIR__.$path);exit;
}
http_response_code(404);
