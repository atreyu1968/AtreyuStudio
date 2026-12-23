<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
require_once __DIR__.'/SimpleZip.php';
require_once __DIR__.'/MarkdownBook.php';
require_once __DIR__.'/EditorialPreflight.php';

final class EpubBuilder {
    private array $lang;
    private string $language;
    private array $publisher;
    private MarkdownBook $book;
    private string $title;
    private string $author;
    private int $year;
    private string $website;
    private string $mode;
    private ?string $coverPath;
    private string $uuid;
    private string $legalNoticeMode;
    private string $legalNoticeCustom;

    public function __construct(MarkdownBook $book, array $publisher, array $opts) {
        $langs=app_languages();
        $this->language=$opts['language'] ?? $book->language ?? 'es';
        if(!isset($langs[$this->language])) $this->language='es';
        $this->lang=$langs[$this->language];
        $this->publisher=$publisher;
        $this->book=$book;
        $this->title=trim((string)($opts['title'] ?? $book->title));
        $this->author=trim((string)($opts['author'] ?? $book->author));
        $this->year=(int)($opts['year'] ?? date('Y'));
        $this->website=safe_url($opts['website'] ?? '');
        $this->mode=($opts['mode'] ?? 'kdp')==='final'?'final':'kdp';
        $this->coverPath=($this->mode==='final' && !empty($opts['cover_path']))?$opts['cover_path']:null;
        $this->uuid=self::uuid4();
        $allowedLegal=['fiction','historical','none','custom'];
        $this->legalNoticeMode=(string)($opts['legal_notice_mode'] ?? '');
        if(!in_array($this->legalNoticeMode,$allowedLegal,true)) throw new RuntimeException('Debe seleccionar expresamente la naturaleza de la obra.');
        $this->legalNoticeCustom=trim((string)($opts['legal_notice_custom'] ?? ''));
        if($this->legalNoticeMode==='custom' && $this->legalNoticeCustom==='') throw new RuntimeException('La declaración legal personalizada está vacía.');
        if($this->title==='') throw new RuntimeException('No se ha determinado el título.');
        if($this->author==='') throw new RuntimeException('No se ha determinado el autor.');
        if($this->year<1900 || $this->year>2200) throw new RuntimeException('Año de publicación no válido.');
    }

