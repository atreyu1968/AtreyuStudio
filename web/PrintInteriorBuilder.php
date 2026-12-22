<?php
declare(strict_types=1);
require_once __DIR__.'/PrintTypography.php';

/**
 * PrintInteriorBuilder
 * --------------------
 * Pure-PHP, dependency-free print interior generator for text-heavy novels.
 * It deliberately targets the Atreyu standard KDP trim: 6 x 9 in, no bleed,
 * black ink. The same PDF interior can be used for paperback and hardcover.
 *
 * The page count returned by this class is the ACTUAL PDF page count. The
 * builder iterates the gutter margin according to KDP's page-count brackets
 * until pagination and gutter are stable, then pads an odd result with one
 * blank page so the final count is even (matching KDP's sheet logic).
 */
final class PrintInteriorBuilder {
    public const TRIM_W_PT = 432.0; // 6 in * 72
    public const TRIM_H_PT = 648.0; // 9 in * 72
    public const TRIM_W_MM = 152.4;
    public const TRIM_H_MM = 228.6;

    private MarkdownBook $book;
    private array $publisher;
    private array $opts;

    public function __construct(MarkdownBook $book, array $publisher, array $opts=[]) {
        $this->book=$book;
        $this->publisher=$publisher;
        $this->opts=$opts;
    }

    public function build(string $output): array {
        // Start at the smallest editorial margin, then only increase.
        // This guarantees a stable bracket even when repagination crosses 300/500/etc.
        $gutter=$this->gutterForPages(24);
        for($i=0;$i<6;$i++){
            $pages=$this->paginate($gutter);
            if(count($pages)%2!==0)$pages[]=['commands'=>'','number'=>null,'kind'=>'blank'];
            $next=$this->gutterForPages(count($pages));
            if($next<=$gutter+0.001)break;
            $gutter=$next;
        }
        if(count($pages)>828)throw new RuntimeException('El interior supera el límite de 828 páginas KDP. Divida el libro en volúmenes.');
        $pdf=new AtreyuSimplePdf(self::TRIM_W_PT,self::TRIM_H_PT);
        foreach($pages as $p)$pdf->addPage($p['commands']);
        // Write atomically: a failed generation cannot replace the previous PDF.
        $tmp=tempnam(dirname($output),'print-');
        if($tmp===false)throw new RuntimeException('No se pudo crear el archivo temporal de impresión.');
        try{$pdf->save($tmp);if(!rename($tmp,$output))throw new RuntimeException('No se pudo guardar el PDF interior.');}
        finally{if(is_file($tmp))@unlink($tmp);}
        return [
            'path'=>$output,
            'page_count'=>count($pages),
            'trim_width_mm'=>self::TRIM_W_MM,
            'trim_height_mm'=>self::TRIM_H_MM,
            'gutter_mm'=>round($gutter*25.4/72,1),
            'outer_margin_mm'=>15.2,
            'top_margin_mm'=>19.1,
            'bottom_margin_mm'=>19.1,
            'paper_size'=>'6x9',
            'bleed'=>false,
            'ink'=>'bw',
            'preflight'=>['status'=>'passed','pages'=>count($pages),'fonts_embedded'=>true,'checked'=>'glyph_bounds','engine'=>'1.6.4','alignment'=>$this->opts['alignment']??'justify','hyphenation'=>(bool)($this->opts['hyphenation']??true),'max_hyphens'=>(int)($this->opts['max_hyphens']??2),'widows'=>(bool)($this->opts['widows']??true)],
        ];
    }

    private function gutterForPages(int $pages): float {
        $mm=$pages<=150?15:($pages<=300?18:($pages<=500?20:($pages<=700?23:26)));
        return $mm*72/25.4;
    }

