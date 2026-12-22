<?php
declare(strict_types=1);

final class MarkdownBook {
    public string $title='';
    public string $author='';
    public string $language='es';
    public array $sections=[];
    public string $source='';

    public static function parse(string $markdown, string $language='es'): self {
        $self = new self();
        $self->language = $language;
        $markdown = preg_replace('/^\xEF\xBB\xBF/','',$markdown);
        $markdown = str_replace(["\r\n","\r"],"\n",$markdown);
        $self->source = $markdown;

        // YAML front matter.
        if (preg_match('/\A---\s*\n(.*?)\n---\s*\n/s',$markdown,$m)) {
            $yaml=$m[1];
            if (preg_match('/^title:\s*["\']?(.*?)["\']?\s*$/mi',$yaml,$x)) $self->title=trim($x[1]," \t\n\r\0\x0B\"'");
            if (preg_match('/^author:\s*["\']?(.*?)["\']?\s*$/mi',$yaml,$x)) $self->author=trim($x[1]," \t\n\r\0\x0B\"'");
            if (preg_match('/^language:\s*["\']?([a-z]{2})/mi',$yaml,$x)) $self->language=strtolower($x[1]);
            $markdown = substr($markdown, strlen($m[0]));
        }

        $lines=explode("\n",$markdown);
        $bookTitleLine=null;
        foreach ($lines as $i=>$line) {
            if (preg_match('/^#\s+(.+)$/u',trim($line),$m)) {
                $candidate=trim(self::stripInlineMarkdown($m[1]));
                if (self::classifySectionHeading($candidate)==='') {
                    if ($self->title==='') $self->title=$candidate;
                    $bookTitleLine=$i;
                    break;
                }
            }
        }
        if ($self->author==='') {
            $start=$bookTitleLine!==null?$bookTitleLine+1:0;
            for ($i=$start;$i<min(count($lines),$start+12);$i++) {
                $t=trim($lines[$i]); if ($t==='') continue;
                if (preg_match('/^\*\*(.+?)\*\*$/u',$t,$m) || preg_match('/^\*(.+?)\*$/u',$t,$m)) {
                    $self->author=trim(self::stripInlineMarkdown($m[1])); break;
                }
                if (preg_match('/^(?:Autor|Autore|Author|Auteur|Autorin|Verfasser)\s*:\s*(.+)$/ui',$t,$m)) {
                    $self->author=trim(self::stripInlineMarkdown($m[1])); break;
                }
            }
        }

        // Collect structural headings. Besides Markdown headings, recognise standalone
        // part markers such as **PARTE I**, PRIMERA PARTE, PART TWO, PREMIÈRE PARTIE, etc.
        $heads=[];
        foreach ($lines as $i=>$line) {
            $trim=trim($line);
            if (preg_match('/^(#{1,3})\s+(.+?)\s*$/u',$trim,$m)) {
                $text=trim(self::stripInlineMarkdown($m[2]));
                $type=self::classifySectionHeading($text);
                if ($type!=='') $heads[]=['line'=>$i,'level'=>strlen($m[1]),'title'=>$text,'type'=>$type];
                continue;
            }
            // Some manuscripts use a bold/all-caps standalone line for part openings.
            if ($trim!=='' && strlen($trim)<180) {
                $text=trim(self::stripInlineMarkdown($trim));
                $type=self::classifySectionHeading($text);
                if ($type==='part' && self::looksLikeStandalonePartMarker($trim,$text)) {
                    $heads[]=['line'=>$i,'level'=>1,'title'=>$text,'type'=>'part'];
                }
            }
        }

        // De-duplicate lines (a defensive measure for unusual Markdown).
        $seen=[]; $dedup=[];
        foreach($heads as $h){ if(isset($seen[$h['line']])) continue; $seen[$h['line']]=true; $dedup[]=$h; }
        usort($dedup,function($a,$b){ return $a['line']<=>$b['line']; });
        $heads=$dedup;

        if (!$heads) {
            // Fallback: all H2 after book heading become sections.
            foreach ($lines as $i=>$line) if (preg_match('/^##\s+(.+?)\s*$/u',trim($line),$m)) $heads[]=['line'=>$i,'level'=>2,'title'=>trim(self::stripInlineMarkdown($m[1])),'type'=>'section'];
        }
        if (!$heads) {
            $body=trim(implode("\n",array_slice($lines,($bookTitleLine??-1)+1)));
            $self->sections[]=['title'=>'Texto','subtitle'=>'','type'=>'section','meta'=>[],'raw'=>$body,'html'=>self::renderBlocks($body,true)];
            return $self;
        }

        foreach ($heads as $idx=>$h) {
            $start=$h['line']+1;
            $end=($idx+1<count($heads)?$heads[$idx+1]['line']:count($lines));
            $chunk=array_slice($lines,$start,$end-$start);
            $subtitle='';
            // If the first meaningful line is a lower-level heading, treat it as subtitle.
            for ($k=0;$k<count($chunk);$k++) {
                if (trim($chunk[$k])==='') continue;
                if (preg_match('/^(#{2,4})\s+(.+?)\s*$/u',trim($chunk[$k]),$m) && strlen($m[1])>$h['level']) {
                    $candidate=trim(self::stripInlineMarkdown($m[2]));
                    // A date/location heading is opening metadata, not a chapter subtitle.
                    // Leave it in the chunk so extractOpeningMeta() can classify and remove it.
                    if (!self::isDateLike($candidate)) {
                        $subtitle=$candidate;
                        array_splice($chunk,$k,1);
                    }
                }
                break;
            }

            // Extract explicit opening date/location before rendering the narrative.
            // This prevents dates from receiving the drop cap and removes Markdown
            // emphasis markers so literal asterisks can never leak into the EPUB.
            $meta=self::extractOpeningMeta($chunk);
            $raw=trim(implode("\n",$chunk));
            $dropcap=($h['type']!=='part');
            $self->sections[]=[
                'title'=>$h['title'],
                'subtitle'=>$subtitle,
                'type'=>$h['type'],
                'meta'=>$meta,
                'raw'=>$raw,
                'html'=>self::renderBlocks($raw,$dropcap)
            ];
        }
        return $self;
    }

