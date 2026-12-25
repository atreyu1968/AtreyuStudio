<?php
declare(strict_types=1);
require_once __DIR__.'/EditorialPreflight.php';

function kindle_path(string $relative, array $folders): string {
    foreach ($folders as $folder) {
        $base = realpath(STORAGE_DIR.'/'.$folder);
        if ($base === false || !str_starts_with($relative, "storage/$folder/")) continue;
        $path = realpath(LIBRARY_BASE.'/'.$relative);
        if ($path && dirname($path) === $base && is_file($path)) return $path;
    }
    throw new RuntimeException('No se encuentra el archivo de la biblioteca. Comprueba la sincronización.');
}

function kindle_check(string $file, string $mode): void {
    $result = epub_preflight($file, $mode);
    if (!$result['ok']) throw new RuntimeException(implode(' ', $result['errors']));
}

// Work on a private copy of an Atreyu build. Never reconstruct from the current manuscript.
function kindle_cover(string $file, string $image): void {
    $info = @getimagesize($image);
    $mime = $info['mime'] ?? '';
    $ext = ['image/jpeg'=>'jpg','image/png'=>'png'][$mime] ?? '';
    if (!$ext || filesize($image)>MAX_IMAGE_BYTES || $info[0]*$info[1]>50000000)
        throw new RuntimeException('Utiliza una portada JPG o PNG de hasta 20 MB y 50 megapíxeles.');
    $zip = new ZipArchive();
    if ($zip->open($file)!==true) throw new RuntimeException('No se pudo abrir la copia del EPUB.');
    try {
        $path = 'OEBPS/package.opf';
        $doc = epub_xml((string)$zip->getFromName($path), $path);
        $ns = 'http://www.idpf.org/2007/opf';
        $manifest = $doc->getElementsByTagNameNS($ns,'manifest')->item(0);
        $spine = $doc->getElementsByTagNameNS($ns,'spine')->item(0);
        $metadata = $doc->getElementsByTagNameNS($ns,'metadata')->item(0);
        if (!$manifest || !$spine || !$metadata) throw new RuntimeException('Paquete de Atreyu incompleto.');
        foreach ($metadata->getElementsByTagNameNS($ns,'meta') as $meta) {
            if ($meta->getAttribute('property')==='dcterms:modified') $meta->textContent=gmdate('Y-m-d\TH:i:s\Z');
        }
        $meta=$metadata->appendChild($doc->createElementNS($ns,'meta'));
        $meta->setAttribute('name','cover');
        $meta->setAttribute('content','cover-image');
        foreach (['cover-image'=>["images/cover.$ext",$mime], 'cover'=>['text/cover.xhtml','application/xhtml+xml']] as $id=>[$href,$type]) {
            if ($zip->locateName('OEBPS/'.$href)!==false || (new DOMXPath($doc))->query("//*[@id='$id']")->length)
                throw new RuntimeException('El EPUB ya contiene una portada.');
            $item=$manifest->appendChild($doc->createElementNS($ns,'item'));
            $item->setAttribute('id',$id);
            $item->setAttribute('href',$href);
            $item->setAttribute('media-type',$type);
            if ($id==='cover-image') $item->setAttribute('properties',$id);
        }
        $ref=$doc->createElementNS($ns,'itemref');
        $ref->setAttribute('idref','cover');
        $spine->insertBefore($ref,$spine->firstChild);
        $page='<html xmlns="http://www.w3.org/1999/xhtml"><head><title>Portada</title>'
            .'<style>html,body{margin:0;height:100%;text-align:center}img{width:100%;height:100%;object-fit:contain}</style>'
            .'</head><body><img alt="Portada" src="../images/cover.'.$ext.'"/></body></html>';
        if (!$zip->addFile($image,"OEBPS/images/cover.$ext") || !$zip->addFromString('OEBPS/text/cover.xhtml',$page)
            || !$zip->addFromString($path,$doc->saveXML())) throw new RuntimeException('No se pudo integrar la portada.');
    } finally {
        if (!$zip->close()) throw new RuntimeException('No se pudo cerrar el EPUB.');
    }
    kindle_check($file,'final');
}