    private function paginate(float $gutter): array {
        $r=new AtreyuNovelPaginator(self::TRIM_W_PT,self::TRIM_H_PT,$gutter,43.0,54.0,54.0,$this->opts+['language'=>$this->book->language]);
        $title=(string)($this->opts['title']??$this->book->title);
        $author=(string)($this->opts['author']??$this->book->author);
        $year=(int)($this->opts['year']??date('Y'));
        $holder=(string)($this->publisher['copyright_holder']??'');
        $publisherName=(string)($this->publisher['name']??'');
        $website=(string)($this->opts['website']??'');
        $language=(string)($this->opts['language']??$this->book->language);

        // Front matter. Title starts on recto (page 1).
        $r->addTitlePage($title,$author,$publisherName);
        $r->addCopyrightPage($title,$author,$year,$holder,$publisherName,$this->legalNotice($language),$website,$language);

        // First narrative section should start on recto.
        $r->ensureRecto();
        $narrativeNumber=1;
        foreach($this->book->sections as $sec) {
            $type=(string)($sec['type']??'section');
            if($type==='part') {
                $r->ensureRecto();
                $r->addPartPage((string)($sec['title']??''),(string)($sec['subtitle']??''));
                $r->ensureRecto();
                continue;
            }
            $r->startSection((string)($sec['title']??''),(string)($sec['subtitle']??''),(array)($sec['meta']??[]),$narrativeNumber);
            $blocks=$this->rawToBlocks((string)($sec['raw']??''));
            foreach($blocks as $block) $r->addBlock($block);
            $narrativeNumber=$r->nextNarrativeNumber();
        }

        // Final editorial page, kept understated.
        $r->ensureRecto();
        $texts=$this->publisher['texts'][$language]??[];
        $thanks=(string)($texts['thanks']??'');
        $review=(string)($texts['review']??'');
        if($thanks!==''||$review!==''||$website!=='') $r->addThanksPage($thanks,$review,$website,$language);

        return $r->pages();
    }

    private function legalNotice(string $lang): string {
        $mode=(string)($this->opts['legal_notice_mode']??'none');
        $custom=trim((string)($this->opts['legal_notice_custom']??''));
        if($mode==='none') return '';
        if($mode==='custom') return $custom;
        if($mode==='historical') {
            $map=[
                'es'=>'Esta es una obra de ficción histórica. Algunos personajes, lugares y acontecimientos se basan en personas y hechos históricos reales; los diálogos, escenas privadas, pensamientos, cronologías condensadas y determinados personajes o situaciones han sido recreados o ficcionalizados con fines narrativos.',
                'it'=>'Questa è un’opera di narrativa storica. Alcuni personaggi, luoghi ed eventi si basano su persone e fatti storici reali; dialoghi, scene private, pensieri, cronologie condensate e determinati personaggi o situazioni sono stati ricreati o romanzati a fini narrativi.',
                'pt'=>'Esta é uma obra de ficção histórica. Algumas personagens, lugares e acontecimentos baseiam-se em pessoas e factos históricos reais; diálogos, cenas privadas, pensamentos, cronologias condensadas e determinadas personagens ou situações foram recriados ou ficcionalizados para fins narrativos.',
                'en'=>'This is a work of historical fiction. Some characters, places and events are based on real historical people and events; dialogue, private scenes, thoughts, compressed chronologies and certain characters or situations have been recreated or fictionalized for narrative purposes.',
                'fr'=>'Ceci est une œuvre de fiction historique. Certains personnages, lieux et événements s’appuient sur des personnes et des faits historiques réels ; les dialogues, scènes privées, pensées, chronologies condensées ainsi que certains personnages ou situations ont été recréés ou romancés à des fins narratives.',
                'de'=>'Dies ist ein Werk historischer Fiktion. Einige Figuren, Orte und Ereignisse beruhen auf realen historischen Personen und Begebenheiten; Dialoge, private Szenen, Gedanken, verdichtete Chronologien sowie bestimmte Figuren oder Situationen wurden zu erzählerischen Zwecken gestaltet oder fiktionalisiert.'
            ];
            return $map[$lang]??$map['es'];
        }
        $map=[
            'es'=>'Los personajes y acontecimientos presentados en esta obra son ficticios. Cualquier parecido con personas reales, vivas o fallecidas, es mera coincidencia.',
            'it'=>'I personaggi e gli eventi presentati in quest’opera sono fittizi. Qualsiasi somiglianza con persone reali, vive o morte, è puramente casuale.',
            'pt'=>'As personagens e os acontecimentos apresentados nesta obra são fictícios. Qualquer semelhança com pessoas reais, vivas ou falecidas, é mera coincidência.',
            'en'=>'The characters and events presented in this book are fictional. Any resemblance to real persons, living or dead, is purely coincidental.',
            'fr'=>'Les personnages et les événements présentés dans cet ouvrage sont fictifs. Toute ressemblance avec des personnes réelles, vivantes ou décédées, serait fortuite.',
            'de'=>'Die in diesem Werk dargestellten Figuren und Ereignisse sind fiktiv. Ähnlichkeiten mit realen lebenden oder verstorbenen Personen sind rein zufällig.'
        ];
        return $map[$lang]??$map['es'];
    }