    public static function classifySectionHeading(string $text): string {
        $t=trim(self::stripInlineMarkdown($text));
        $map=[
            'prologue'=>['Prólogo','Prologo','Prologue','Prolog'],
            'epilogue'=>['Epilogo','Epílogo','Epilogue','Epilog','Épilogue'],
            'chapter'=>['Capítulo','Capitulo','Capitolo','Chapter','Chapitre','Kapitel'],
            'interlude'=>['Interludio','Interlúdio','Interlude','Interludium','Zwischenspiel'],
            'preface'=>['Prefacio','Prefazione','Preface','Préface','Vorwort'],
            'introduction'=>['Introducción','Introduzione','Introduction','Einleitung'],
            'notes'=>['Notas','Note','Notes','Anmerkungen'],
            'acknowledgements'=>['Agradecimientos','Ringraziamenti','Acknowledgements','Acknowledgments','Remerciements','Danksagung']
        ];
        foreach($map as $type=>$patterns){
            foreach($patterns as $p) if(preg_match('/^'.preg_quote($p,'/').'\b/ui',$t)) return $type;
        }
        if (preg_match('/^(?:Parte|Part|Partie|Teil)\b/ui',$t)) return 'part';
        // Ordinal-first part headings frequently used in novels.
        $ordinal='(?:Primera|Primer|Segunda|Segundo|Tercera|Tercer|Cuarta|Cuarto|Quinta|Quinto|Sexta|Sexto|Prima|Primo|Seconda|Secondo|Terza|Terzo|Quarta|Quarto|Quinta|Quinto|Primeira|Primeiro|Segunda|Segundo|Terceira|Terceiro|Quarta|Quarto|Quinta|Quinto|First|Second|Third|Fourth|Fifth|Sixth|Première|Premiere|Deuxième|Deuxieme|Troisième|Troisieme|Quatrième|Quatrieme|Cinquième|Cinquieme|Erster|Erste|Zweiter|Zweite|Dritter|Dritte|Vierter|Vierte|Fünfter|Funfter|Fünfte|Funfte)';
        if (preg_match('/^'.$ordinal.'\s+(?:Parte|Part|Partie|Teil)\b/ui',$t)) return 'part';
        return '';
    }

