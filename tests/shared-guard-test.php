<?php
declare(strict_types=1);
require __DIR__.'/../creative/SharedGuard.php';
$root=$argv[1];mkdir($root.'/storage',0700,true);
$db=$root.'/storage/database.json';$marker=$root.'/ATREYU-BIBLIOTECA-EN-USO.txt';
function assert_guard($v,$msg){if(!$v)throw new RuntimeException($msg);echo "PASS $msg\n";}
file_put_contents($db,'{"fixture":true}');file_put_contents($marker,"owner-123\nEquipo A\n");
assert_guard(shared_lease_matches($root,'owner-123'),'shared lease valid');
assert_guard(!shared_lease_matches($root,'owner-456'),'other session blocked');
$conflict=$root.'/storage/database (conflicted copy).json';file_put_contents($conflict,'{}');
assert_guard(!shared_lease_matches($root,'owner-123'),'database conflict detected mid-session');unlink($conflict);
$conflict=$root.'/ATREYU-BIBLIOTECA-EN-USO (conflicted copy).txt';file_put_contents($conflict,'other');
assert_guard(!shared_lease_matches($root,'owner-123'),'lease conflict detected mid-session');unlink($conflict);
unlink($db);assert_guard(!shared_lease_matches($root,'owner-123'),'disappeared catalogue blocked');
assert_guard(!is_file($db),'no empty catalogue created');