    private function rawToBlocks(string $raw): array {
        $lines=preg_split('/\R/u',$raw)?:[];
        $blocks=[];$buf=[];
        $flush=function() use (&$blocks,&$buf){
            if(!$buf)return;
            $txt=trim(implode(' ',array_map('trim',$buf)));
            $buf=[];
            if($txt!=='')$blocks[]=['type'=>'p','text'=>MarkdownBook::stripInlineMarkdown($txt)];
        };
        foreach($lines as $line) {
            $t=trim($line);
            if($t===''){ $flush(); continue; }
            if(preg_match('/^(?:\*\s*\*\s*\*|\*{3,}|-{3,}|_{3,})$/u',$t)){ $flush();$blocks[]=['type'=>'scene','text'=>'* * *'];continue; }
            if(preg_match('/^#{1,6}\s+(.+)$/u',$t,$m)){ $flush();$blocks[]=['type'=>'heading','text'=>MarkdownBook::stripInlineMarkdown($m[1])];continue; }
            if(preg_match('/^>\s?(.*)$/u',$t,$m)){ $flush();$blocks[]=['type'=>'quote','text'=>MarkdownBook::stripInlineMarkdown($m[1])];continue; }
            if(preg_match('/^[-+•]\s+(.+)$/u',$t,$m)){ $flush();$blocks[]=['type'=>'bullet','text'=>MarkdownBook::stripInlineMarkdown($m[1])];continue; }
            $buf[]=$t;
        }
        $flush();
        return $blocks;
    }
}

final class AtreyuNovelPaginator {
    private float $w;private float $h;private float $gutter;private float $outer;private float $top;private float $bottom;
    private array $pages=[];private array $commands=[];private float $y=0;private int $physical=0;private bool $active=false;private ?int $displayNumber=null;private int $narrativeNumber=1;
    private bool $sectionFirstParagraph=true;
    private string $lang;private bool $justify;private int $maxHyphens;private bool $widows;
    private const SAFE=1.5; // typographic reserve for italic overhangs

    public function __construct(float $w,float $h,float $gutter,float $outer,float $top,float $bottom,array $opts=[]){
        $this->w=$w;$this->h=$h;$this->gutter=$gutter;$this->outer=$outer;$this->top=$top;$this->bottom=$bottom;
        $this->lang=(string)($opts['language']??'es');$this->justify=($opts['alignment']??'justify')==='justify';
        $this->maxHyphens=($opts['hyphenation']??true)?max(1,min(3,(int)($opts['max_hyphens']??2))):0;
        $this->widows=(bool)($opts['widows']??true);
    }
    public function pages(): array { $this->flushPage(); return $this->pages; }
    public function nextNarrativeNumber(): int { return $this->narrativeNumber; }

    private function margins(): array {
        $odd=($this->physical%2)===1;
        return $odd?['left'=>$this->gutter,'right'=>$this->outer]:['left'=>$this->outer,'right'=>$this->gutter];
    }
    private function contentWidth(): float {$m=$this->margins();return $this->w-$m['left']-$m['right'];}
    private function newPage(?int $display=null): void {
        $this->flushPage();$this->physical=count($this->pages)+1;$this->active=true;$this->commands=[];$this->displayNumber=$display;$this->y=$this->h-$this->top-12;
    }
    private function flushPage(): void {
        if(!$this->active)return;
        if($this->displayNumber!==null){$this->textCentered((string)$this->displayNumber,9,'roman',28,false);}
        $this->pages[]=['commands'=>implode("\n",$this->commands),'number'=>$this->displayNumber,'kind'=>'content'];
        $this->active=false;$this->commands=[];$this->displayNumber=null;
    }
    private function blankPage(): void {$this->newPage(null);$this->flushPage();}
    public function ensureRecto(): void {
        if($this->active)$this->flushPage();
        $next=count($this->pages)+1;
        if($next%2===0)$this->pages[]=['commands'=>'','number'=>null,'kind'=>'blank'];
    }