function kindle_converter(): string {
    $paths = [getenv('ATREYU_EBOOK_CONVERT') ?: ''];
    if (PHP_OS_FAMILY==='Windows') {
        foreach (['ProgramW6432','ProgramFiles','ProgramFiles(x86)'] as $key)
            if (getenv($key)) $paths[]=getenv($key).'/Calibre2/ebook-convert.exe';
    } else {
        $paths=array_merge($paths,['/usr/bin/ebook-convert','/usr/local/bin/ebook-convert','/opt/calibre/ebook-convert']);
    }
    if (function_exists('proc_open') && function_exists('proc_get_status') && function_exists('proc_terminate') && function_exists('proc_close'))
        foreach ($paths as $p) if ($p && @is_file($p) && @is_executable($p)) return $p;
    throw new RuntimeException('AZW3 requiere Calibre en el equipo que ejecuta Atreyu y permiso de PHP para ejecutar ebook-convert. Puedes seguir descargando EPUB.');
}

function kindle_azw3(string $input, string $output): void {
    $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $proc=@proc_open([kindle_converter(),$input,$output],[
        0=>['file',$null,'r'],1=>['file',$null,'w'],2=>['file',$null,'w']
    ],$pipes,dirname($input),null,['bypass_shell'=>true]);
    if (!is_resource($proc)) throw new RuntimeException('No se pudo iniciar Calibre.');
    try {
        $end=microtime(true)+120;
        while (($status=proc_get_status($proc))['running']) {
            if (microtime(true)>$end) {
                proc_terminate($proc,9);
                throw new RuntimeException('La conversión ha superado los dos minutos.');
            }
            usleep(100000);
        }
    } finally { proc_close($proc); }
    $header=@file_get_contents($output,false,null,0,100);
    if ($status['exitcode']!==0 || !$header || substr($header,60,8)!=='BOOKMOBI')
        throw new RuntimeException('Calibre no pudo crear el AZW3. Comprueba la instalación y el EPUB.');
}

function kindle_export(): void {
    require_auth();
    check_csrf();
    if ($_SERVER['REQUEST_METHOD']!=='POST') json_response(['ok'=>false,'error'=>'Se requiere POST.'],405);
    $dir=sys_get_temp_dir().'/atreyu-'.bin2hex(random_bytes(12));
    $input=$dir.'/edition.epub';
    $output=$dir.'/edition.azw3';
    try {
        $db=load_db();
        $build=find_record($db['builds'],(string)($_POST['id']??''));
        $format=$_POST['format']??'';
        $kdp=($build['mode']??'')==='kdp';
        if (!$build || !($format==='azw3' || ($kdp && $format==='epub'))) throw new RuntimeException('Edición o formato incorrecto.');
        $source=kindle_path($build['path'],['epubs']);
        if (!mkdir($dir,0700) || !copy($source,$input)) throw new RuntimeException('No se pudo crear una copia temporal.');
        kindle_check($input,$build['mode']);
        if ($kdp) {
            $upload=$_FILES['cover']??null;
            if ($upload && $upload['error']!==UPLOAD_ERR_NO_FILE) {
                if ($upload['error']!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) throw new RuntimeException('Error al subir la portada.');
                $image=$upload['tmp_name'];
            } elseif (($_POST['cover_mode']??'')==='saved') {
                $project=find_record($db['projects'],$build['project_id']);
                $rel=$project['cover_file']??'';
                foreach ($db['print_packages']??[] as $pkg)
                    if (($pkg['build_id']??'')===$build['id'] && !empty($pkg['front_cover'])) { $rel=$pkg['front_cover']; break; }
                if (!$rel) throw new RuntimeException('No hay portada guardada. Selecciona una imagen.');
                $image=kindle_path($rel,['covers','print-covers']);
            } elseif ($format==='epub' || ($_POST['cover_mode']??'')!=='none') throw new RuntimeException('Selecciona una portada.');
            if (isset($image)) kindle_cover($input,$image);
        }
        if ($format==='azw3') kindle_azw3($input,$output);
        $file=$format==='epub'?$input:$output;
        $name=clean_filename($build['title'].' - '.$build['author'].' - Final.'.$format);
        header('Content-Type: '.($format==='epub'?'application/epub+zip':'application/vnd.amazon.ebook'));
        header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($name));
        header('Cache-Control: no-store');
        header('Content-Length: '.filesize($file));
        readfile($file);
    } catch (Throwable $e) {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode(['ok'=>false,'error'=>$e instanceof RuntimeException?$e->getMessage():'No se pudo exportar la edición.']);
    } finally {
        @unlink($input);
        @unlink($output);
        @rmdir($dir);
    }
    exit;
}