    public static function looksLikeSectionHeading(string $text): bool {
        return self::classifySectionHeading($text)!=='';
    }

    private static function looksLikeStandalonePartMarker(string $raw, string $plain): bool {
        if (self::classifySectionHeading($plain)!=='part') return false;
        // Accept emphasized markers and short typographic part labels. Reject prose.
        if (preg_match('/^(?:\*\*|__|\*|_).+(?:\*\*|__|\*|_)$/u',trim($raw))) return true;
        $len=function_exists('mb_strlen')?mb_strlen($plain,'UTF-8'):strlen($plain);
        if ($len>120) return false;
        if (preg_match('/[.!?…]\s+\p{L}/u',$plain)) return false;
        return true;
    }

    public static function stripInlineMarkdown(string $s): string {
        $s=preg_replace('/!\[([^\]]*)\]\([^)]*\)/u','$1',$s);
        $s=preg_replace('/\[([^\]]+)\]\([^)]*\)/u','$1',$s);
        $s=str_replace(['**','__','*','_','`'],'',$s);
        return trim($s);
    }

    private static function esc(string $s): string { return htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8'); }

    public static function inline(string $text): string {
        $tokens=[];
        $protect=function(string $html) use (&$tokens): string { $key='@@TOKEN'.count($tokens).'@@'; $tokens[$key]=$html; return $key; };
        // Links first.
        $text=preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/u',function($m) use ($protect){
            return $protect('<a href="'.self::esc($m[2]).'">'.self::esc($m[1]).'</a>');
        },$text);
        $text=self::esc($text);
        $text=preg_replace('/\*\*(.+?)\*\*/us','<strong>$1</strong>',$text);
        $text=preg_replace('/__(.+?)__/us','<strong>$1</strong>',$text);
        $text=preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/u','<em>$1</em>',$text);
        $text=preg_replace('/(?<!_)_([^_\n]+)_(?!_)/u','<em>$1</em>',$text);
        $text=preg_replace('/`([^`\n]+)`/u','<code>$1</code>',$text);
        foreach($tokens as $k=>$v) $text=str_replace(self::esc($k),$v,$text);
        return $text;
    }

    private static function paragraphWithDropcap(string $text): string {
        if (!preg_match('/\p{L}/u',$text,$m,PREG_OFFSET_CAPTURE)) return self::inline($text);
        $letter=$m[0][0]; $pos=$m[0][1];
        $before=substr($text,0,$pos); $after=substr($text,$pos+strlen($letter));
        return self::inline($before).'<span class="dropcap">'.self::esc($letter).'</span>'.self::inline($after);
    }

    private static function isDateLike(string $plain): bool {
        $p=trim($plain);
        $months='enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre|gennaio|febbraio|marzo|aprile|maggio|giugno|luglio|agosto|settembre|ottobre|novembre|dicembre|janeiro|fevereiro|março|marco|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro|january|february|march|april|may|june|july|august|september|october|november|december|janvier|février|fevrier|mars|avril|mai|juin|juillet|août|aout|septembre|octobre|novembre|décembre|decembre|januar|februar|märz|maerz|april|mai|juni|juli|august|september|oktober|november|dezember';
        if (preg_match('/\b\d{1,2}\s*(?:\/|\.|-)\s*\d{1,2}\s*(?:\/|\.|-)\s*\d{2,4}\b/u',$p)) return true;
        if (preg_match('/\b(?:\d{1,2}\s+(?:de\s+)?(?:'.$months.')|(?:'.$months.')\s+\d{1,2}(?:,|\s)|(?:'.$months.')\s+(?:de\s+)?\d{2,4})\b/ui',$p)) return true;
        if (preg_match('/,\s*(?:'.$months.')(?:\s*[.]?\s*$|\s+de\b)/ui',$p)) return true;
        if (preg_match('/^\s*(?:'.$months.')\s*[.]?\s*$/ui',$p)) return true;
        if (preg_match('/\b\d{1,4}\s*(?:a\.?\s*C\.?|d\.?\s*C\.?|BC|BCE|AD|CE|a\.?\s*C\.?\s*E\.?|d\.?\s*C\.?\s*E\.?|av\.?\s*J\.?-?C\.?|ap\.?\s*J\.?-?C\.?|v\.?\s*Chr\.?|n\.?\s*Chr\.?)(?:\s|$|[,;])/ui',$p.' ')) return true;
        $len=function_exists('mb_strlen')?mb_strlen($p,'UTF-8'):strlen($p);
        if ($len<70 && preg_match('/\b(?:1[0-9]{3}|20[0-9]{2})\b/u',$p)) return true;

        // Relative temporal openings commonly used in narrative headings.
        if ($len<=160) {
            $relative='(?:'
                .'después|despues|antes|durante|al\s+comienzo|a\s+comienzos|al\s+final|a\s+finales|'
                .'días?|dias?|semanas?|meses?|años?|anos?|primavera|verano|otoño|otono|invierno|'
                .'dopo|prima|durante|all[’\']inizio|agli\s+inizi|alla\s+fine|giorni?|settimane?|mesi|anni|estate|autunno|inverno|'
                .'depois|antes|durante|no\s+início|no\s+inicio|no\s+começo|no\s+comeco|no\s+fim|dias?|semanas?|meses?|anos?|verão|verao|outono|inverno|'
                .'after|before|during|at\s+the\s+beginning|at\s+the\s+start|at\s+the\s+end|days?|weeks?|months?|years?|spring|summer|autumn|fall|winter|'
                .'après|apres|avant|pendant|au\s+début|au\s+debut|à\s+la\s+fin|a\s+la\s+fin|jours?|semaines?|mois|années?|annees?|printemps|été|ete|automne|hiver|'
                .'nach|vor|während|wahrend|zu\s+beginn|am\s+anfang|am\s+ende|tage?|wochen?|monate?|jahre?|frühling|fruhling|sommer|herbst|winter'
                .')';
            if (preg_match('/\b'.$relative.'\b/ui',$p)) return true;
        }
        return false;
    }

    private static function isFullyEmphasizedOpening(string $raw): bool {
        $r=trim($raw);
        return (bool)preg_match('/^(?:\*[^*\n]+\*|_[^_\n]+_)$/u',$r);
    }

    private static function isShortMetaCompanion(string $plain): bool {
        $p=trim($plain);
        if ($p==='' || preg_match('/^[—–-]/u',$p)) return false;
        $len=function_exists('mb_strlen')?mb_strlen($p,'UTF-8'):strlen($p);
        if ($len>100) return false;
        // Avoid stealing an ordinary short narrative sentence.
        if (preg_match('/[!?…]/u',$p)) return false;
        $sentences=preg_match_all('/[.]\s+/u',$p,$dummy);
        if ($sentences>0) return false;
        return true;
    }

    private static function extractOpeningMeta(array &$chunk): array {
        $meaningful=[]; $started=false;
        for($i=0;$i<count($chunk) && count($meaningful)<3;$i++){
            $t=trim($chunk[$i]);
            if($t==='') { if($started) break; else continue; }
            $started=true;
            // Opening date/location lines are often written as Markdown headings (### Lugar, fecha).
            // Inspect their text before treating a heading as ordinary narrative structure.
            $headingText=null;
            if(preg_match('/^#{1,6}\s+(.+?)\s*$/u',$t,$hm)) $headingText=$hm[1];
            $plain=self::stripInlineMarkdown($headingText!==null?$headingText:$t);
            $isDate=self::isDateLike($plain);
            if($headingText!==null && !$isDate) break;
            if(!$isDate && self::isFullyEmphasizedOpening($t)) {
                $len=function_exists('mb_strlen')?mb_strlen($plain,'UTF-8'):strlen($plain);
                if($len<=160 && preg_match('/(?:después|despues|antes|durante|días?|dias?|semanas?|meses?|años?|anos?|dopo|prima|giorni?|settimane?|mesi|anni|depois|dias?|semanas?|meses?|anos?|after|before|during|days?|weeks?|months?|years?|après|apres|avant|pendant|jours?|semaines?|mois|années?|annees?|nach|vor|während|wahrend|tage?|wochen?|monate?|jahre?)/ui',$plain)) $isDate=true;
            }
            $meaningful[]=['idx'=>$i,'raw'=>$t,'plain'=>$plain,'date'=>$isDate];
        }
        $datePos=null;
        foreach($meaningful as $j=>$item){ if($item['date']){$datePos=$j;break;} }
        if($datePos===null) return [];

        $take=[];
        // Include short location/date lines immediately around the detected date.
        foreach($meaningful as $j=>$item){
            if(abs($j-$datePos)<=1 && ($item['date'] || self::isShortMetaCompanion($item['plain']))) $take[]=$item;
        }
        if(!$take) return [];
        $indexes=array_map(function($x){return $x['idx'];},$take);
        rsort($indexes);
        foreach($indexes as $idx) array_splice($chunk,$idx,1);
        // Trim now-leading blank lines left behind after extraction.
        while($chunk && trim($chunk[0])==='') array_shift($chunk);

        $meta=[];
        foreach($take as $item){
            $meta[]=['kind'=>$item['date']?'date':'location','text'=>trim($item['plain'])];
        }
        return $meta;
    }

    public static function renderBlocks(string $raw, bool $dropcap=false): string {
        $lines=explode("\n",$raw);
        $out=[]; $para=[]; $firstNarrative=true;
        $flush=function() use (&$para,&$out,&$firstNarrative,$dropcap): void {
            if(!$para) return;
            $txt=trim(implode(' ',array_map('trim',$para))); $para=[];
            if($txt==='') return;
            $html=$firstNarrative && $dropcap ? self::paragraphWithDropcap($txt) : self::inline($txt);
            $cls=$firstNarrative?' class="first-paragraph"':'';
            $out[]='<p'.$cls.'>'.$html.'</p>';
            $firstNarrative=false;
        };
        $inUl=false; $inOl=false;
        foreach($lines as $line) {
            $t=trim($line);
            if ($t==='') { $flush(); if($inUl){$out[]='</ul>';$inUl=false;} if($inOl){$out[]='</ol>';$inOl=false;} continue; }
            if (preg_match('/^(\*\s*\*\s*\*|---|___)$/',$t)) { $flush(); if($inUl){$out[]='</ul>';$inUl=false;} if($inOl){$out[]='</ol>';$inOl=false;} $out[]='<div class="scene-break" role="separator" aria-label="Scene break">* * *</div>'; continue; }
            if (preg_match('/^>\s?(.*)$/u',$t,$m)) { $flush(); $out[]='<blockquote><p>'.self::inline($m[1]).'</p></blockquote>'; continue; }
            if (preg_match('/^[-+*]\s+(.+)$/u',$t,$m)) { $flush(); if(!$inUl){ if($inOl){$out[]='</ol>';$inOl=false;} $out[]='<ul>';$inUl=true;} $out[]='<li>'.self::inline($m[1]).'</li>'; continue; }
            if (preg_match('/^\d+[.)]\s+(.+)$/u',$t,$m)) { $flush(); if(!$inOl){ if($inUl){$out[]='</ul>';$inUl=false;} $out[]='<ol>';$inOl=true;} $out[]='<li>'.self::inline($m[1]).'</li>'; continue; }
            if (preg_match('/^#{1,6}\s+(.+)$/u',$t,$m)) { $flush(); $out[]='<h2 class="minor-heading">'.self::inline($m[1]).'</h2>'; continue; }
            $para[]=$line;
        }
        $flush(); if($inUl)$out[]='</ul>'; if($inOl)$out[]='</ol>';
        return implode("\n",$out);
    }
}