    public function addTitlePage(string $title,string $author,string $publisher): void {
        $this->newPage(null);$this->y=445;
        $this->textCentered($title,23,'bold',0,true,350);
        $this->y-=34;$this->textCentered($author,13,'roman',0,true,350);
        if($publisher!==''){$this->y=92;$this->textCentered($publisher,9,'roman',0,true,340);} $this->flushPage();
    }
    public function addCopyrightPage(string $title,string $author,int $year,string $holder,string $publisher,string $notice,string $website,string $lang='es'): void {
        $this->newPage(null);$this->y=320;
        $lines=[];$lines[]=$title;$lines[]=$author;$lines[]='Copyright © '.$year.' '.$holder;if($publisher!=='')$lines[]=$publisher;$rights=['es'=>'Todos los derechos reservados.','it'=>'Tutti i diritti riservati.','pt'=>'Todos os direitos reservados.','en'=>'All rights reserved.','fr'=>'Tous droits réservés.','de'=>'Alle Rechte vorbehalten.'][$lang]??'Todos los derechos reservados.';$lines[]=$rights;
        foreach($lines as $l){$this->textLeft($l,9,'roman');$this->y-=13;}
        if($notice!==''){$this->y-=10;$this->paragraph($notice,8.5,'roman',0,false,11.5,0);}
        if($website!==''){$this->y-=8;$this->textLeft($website,8.5,'roman');}
        $this->flushPage();
    }
    public function addPartPage(string $title,string $subtitle): void {
        $this->newPage(null);$this->y=405;$upper=function_exists('mb_strtoupper')?mb_strtoupper($title,'UTF-8'):strtoupper($title);$this->textCentered($upper,20,'bold',0,true,350);if($subtitle!==''){$this->y-=28;$this->textCentered($subtitle,11,'italic',0,true,340);} $this->flushPage();
    }
    public function startSection(string $title,string $subtitle,array $meta,int $number): void {
        if($this->active)$this->flushPage();
        $this->newPage($number);$this->narrativeNumber=$number+1;$this->sectionFirstParagraph=true;$this->y=500;
        $this->textCentered($title,16,'bold',0,true,350);
        if($subtitle!==''){$this->y-=21;$this->textCentered($subtitle,10.5,'italic',0,true,340);}
        foreach($meta as $m){$txt=trim((string)($m['text']??$m['plain']??''));if($txt!==''){$this->y-=18;$this->textCentered($txt,10,'italic',0,true,340);}}
        $this->y-=30;
    }
    public function addBlock(array $b): void {
        $type=$b['type']??'p';$text=trim((string)($b['text']??''));if($text==='')return;
        if($type==='scene'){$this->need(30);$this->y-=8;$this->textCentered('* * *',10,'roman',0,true,250);$this->y-=15;$this->sectionFirstParagraph=true;return;}
        if($type==='heading'){$this->need(42);$this->y-=10;$this->textCentered($text,10.5,'bold',0,true,330);$this->y-=15;$this->sectionFirstParagraph=true;return;}
        if($type==='quote'){$this->paragraph($text,10,'italic',16,false,13.5,10);$this->sectionFirstParagraph=false;return;}
        if($type==='bullet'){$this->paragraph('• '.$text,10.5,'roman',12,false,14.2,8);$this->sectionFirstParagraph=false;return;}
        $indent=$this->sectionFirstParagraph?0:17;
        $this->paragraph($text,10.75,'roman',$indent,$this->justify,14.5,4);
        $this->sectionFirstParagraph=false;
    }
    public function addThanksPage(string $thanks,string $review,string $website,string $lang): void {
        $this->newPage(null);$this->y=465;
        $head=['es'=>'GRACIAS POR LEER','it'=>'GRAZIE PER AVER LETTO','pt'=>'OBRIGADO PELA LEITURA','en'=>'THANK YOU FOR READING','fr'=>'MERCI POUR VOTRE LECTURE','de'=>'VIELEN DANK FÜRS LESEN'][$lang]??'GRACIAS POR LEER';
        $this->textCentered($head,15,'bold',0,true,340);$this->y-=35;
        if($thanks!==''){$this->paragraph($thanks,10.5,'roman',0,false,14.5,12);$this->y-=10;}
        if($review!==''){$this->paragraph($review,10,'italic',0,false,14,12);$this->y-=10;}
        if($website!=='')$this->textCentered($website,9,'roman',0,true,330);
        $this->flushPage();
    }