    public static function uuid4(): string {
        $d=random_bytes(16); $d[6]=chr((ord($d[6])&0x0f)|0x40); $d[8]=chr((ord($d[8])&0x3f)|0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));
    }
    private static function x(string $s): string { return htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8'); }

    private function xhtml(string $title, string $body, string $bodyClass='', string $cssHref='../css/editorial.css'): string {
        $class=$bodyClass!==''?' class="'.self::x($bodyClass).'"':'';
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".
        '<!DOCTYPE html>'."\n".
        '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" lang="'.self::x($this->language).'" xml:lang="'.self::x($this->language).'">'.
        '<head><meta charset="UTF-8"/><title>'.self::x($title).'</title><link rel="stylesheet" type="text/css" href="'.self::x($cssHref).'"/></head>'.
        '<body'.$class.'>'.$body.'</body></html>';
    }

    private function css(): string {
        return <<<'CSS'
html{-webkit-text-size-adjust:100%}body{margin:0;padding:0;line-height:1.3;font-family:Georgia,"Times New Roman",serif}p{margin:0 0 .58em;text-indent:0}.title-page,.copyright-page,.half-title-page,.thanks-page{page-break-before:always;break-before:page}.book-title{font-family:"Helvetica Neue",Arial,sans-serif;font-size:1.85rem;letter-spacing:.22rem;line-height:1.2;margin:4.6em 10% 0;text-align:center;text-transform:uppercase}.book-author{font-family:"Helvetica Neue",Arial,sans-serif;font-size:1.4rem;line-height:1.2;margin:1.8em 15% 0;text-align:center}.publisher{font-size:1rem;font-weight:700;margin:4.8em 0 1.2em;text-align:center}.logo-wrap{text-align:center}.publisher-logo{display:inline-block;width:24%;max-width:150px;min-width:90px;height:auto;margin-top:1.5em}.copyright-page{font-size:.86rem;line-height:1.35;margin:3em 8%;text-align:center}.copyright-page p{margin-bottom:1em}.toc-title,.half-title,.thanks-title{font-family:"Helvetica Neue",Arial,sans-serif;font-size:2rem;line-height:1.2;margin:3em 10% 1.8em;text-align:center;text-transform:uppercase}.half-author{text-align:center;font-family:"Helvetica Neue",Arial,sans-serif;font-size:1.3rem;font-style:italic;margin-top:.9em}.contents-list{list-style:none;margin:0 8%;padding:0}.contents-list li{margin:.65em 0}.contents-list a{text-decoration:none;color:inherit}.chapter{page-break-before:always;break-before:page}.chapter-title{font-family:"Helvetica Neue",Arial,sans-serif;font-size:2.25rem;line-height:1.2;margin:2.4em 10% 0;text-align:center;text-transform:uppercase}.chapter-subtitle{font-family:"Helvetica Neue",Arial,sans-serif;font-size:1.25rem;font-style:italic;line-height:1.2;margin:.9em 15% 0;text-align:center}.chapter-meta,.chapter-date,.chapter-location{line-height:1.2;margin:.35em 8% 0;text-align:center;font-style:italic}.chapter-meta-block{margin-top:1.1em}.chapter-meta-block+.first-paragraph,.chapter-meta-block~.first-paragraph{margin-top:4.4em}.first-paragraph{margin-top:4.4em}.part-page{page-break-before:always;break-before:page;text-align:center;margin:0 10%}.part-title{font-family:"Helvetica Neue",Arial,sans-serif;font-size:2.5rem;line-height:1.2;margin:5.2em 0 0;text-transform:uppercase;letter-spacing:.08em}.part-subtitle{font-family:"Helvetica Neue",Arial,sans-serif;font-size:1.35rem;font-style:italic;line-height:1.3;margin:1.2em 5% 0}.part-page .first-paragraph{margin-top:2.4em}.part-page p{text-align:center}.dropcap{float:left;font-size:5em;line-height:1;margin:-.17em .1em -.2em 0}.scene-break{margin:1.9em 0;text-align:center;letter-spacing:.25em}blockquote{margin:1em 8%}.minor-heading{font-family:"Helvetica Neue",Arial,sans-serif;font-size:1.2rem;text-align:center;margin:1.4em 10% 1em}ul,ol{margin:1em 8%;padding-left:1.3em}li{margin:.35em 0}.thanks-page{margin:0 10%;text-align:center}.thanks-page p{margin-bottom:1.2em}.thanks-page a{word-break:break-word}img{max-width:100%;height:auto}.cover-page{margin:0;padding:0;text-align:center}.cover-image{display:block;max-width:100%;max-height:100vh;margin:0 auto}
CSS;
    }

    private function legalNoticeParagraph(): string {
        if($this->legalNoticeMode==='none') return '';
        if($this->legalNoticeMode==='custom') return $this->legalNoticeCustom;
        if($this->legalNoticeMode==='historical') {
            switch($this->language){
                case 'it': return 'Questa è un’opera di narrativa storica. Alcuni personaggi, luoghi ed eventi si basano su persone e fatti storici reali; dialoghi, scene private, pensieri, cronologie condensate e determinati personaggi o situazioni sono stati ricreati o romanzati a fini narrativi.';
                case 'pt': return 'Esta é uma obra de ficção histórica. Algumas personagens, lugares e acontecimentos baseiam-se em pessoas e factos históricos reais; diálogos, cenas privadas, pensamentos, cronologias condensadas e determinadas personagens ou situações foram recriados ou ficcionados para fins narrativos.';
                case 'en': return 'This is a work of historical fiction. Some characters, places and events are based on real historical people and events; dialogue, private scenes, thoughts, compressed chronologies and certain characters or situations have been recreated or fictionalized for narrative purposes.';
                case 'fr': return 'Ceci est une œuvre de fiction historique. Certains personnages, lieux et événements s’appuient sur des personnes et des faits historiques réels ; les dialogues, scènes privées, pensées, chronologies condensées ainsi que certains personnages ou situations ont été recréés ou romancés à des fins narratives.';
                case 'de': return 'Dies ist ein Werk historischer Fiktion. Einige Figuren, Orte und Ereignisse beruhen auf realen historischen Personen und Begebenheiten; Dialoge, private Szenen, Gedanken, verdichtete Chronologien sowie bestimmte Figuren oder Situationen wurden zu erzählerischen Zwecken rekonstruiert oder fiktionalisiert.';
                default: return 'Esta es una obra de ficción histórica. Algunos personajes, lugares y acontecimientos se basan en personas y hechos históricos reales; los diálogos, escenas privadas, pensamientos, cronologías condensadas y determinados personajes o situaciones han sido recreados o ficcionalizados con fines narrativos.';
            }
        }
        switch($this->language){
            case 'it': return 'I personaggi e gli eventi presentati in questo libro sono frutto di fantasia. Qualsiasi somiglianza con persone reali, vive o decedute, è puramente casuale.';
            case 'pt': return 'As personagens e os acontecimentos apresentados neste livro são fictícios. Qualquer semelhança com pessoas reais, vivas ou falecidas, é mera coincidência.';
            case 'en': return 'The characters and events presented in this book are fictional. Any resemblance to real persons, living or dead, is purely coincidental.';
            case 'fr': return 'Les personnages et les événements présentés dans ce livre sont fictifs. Toute ressemblance avec des personnes réelles, vivantes ou décédées, est purement fortuite.';
            case 'de': return 'Die in diesem Buch dargestellten Figuren und Ereignisse sind fiktiv. Ähnlichkeiten mit realen lebenden oder verstorbenen Personen sind rein zufällig.';
            default: return 'Los personajes y acontecimientos que se presentan en este libro son ficticios. Cualquier similitud con personas reales, vivas o fallecidas, es una coincidencia.';
        }
    }

    private function legalText(): array {
        $holder=$this->publisher['copyright_holder'] ?? '';
        $pub=$this->publisher['name'] ?? '';
        $year=$this->year;
        $notice=$this->legalNoticeParagraph();
        switch ($this->language) {
            case 'it': $base=["Copyright © $year $holder","Tutti i diritti riservati."]; $tail=["Nessuna parte di questo libro può essere riprodotta, archiviata o trasmessa con qualsiasi mezzo senza l’autorizzazione espressa del titolare dei diritti.","Edizione digitale: $pub."]; break;
            case 'pt': $base=["Direitos de autor © $year $holder","Todos os direitos reservados."]; $tail=["Nenhuma parte deste livro pode ser reproduzida, armazenada ou transmitida por qualquer meio sem autorização expressa do titular dos direitos.","Edição digital: $pub."]; break;
            case 'en': $base=["Copyright © $year $holder","All rights reserved."]; $tail=["No part of this book may be reproduced, stored or transmitted by any means without the express permission of the copyright holder.","Digital edition: $pub."]; break;
            case 'fr': $base=["Droits d’auteur © $year $holder","Tous droits réservés."]; $tail=["Aucune partie de ce livre ne peut être reproduite, stockée ou transmise par quelque moyen que ce soit sans l’autorisation expresse du titulaire des droits.","Édition numérique : $pub."]; break;
            case 'de': $base=["Urheberrecht © $year $holder","Alle Rechte vorbehalten."]; $tail=["Kein Teil dieses Buches darf ohne ausdrückliche Genehmigung des Rechteinhabers vervielfältigt, gespeichert oder auf irgendeine Weise übertragen werden.","Digitale Ausgabe: $pub."]; break;
            default: $base=["Derechos de autor © $year $holder","Todos los derechos reservados."]; $tail=["Ninguna parte de este libro puede ser reproducida, almacenada ni transmitida por cualquier medio sin el permiso expreso del titular de los derechos.","Edición digital: $pub."]; break;
        }
        if($notice!=='') $base[]=$notice;
        return array_merge($base,$tail);
    }

    private function endTexts(): array {
        $defaults=default_end_texts()[$this->language] ?? default_end_texts()['es'];
        $custom=$this->publisher['texts'][$this->language] ?? [];
        return array_merge($defaults,is_array($custom)?array_filter($custom,function($v){ return trim((string)$v)!==''; }):[]);
    }

    private function detectImageMime(string $path): array {
        $info=@getimagesize($path); if(!$info) throw new RuntimeException('La imagen no es válida.');
        $mime=$info['mime'] ?? '';
        if ($mime==='image/jpeg') return ['jpg','image/jpeg'];
        if ($mime==='image/png') return ['png','image/png'];
        if ($mime==='image/webp') return ['webp','image/webp'];
        throw new RuntimeException('Formato de imagen no admitido: '.$mime);
    }

    public function build(string $outputPath): array {
        $zip=new SimpleZip();
        $zip->add('mimetype','application/epub+zip',false);
        $zip->add('META-INF/container.xml','<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');
        $zip->add('OEBPS/css/editorial.css',$this->css());

        $manifest=[]; $spine=[]; $toc=[]; $play=1;
        // Every publication resource referenced by content documents must be declared in OPF.
        $manifest[]=['id'=>'css','href'=>'css/editorial.css','type'=>'text/css','props'=>''];
        $manifest[]=['id'=>'nav','href'=>'nav.xhtml','type'=>'application/xhtml+xml','props'=>'nav'];
        $manifest[]=['id'=>'ncx','href'=>'toc.ncx','type'=>'application/x-dtbncx+xml','props'=>''];
        foreach([['title','text/title.xhtml'],['copyright','text/copyright.xhtml'],['contents','text/contents.xhtml'],['half','text/half-title.xhtml'],['thanks','text/thanks.xhtml']] as $i){$manifest[]=['id'=>$i[0],'href'=>$i[1],'type'=>'application/xhtml+xml','props'=>''];}

        $logoRef='';
        $logoPath=$this->publisher['logo'] ?? '';
        if($logoPath){
            $abs=(substr($logoPath,0,7)==='assets/')?__DIR__.'/'.$logoPath:LIBRARY_BASE.'/'.ltrim($logoPath,'/');
            if(is_file($abs)){
                [$ext,$mime]=$this->detectImageMime($abs); $name='images/publisher-logo.'.$ext;
                $zip->add('OEBPS/'.$name,(string)file_get_contents($abs));
                $manifest[]=['id'=>'publisher-logo','href'=>$name,'type'=>$mime,'props'=>''];
                $logoRef='../'.$name;
            }
        }

        $coverItem=null;
        if($this->coverPath && is_file($this->coverPath)){
            [$ext,$mime]=$this->detectImageMime($this->coverPath); $name='images/cover.'.$ext;
            $zip->add('OEBPS/'.$name,(string)file_get_contents($this->coverPath));
            $manifest[]=['id'=>'cover-image','href'=>$name,'type'=>$mime,'props'=>'cover-image'];
            $manifest[]=['id'=>'cover','href'=>'text/cover.xhtml','type'=>'application/xhtml+xml','props'=>''];
            $coverBody='<div class="cover-page"><img class="cover-image" src="../'.$name.'" alt="'.self::x($this->title).'"/></div>';
            $zip->add('OEBPS/text/cover.xhtml',$this->xhtml($this->title,$coverBody,'cover-page'));
            $spine[]='cover'; $coverItem='cover';
        }

        $titleBody='<section class="title-page"><h1 class="book-title">'.self::x($this->title).'</h1><p class="book-author">'.self::x($this->author).'</p><p class="publisher">'.self::x($this->publisher['name']??'').'</p>'.($logoRef?'<div class="logo-wrap"><img class="publisher-logo" src="'.self::x($logoRef).'" alt="'.self::x($this->publisher['name']??'Editorial').'"/></div>':'').'</section>';
        $zip->add('OEBPS/text/title.xhtml',$this->xhtml($this->title,$titleBody,'title-page'));
        $spine[]='title';

        $legal=''; foreach($this->legalText() as $p)$legal.='<p>'.self::x($p).'</p>';
        $zip->add('OEBPS/text/copyright.xhtml',$this->xhtml($this->lang['copyright'],'<section class="copyright-page">'.$legal.'</section>','copyright-page'));
        $spine[]='copyright';

        $sectionFiles=[];
        foreach($this->book->sections as $idx=>$section){
            $num=$idx+1; $id='sec'.str_pad((string)$num,3,'0',STR_PAD_LEFT); $file='text/section-'.str_pad((string)$num,3,'0',STR_PAD_LEFT).'.xhtml';
            $type=(string)($section['type']??'section');
            $metaHtml='';
            foreach(($section['meta']??[]) as $meta){
                $kind=($meta['kind']??'')==='date'?'chapter-date':'chapter-location';
                $metaHtml.='<p class="'.$kind.'"><em>'.self::x((string)($meta['text']??'')).'</em></p>';
            }
            if($metaHtml!=='') $metaHtml='<div class="chapter-meta-block">'.$metaHtml.'</div>';
            if($type==='part'){
                $heading='<h1 class="part-title">'.self::x($section['title']).'</h1>';
                if(!empty($section['subtitle']))$heading.='<h2 class="part-subtitle">'.self::x($section['subtitle']).'</h2>';
                $body='<section class="part-page" epub:type="part" id="'.$id.'">'.$heading.$metaHtml.$section['html'].'</section>';
                $bodyClass='part-page';
            } else {
                $heading='<h1 class="chapter-title">'.self::x($section['title']).'</h1>';
                if(!empty($section['subtitle']))$heading.='<h2 class="chapter-subtitle">'.self::x($section['subtitle']).'</h2>';
                $body='<section class="chapter" id="'.$id.'">'.$heading.$metaHtml.$section['html'].'</section>';
                $bodyClass='chapter';
            }
            $zip->add('OEBPS/'.$file,$this->xhtml($section['title'],$body,$bodyClass));
            $manifest[]=['id'=>$id,'href'=>$file,'type'=>'application/xhtml+xml','props'=>'']; $spine[]=$id;
            $sectionFiles[]=['id'=>$id,'href'=>$file,'title'=>$section['title'],'type'=>$type];
            $toc[]=['title'=>$section['title'],'href'=>$file.'#'.$id,'play'=>$play++,'type'=>$type];
        }

        $thanks=$this->endTexts();
        $thanksBody='<section class="thanks-page"><h1 class="thanks-title">'.self::x($this->lang['thanks_title']).'</h1><p>'.self::x($thanks['thanks']).'</p><p>'.self::x($thanks['review']).'</p>';
        if($this->website!=='') $thanksBody.='<p>'.self::x($thanks['web']).'</p><p><a href="'.self::x($this->website).'">'.self::x($this->website).'</a></p>';
        $thanksBody.='</section>';
        $zip->add('OEBPS/text/thanks.xhtml',$this->xhtml($this->lang['thanks_title'],$thanksBody,'thanks-page'));
        $spine[]='thanks'; $toc[]=['title'=>$this->lang['thanks_title'],'href'=>'text/thanks.xhtml','play'=>$play++];

        $contents='<section><h1 class="toc-title">'.self::x($this->lang['contents']).'</h1><ol class="contents-list">';
        foreach($toc as $e)$contents.='<li><a href="../'.self::x($e['href']).'">'.self::x($e['title']).'</a></li>';
        $contents.='</ol></section>';
        $zip->add('OEBPS/text/contents.xhtml',$this->xhtml($this->lang['contents'],$contents));
        $spine=array_values(array_filter($spine,function($x){ return $x!=='contents'; }));
        array_splice($spine,$coverItem?3:2,0,['contents']);

        $half='<section class="half-title-page"><h1 class="half-title">'.self::x($this->title).'</h1><p class="half-author">'.self::x($this->author).'</p></section>';
        $zip->add('OEBPS/text/half-title.xhtml',$this->xhtml($this->title,$half,'half-title-page'));
        $pos=array_search('contents',$spine,true); array_splice($spine,$pos+1,0,['half']);

        $nav='<nav epub:type="toc" id="toc"><h1>'.self::x($this->lang['contents']).'</h1><ol>';
        foreach($toc as $e)$nav.='<li><a href="'.self::x($e['href']).'">'.self::x($e['title']).'</a></li>';
        $nav.='</ol></nav><nav epub:type="landmarks"><h2>Landmarks</h2><ol><li><a epub:type="titlepage" href="text/title.xhtml">'.self::x($this->lang['title_page']).'</a></li><li><a epub:type="toc" href="text/contents.xhtml">'.self::x($this->lang['contents']).'</a></li>'.($sectionFiles?'<li><a epub:type="bodymatter" href="'.self::x($sectionFiles[0]['href']).'">'.self::x($sectionFiles[0]['title']).'</a></li>':'').'</ol></nav>';
        $zip->add('OEBPS/nav.xhtml',$this->xhtml($this->lang['contents'],$nav,'','css/editorial.css')); 

        $ncx='<?xml version="1.0" encoding="UTF-8"?><ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1"><head><meta name="dtb:uid" content="urn:uuid:'.self::x($this->uuid).'"/></head><docTitle><text>'.self::x($this->title).'</text></docTitle><navMap>';
        foreach($toc as $e)$ncx.='<navPoint id="navPoint-'.$e['play'].'" playOrder="'.$e['play'].'"><navLabel><text>'.self::x($e['title']).'</text></navLabel><content src="'.self::x($e['href']).'"/></navPoint>';
        $ncx.='</navMap></ncx>';
        $zip->add('OEBPS/toc.ncx',$ncx);

        $modified=gmdate('Y-m-d\TH:i:s\Z');
        $rights=$this->legalText()[0].'. '.$this->legalText()[1];
        $opf='<?xml version="1.0" encoding="UTF-8"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="bookid" xml:lang="'.self::x($this->language).'"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="bookid">urn:uuid:'.self::x($this->uuid).'</dc:identifier><dc:title>'.self::x($this->title).'</dc:title><dc:creator>'.self::x($this->author).'</dc:creator><dc:language>'.self::x($this->language).'</dc:language><dc:publisher>'.self::x($this->publisher['name']??'').'</dc:publisher><dc:rights>'.self::x($rights).'</dc:rights><meta property="dcterms:modified">'.$modified.'</meta><meta property="rendition:layout">reflowable</meta><meta property="rendition:orientation">auto</meta><meta property="rendition:spread">auto</meta></metadata><manifest>';
        foreach($manifest as $m)$opf.='<item id="'.self::x($m['id']).'" href="'.self::x($m['href']).'" media-type="'.self::x($m['type']).'"'.($m['props']?' properties="'.self::x($m['props']).'"':'').'/>';
        $opf.='</manifest><spine toc="ncx">'; foreach($spine as $id)$opf.='<itemref idref="'.self::x($id).'"/>'; $opf.='</spine></package>';
        $zip->add('OEBPS/package.opf',$opf);
        $zip->save($outputPath);

        $report=$this->validate($outputPath,count($sectionFiles),(bool)$coverItem);
        $independent=epub_preflight($outputPath,$this->mode);
        $report['independent']=$independent;$report['ok']=$report['ok']&&$independent['ok'];
        $report['errors']=array_merge($report['errors'],$independent['errors']);
        if(!$report['ok']){@unlink($outputPath);throw new RuntimeException('EPUB no válido: '.implode(' · ',$report['errors']));}
        return ['uuid'=>$this->uuid,'sections'=>count($sectionFiles),'report'=>$report,'filename'=>basename($outputPath)];
    }

    private function validate(string $path,int $sections,bool $hasCover): array {
        $errors=[];$warnings=[];
        if(!is_file($path)||filesize($path)<2000)$errors[]='El archivo EPUB no se generó correctamente.';
        $bytes=(string)@file_get_contents($path);
        if(substr($bytes,0,4)!=="PK\x03\x04")$errors[]='La cabecera ZIP no es válida.';
        if(strpos(substr($bytes,0,120),'mimetype')===false)$errors[]='mimetype no es la primera entrada ZIP.';
        if($sections<1)$warnings[]='No se detectaron capítulos o secciones narrativas.';
        if($this->mode==='final'&&!$hasCover)$errors[]='Se solicitó EPUB final pero no se incorporó una portada válida.';
        if($this->mode==='kdp'&&$hasCover)$errors[]='La versión KDP no debe incluir portada comercial.';
        return ['ok'=>count($errors)===0,'errors'=>$errors,'warnings'=>$warnings,'checks'=>[
            'EPUB 3 reflowable','mimetype primero y sin compresión','OPF con UUID propio','NAV EPUB 3 con ruta CSS válida','CSS declarado en el manifiesto OPF','NCX de compatibilidad','XHTML independiente por sección','portadillas de partes conservadas','fechas/localizaciones separadas de la capitular','CSS único','copyright del titular configurado','página final de agradecimiento y reseña honesta','idioma y editorial vinculados','portada '.($this->mode==='final'?'incluida':'excluida para KDP')
        ]];
    }
}
