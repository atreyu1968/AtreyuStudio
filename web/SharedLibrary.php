<?php
declare(strict_types=1);
require_once __DIR__.'/SharedGuard.php';
// Optional server-side filesystem mount. No Google token is stored in the catalogue.
function web_shared_root(): string {
    $root=trim((string)getenv('ATREYU_WEB_LIBRARY_ROOT'));
    if($root===''&&is_file(__DIR__.'/web-library-location.php'))$root=trim((string)require __DIR__.'/web-library-location.php');
    if($root==='')return __DIR__;
    if($root[0]!=='/'||!is_dir($root)||!is_file($root.'/storage/database.json'))throw new RuntimeException('Biblioteca compartida no disponible. Revisa el montaje de Drive; no se creará otra biblioteca.');
    return rtrim($root,'/');
}
function web_shared(): bool {return LIBRARY_BASE!==__DIR__;}
function web_storage_path(string $rel): string {
    return (strpos($rel,'assets/')===0?__DIR__:LIBRARY_BASE).'/'.ltrim($rel,'/');
}
function web_credentials(): ?array {
    if(!web_shared())return load_db()['admin']??null;
    $raw=@file_get_contents(__DIR__.'/storage/database.json');
    if($raw===false)throw new RuntimeException('No se encuentra la cuenta web local del servidor.');
    $db=json_decode($raw,true);
    if(!is_array($db)||empty($db['admin']['password_hash']))throw new RuntimeException('No hay una cuenta web local configurada. Desactiva primero el modo compartido y configura el acceso web.');
    return $db['admin'];
}
function web_lease_file(): string {return LIBRARY_BASE.'/ATREYU-BIBLIOTECA-EN-USO.txt';}
function web_lease_acquire(): void {
    if(!web_shared())return;
    if(!empty($_SESSION['web_lease'])&&web_lease_ok())return;
    if(shared_conflict_exists(LIBRARY_BASE))throw new RuntimeException('Biblioteca compartida no disponible o con posible conflicto. Revisa Drive.');
    foreach(glob(STORAGE_DIR.'/database*.json')?:[] as $p)if(basename($p)!=='database.json')throw new RuntimeException('Se ha detectado una posible copia en conflicto de database.json. Revisa Drive.');
    if(glob(LIBRARY_BASE.'/ATREYU-BIBLIOTECA-EN-USO*'))throw new RuntimeException('La biblioteca compartida figura en uso. Cierra Atreyu en el otro equipo y espera a que Drive se sincronice.');
    $token=bin2hex(random_bytes(16));$path=web_lease_file();$fp=@fopen($path,'x');
    if(!$fp)throw new RuntimeException('La biblioteca está en uso o no permite crear el aviso. No se realizará ningún cambio.');
    $text=$token."\nServidor web\n".gmdate('c')."\n";
    $ok=fwrite($fp,$text)===strlen($text)&&fflush($fp);fclose($fp);
    if(!$ok){@unlink($path);throw new RuntimeException('No se pudo guardar el aviso de uso.');}
    $_SESSION['web_lease']=$token;
}
function web_lease_ok(): bool {
    if(!web_shared())return true;
    $token=$_SESSION['web_lease']??'';
    return is_string($token)&&shared_lease_matches(LIBRARY_BASE,$token);
}
function web_lease_release(): void {
    if(web_shared()&&web_lease_ok())@unlink(web_lease_file());
    unset($_SESSION['web_lease']);
}