    private function nextPage(): void {
        $num=$this->displayNumber===null?null:$this->narrativeNumber++;
        $this->newPage($num);$this->sectionFirstParagraph=false;
    }
    private function need(float $height): void {if($this->y-$height<$this->bottom)$this->nextPage();}
    private function emit(float $x,float $y,string $text,float $size,string $font,float $spacing=0,bool $footer=false): void {
        if($text==='')return;
        [$l,$b,$r,$t]=AtreyuTypography::bounds($text,$size,$font,$spacing);
        $m=$this->margins();
        // Preflight each glyph extent on the actual physical page, including word spacing.
        if($x+$l<$m['left']-0.01||$x+$r>$this->w-$m['right']+0.01||
            $y+$b<($footer?18:$this->bottom)-0.01||$y+$t>$this->h-$this->top+0.01)
            throw new RuntimeException('Texto fuera de los límites seguros en página física '.$this->physical.': '.substr($text,0,100));
        $this->commands[]=AtreyuSimplePdf::textCmd($x,$y,$text,$size,$font,$spacing);
    }
    private function textLeft(string $text,float $size,string $font): void {
        $lines=AtreyuTypography::lines($text,$this->contentWidth()-2*self::SAFE,$this->contentWidth()-2*self::SAFE,$size,$font);
        foreach($lines as $i=>$line){if($i>0)$this->y-=$size*1.35;$this->need($size);$this->emit($this->margins()['left']+self::SAFE,$this->y,$line['text'],$size,$font);}
    }
    private function textCentered(string $text,float $size,string $font,float $bottomY=0,bool $useCurrentY=true,float $maxWidth=0): void {
        $footer=$bottomY>0&&!$useCurrentY;if($footer)$this->y=$bottomY;
        $width=min($maxWidth>0?$maxWidth:INF,$this->contentWidth()-2*self::SAFE);
        $lines=AtreyuTypography::lines($text,$width,$width,$size,$font);
        foreach($lines as $line){
            if(!$footer)$this->need($size);
            $m=$this->margins();$tw=AtreyuTypography::measure($line['text'],$size,$font);
            $x=$m['left']+($this->contentWidth()-$tw)/2;
            $this->emit($x,$this->y,$line['text'],$size,$font,0,$footer);$this->y-=$size*1.35;
        }
    }
    private function paragraph(string $text,float $size,string $font,float $firstIndent,bool $justify,float $leading,float $after): void {
        $width=$this->contentWidth()-2*self::SAFE;
        $lines=AtreyuTypography::lines($text,$width-$firstIndent,$width,$size,$font,$this->lang,$justify?$this->maxHyphens:0);
        $i=0;$total=count($lines);
        while($i<$total){
            $capacity=max(0,(int)floor(($this->y-$this->bottom-1)/$leading));
            $remaining=$total-$i;
            if($capacity===0||($this->widows&&$capacity===1&&$remaining>1)){$this->nextPage();continue;}
            $take=min($capacity,$remaining);
            if($this->widows&&$remaining-$take===1){if($take>=3)$take--;elseif($take===2){$this->nextPage();continue;}}
            for($j=0;$j<$take;$j++,$i++){
                $line=$lines[$i]['text'];$m=$this->margins();$indent=$i===0?$firstIndent:0;
                $avail=$width-$indent;$x=$m['left']+self::SAFE+$indent;$ws=0;
                if($justify&&$i<$total-1){$spaces=substr_count($line,' ');if($spaces>0)$ws=max(0,($avail-AtreyuTypography::measure($line,$size,$font))/$spaces);}
                $this->emit($x,$this->y,$line,$size,$font,$ws);$this->y-=$leading;
            }
            if($i<$total)$this->nextPage();
        }
        $this->y-=$after;
    }

}

final class AtreyuSimplePdf {
    private float $w;private float $h;private array $pages=[];
    public function __construct(float $w,float $h){$this->w=$w;$this->h=$h;}
    public function addPage(string $commands): void {$this->pages[]=$commands;}

