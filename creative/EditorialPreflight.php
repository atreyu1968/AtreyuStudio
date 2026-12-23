<?php
declare(strict_types=1);
// Structural EPUB validation, independent of the generator's internal assertions.
function epub_xml(string $xml,string $file):DOMDocument {
    $previous=libxml_use_internal_errors(true);
    try{$doc=new DOMDocument();if(!$doc->loadXML($xml,LIBXML_NONET))throw new RuntimeException('XML inválido: '.$file);return $doc;}
    finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
}
function epub_resolve(string $base,string $href):array{
    $parts=explode('#',$href,2);$path=rawurldecode($parts[0]);$fragment=rawurldecode($parts[1]??'');
    if($path==='')return [$base,$fragment];
    if(str_contains($path,'\\')||str_starts_with($path,'/'))throw new RuntimeException('Ruta EPUB inválida.');
    $stack=explode('/',dirname($base));foreach(explode('/',$path) as $p){if($p==='.'||$p==='')continue;if($p==='..'){if(!$stack)throw new RuntimeException('Ruta fuera del EPUB.');array_pop($stack);}else $stack[]=$p;}
    return [implode('/',$stack),$fragment];
}
function epub_preflight(string $path,string $mode):array{
    if(!class_exists('ZipArchive')||!class_exists('DOMDocument'))return ['ok'=>false,'errors'=>['Se requieren las extensiones PHP ZIP y DOM para comprobar el EPUB.'],'checks'=>[]];
    $zip=new ZipArchive();if($zip->open($path)!==true)return ['ok'=>false,'errors'=>['No se pudo abrir el EPUB.'],'checks'=>[]];
    $errors=[];$checks=[];
    try{
        $first=$zip->statIndex(0);
        if($first['name']!=='mimetype'||$first['comp_method']!==0||$zip->getFromIndex(0)!=='application/epub+zip')throw new RuntimeException('mimetype debe ser la primera entrada sin compresión.');
        $checks[]='mimetype correcto';
        $container=epub_xml((string)$zip->getFromName('META-INF/container.xml'),'container.xml');
        $rootfile=$container->getElementsByTagNameNS('*','rootfile')->item(0);
        $opfPath=$rootfile?$rootfile->getAttribute('full-path'):'';
        if($opfPath===''||$zip->locateName($opfPath)===false)throw new RuntimeException('No existe paquete OPF.');
        $opf=epub_xml((string)$zip->getFromName($opfPath),$opfPath);
        $items=[];$resources=[];$documents=[];$covers=0;$navs=0;
        foreach($opf->getElementsByTagNameNS('*','item') as $item){
            $id=$item->getAttribute('id');[$file]=epub_resolve($opfPath,$item->getAttribute('href'));
            if(!$id||isset($items[$id])||isset($resources[$file])||$zip->locateName($file)===false)throw new RuntimeException('Declaración de manifiesto inválida: '.$id);
            $items[$id]=$file;$resources[$file]=true;$props=preg_split('/\s+/',trim($item->getAttribute('properties')));
            if(in_array('cover-image',$props,true))$covers++;
            if(in_array('nav',$props,true))$navs++;
            if($item->getAttribute('media-type')==='application/xhtml+xml')$documents[$file]=epub_xml((string)$zip->getFromName($file),$file);
        }
        if($navs!==1||$covers!==($mode==='final'?1:0))throw new RuntimeException('Número de navegación/portadas incompatible con el modo.');
        foreach($opf->getElementsByTagNameNS('*','itemref') as $ref)if(!isset($items[$ref->getAttribute('idref')]))throw new RuntimeException('Spine contiene referencias inexistentes.');
        $checks[]='manifiesto, spine y navegación';
        foreach($documents as $file=>$doc)foreach($doc->getElementsByTagName('*') as $el)foreach(['href','src'] as $attr){
            if(!$el->hasAttribute($attr))continue;$href=$el->getAttribute($attr);
            if(preg_match('~^https?://~i',$href)&&$attr==='href')continue;
            [$target,$fragment]=epub_resolve($file,$href);
            if(!isset($resources[$target]))throw new RuntimeException('Enlace no declarado: '.$file.' → '.$href);
            if($fragment!==''&&isset($documents[$target])){
                $found=false;foreach($documents[$target]->getElementsByTagName('*') as $node)if($node->getAttribute('id')===$fragment){$found=true;break;}
                if(!$found)throw new RuntimeException('Ancla inexistente: '.$href);
            }
        }
        $checks[]='XHTML bien formado y vínculos internos válidos';
        $checks[]='portada según modo';
    }catch(Throwable $e){$errors[]=$e->getMessage();}finally{$zip->close();}
    return ['ok'=>!$errors,'errors'=>$errors,'checks'=>$checks];
}
