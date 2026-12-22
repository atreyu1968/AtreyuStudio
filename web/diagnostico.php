<?php
header('Content-Type: text/html; charset=utf-8');
$base = __DIR__;
$storage = $base . '/storage';
$checks = array();
$checks[] = array('Versión de PHP', PHP_VERSION, version_compare(PHP_VERSION, '7.4.0', '>='));
$checks[] = array('PHP >= 7.4', version_compare(PHP_VERSION, '7.4.0', '>=') ? 'Sí' : 'No', version_compare(PHP_VERSION, '7.4.0', '>='));
$checks[] = array('Extensión JSON', extension_loaded('json') ? 'Disponible' : 'No disponible', extension_loaded('json'));
$checks[] = array('Sesiones PHP', function_exists('session_start') ? 'Disponible' : 'No disponible', function_exists('session_start'));
$checks[] = array('Subida de archivos', ini_get('file_uploads') ? 'Activada' : 'Desactivada', (bool)ini_get('file_uploads'));
$checks[] = array('getimagesize()', function_exists('getimagesize') ? 'Disponible' : 'No disponible', function_exists('getimagesize'));
$checks[] = array('Directorio storage', is_dir($storage) ? 'Existe' : 'No existe', is_dir($storage));
$checks[] = array('storage escribible', is_writable($storage) ? 'Sí' : 'No', is_writable($storage));
$checks[] = array('upload_max_filesize', ini_get('upload_max_filesize'), true);
$checks[] = array('post_max_size', ini_get('post_max_size'), true);
$checks[] = array('memory_limit', ini_get('memory_limit'), true);
$ok = true;
foreach ($checks as $c) { if (!$c[2]) $ok = false; }
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Diagnóstico · Atreyu EPUB Studio</title><style>body{font-family:Arial,sans-serif;background:#f4f6f8;margin:0;padding:28px;color:#17202a}.box{max-width:820px;margin:auto;background:#fff;border-radius:16px;padding:28px;box-shadow:0 8px 30px #0001}h1{margin-top:0}table{width:100%;border-collapse:collapse}td,th{padding:12px;border-bottom:1px solid #ddd;text-align:left}.ok{color:#137333;font-weight:bold}.bad{color:#b3261e;font-weight:bold}.banner{padding:14px;border-radius:10px;margin:16px 0;background:#eef3f8}code{background:#f2f2f2;padding:2px 5px;border-radius:4px}</style></head><body><div class="box"><h1>Atreyu EPUB Studio · Diagnóstico cPanel</h1><div class="banner"><?php echo $ok ? '<span class="ok">Entorno básico compatible.</span>' : '<span class="bad">Hay uno o más requisitos que corregir.</span>'; ?></div><table><thead><tr><th>Comprobación</th><th>Resultado</th><th>Estado</th></tr></thead><tbody><?php foreach($checks as $c){echo '<tr><td>'.htmlspecialchars($c[0],ENT_QUOTES,'UTF-8').'</td><td>'.htmlspecialchars((string)$c[1],ENT_QUOTES,'UTF-8').'</td><td class="'.($c[2]?'ok':'bad').'">'.($c[2]?'OK':'FALLO').'</td></tr>';} ?></tbody></table><p>Si la aplicación sigue mostrando HTTP 500 con todos los controles en OK, revise en cPanel <strong>Errors / Errores</strong> y copie aquí la última línea correspondiente a esta aplicación.</p><p><strong>Importante:</strong> después de resolver el problema puede eliminar <code>diagnostico.php</code>.</p></div></body></html>