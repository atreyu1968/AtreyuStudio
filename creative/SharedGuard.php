<?php
declare(strict_types=1);
// Conservative guard for a synced directory. It does not claim distributed locking.
function shared_conflict_exists(string $root):bool{
    $storage=$root.'/storage';
    if(!is_file($storage.'/database.json')||!is_readable($storage))return true;
    $files=@scandir($storage);$markers=@scandir($root);
    if($files===false||$markers===false)return true;
    foreach($files as $name)if(preg_match('/^database.*\.json$/iD',$name)&&$name!=='database.json')return true;
    foreach($markers as $name)if(stripos($name,'ATREYU-BIBLIOTECA-EN-USO')===0&&$name!=='ATREYU-BIBLIOTECA-EN-USO.txt')return true;
    return false;
}
function shared_lease_matches(string $root,string $token):bool{
    if($token===''||shared_conflict_exists($root))return false;
    $raw=@file_get_contents($root.'/ATREYU-BIBLIOTECA-EN-USO.txt');
    return is_string($raw)&&hash_equals($token,trim((string)strtok($raw,"\r\n")));
}