    public static function textCmd(float $x,float $y,string $text,float $size,string $font='roman',float $wordSpacing=0): string {
        $f=$font==='bold'?'/F2':($font==='italic'?'/F3':'/F1');
        // Explicit Tw on EVERY text object: PDF text state persists between BT/ET.
        return sprintf("BT %s %.3F Tf %.5F Tw 1 0 0 1 %.3F %.3F Tm <%s> Tj ET",$f,$size,$wordSpacing,$x,$y,strtoupper(bin2hex(AtreyuTypography::encode($text))));
    }

    public function save(string $path): void {
        $objs=[];$objs[1]='<< /Type /Catalog /Pages 2 0 R >>';
        $obj=3;$fontRefs=[];
        foreach(['roman','bold','italic'] as $font){
            $f=AtreyuTypography::font($font);$fontId=$obj++;$descId=$obj++;$fileId=$obj++;$mapId=$obj++;
            $fontRefs[]=$fontId;$raw=@file_get_contents(__DIR__.'/print-assets/fonts/'.$f['file']);
            if($raw===false)throw new RuntimeException('Falta la fuente '.$f['file']);
            $compressed=gzcompress($raw,6);$objs[$fileId]='<< /Length '.strlen($compressed).' /Length1 '.strlen($raw).' /Filter /FlateDecode >>'."\nstream\n".$compressed."\nendstream";
            $objs[$descId]='<< /Type /FontDescriptor /FontName /'.$f['name'].' /Flags '.$f['flags'].' /FontBBox ['.implode(' ',$f['bbox']).'] /ItalicAngle '.$f['italic'].' /Ascent '.$f['ascent'].' /Descent '.$f['descent'].' /CapHeight '.$f['capheight'].' /StemV '.($font==='bold'?120:80).' /FontFile2 '.$fileId.' 0 R >>';
            $pairs=[];
            foreach(AtreyuTypography::metadata()['encoding'] as $ch=>$byte){
                // Unicode codepoint from a UTF-8 scalar (all WinAnsi characters fit in BMP).
                $v=array_values(unpack('C*',(string)$ch));$cp=count($v)===1?$v[0]:(count($v)===2?(($v[0]&31)<<6)|($v[1]&63):(($v[0]&15)<<12)|(($v[1]&63)<<6)|($v[2]&63));
                $pairs[]=sprintf('<%02X> <%04X>',$byte,$cp);
            }
            $cmap="/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /AtreyuWinAnsi def\n/CMapType 2 def\n1 begincodespacerange\n<00> <FF>\nendcodespacerange\n";
            foreach(array_chunk($pairs,90) as $chunk)$cmap.=count($chunk)." beginbfchar\n".implode("\n",$chunk)."\nendbfchar\n";
            $cmap.="endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n";
            $objs[$mapId]='<< /Length '.strlen($cmap).' >>'."\nstream\n".$cmap."endstream";
            $objs[$fontId]='<< /Type /Font /Subtype /TrueType /BaseFont /'.$f['name'].' /Encoding /WinAnsiEncoding /FirstChar 32 /LastChar 255 /Widths ['.implode(' ',array_slice($f['widths'],32)).'] /FontDescriptor '.$descId.' 0 R /ToUnicode '.$mapId.' 0 R >>';
        }
        $kids=[];
        foreach($this->pages as $content){$pageObj=$obj++;$contentObj=$obj++;$kids[]=$pageObj.' 0 R';$stream=$content."\n";$objs[$contentObj]='<< /Length '.strlen($stream).' >>' . "\nstream\n".$stream."endstream";$objs[$pageObj]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.sprintf('%.2F',$this->w).' '.sprintf('%.2F',$this->h).'] /Resources << /Font << /F1 '.$fontRefs[0].' 0 R /F2 '.$fontRefs[1].' 0 R /F3 '.$fontRefs[2].' 0 R >> >> /Contents '.$contentObj.' 0 R >>';}
        $objs[2]='<< /Type /Pages /Count '.count($this->pages).' /Kids ['.implode(' ',$kids).'] >>';
        ksort($objs);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0=>0];$max=max(array_keys($objs));
        for($i=1;$i<=$max;$i++){if(!isset($objs[$i]))$objs[$i]='<<>>';$offsets[$i]=strlen($pdf);$pdf.=$i." 0 obj\n".$objs[$i]."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";for($i=1;$i<=$max;$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);$pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
        if(file_put_contents($path,$pdf)===false)throw new RuntimeException('No se pudo escribir el PDF interior.');@chmod($path,0640);
    }
}
