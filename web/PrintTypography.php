<?php
declare(strict_types=1);

/** Offline font metrics and language-aware hyphenation for print only. */
final class AtreyuTypography {
    private static ?array $metadata=null;
    private static array $dicts=[];
    private static array $cache=[];
    private const LANGS=['es','en','fr','it','pt','de'];

    public static function metadata(): array {
        if(self::$metadata===null) {
            $raw=@file_get_contents(__DIR__.'/print-assets/fonts/metrics.json');
            if($raw===false) throw new RuntimeException('Faltan las métricas de impresión. Reinstale el parche completo.');
            self::$metadata=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        }
        return self::$metadata;
    }
    public static function chars(string $s): array {
        $parts=preg_split('//u',$s,-1,PREG_SPLIT_NO_EMPTY);
        if($parts===false) throw new RuntimeException('El manuscrito no está codificado en UTF-8.');
        return $parts;
    }
    public static function encode(string $s): string {
        $s=str_replace(["\u{2212}","\u{202F}","\u{2009}","\u{2011}","\u{00AD}"],['-',' ',' ','-',''],$s);
        $map=self::metadata()['encoding'];$out='';
        foreach(self::chars($s) as $c) {
            if(!isset($map[$c])) throw new RuntimeException('Carácter no admitido por las fuentes de impresión: '.$c.'. Sustitúyalo o revise el manuscrito.');
            $out.=chr($map[$c]);
        }
        return $out;
    }
    public static function font(string $font): array {return self::metadata()['fonts'][$font];}
    public static function measure(string $text,float $size,string $font): float {
        $w=self::font($font)['widths'];$sum=0;
        foreach(str_split(self::encode($text)) as $ch) $sum+=$w[ord($ch)];
        return $sum*$size/1000;
    }
    /** Bounds in PDF coordinates, using actual glyph outlines and advance widths. */
    public static function bounds(string $text,float $size,string $font,float $spacing=0): array {
        $f=self::font($font);$x=0.0;$minX=INF;$minY=INF;$maxX=-INF;$maxY=-INF;$scale=$size/1000;
        foreach(str_split(self::encode($text)) as $ch) {
            $c=ord($ch);$b=$f['boxes'][$c];
            if($b!==[0,0,0,0]) {
                $minX=min($minX,$x+$b[0]*$scale);$minY=min($minY,$b[1]*$scale);
                $maxX=max($maxX,$x+$b[2]*$scale);$maxY=max($maxY,$b[3]*$scale);
            }
            $x+=$f['widths'][$c]*$scale+($c===32?$spacing:0);
        }
        return is_finite($minX)?[$minX,$minY,$maxX,$maxY]:[0,0,0,0];
    }
    public static function positions(string $word,string $language): array {
        $lang=strtolower(substr($language,0,2));if(!in_array($lang,self::LANGS,true))return [];
        // Never split numbers, abbreviations, URLs, acronyms or punctuation-bearing tokens.
        if(!preg_match('/^\p{Lu}?\p{Ll}{4,63}$/u',$word))return [];
        $lower=strtolower(strtr($word,array_combine(self::chars('ÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝŒŠŽŸ'),self::chars('àáâãäåæçèéêëìíîïðñòóôõöøùúûüýœšžÿ'))));
        if(isset(self::$cache[$lang][$lower]))return self::$cache[$lang][$lower];
        if(!isset(self::$dicts[$lang])){
            $raw=@file_get_contents(__DIR__.'/print-assets/hyphen/'.$lang.'.json');
            if($raw===false)throw new RuntimeException('Falta el diccionario de separación silábica: '.$lang);
            self::$dicts[$lang]=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        }
        $d=self::$dicts[$lang];$p=self::chars('.'.$lower.'.');$n=count($p);$scores=array_fill(0,$n+1,0);
        for($i=0;$i<$n;$i++){
            $key='';
            for($j=$i;$j<min($n,$i+$d['max']);$j++){
                $key.=$p[$j];
                if(!isset($d['patterns'][$key]))continue;
                [$off,$digits]=$d['patterns'][$key];
                if(is_string($digits))$digits=str_split($digits);
                foreach($digits as $k=>$score){$at=$i+$off+$k;if($at<=$n)$scores[$at]=max($scores[$at],(int)$score);}
            }
        }
        $result=[];$length=$n-2;
        // Conservative minimum of three letters on either side.
        for($i=3;$i<=$length-3;$i++)if($scores[$i+1]%2===1)$result[]=$i;
        if(count(self::$cache[$lang]??[])>30000)self::$cache[$lang]=[];
        return self::$cache[$lang][$lower]=$result;
    }
    /** Greedy type composition, with first-line indent and dictionary breaks. */
    public static function lines(string $text,float $first,float $rest,float $size,string $font,string $lang='',int $maxHyphens=0): array {
        $text=preg_replace('/\s+/u',' ',trim($text));if($text==='')return [];
        $tokens=preg_split('/ /u',$text);$lines=[];$line='';$index=0;$run=0;$offset=0;
        while($index<count($tokens)){
            $limit=count($lines)===0?$first:$rest;$word=$tokens[$index];
            $candidate=$line===''?$word:$line.' '.$word;
            if(self::measure($candidate,$size,$font)<=$limit){$line=$candidate;$index++;$offset=0;continue;}
            $choice=null;
            // Keep punctuation attached, and compute breaks only against the original word.
            if($maxHyphens>$run && preg_match('/^([\p{Pi}«¿¡—]?)(\p{L}+)([\p{P}]*?)$/u',$word,$m)){
                $prefix=$m[1];$letters=$m[2];$suffix=$m[3];
                $original=$offset>0?($originalWord??$letters):$letters;
                foreach(self::positions($original,$lang) as $pos){
                    $cut=$pos-$offset;$cs=self::chars($letters);
                    if($cut<3||count($cs)-$cut<3)continue;
                    $head=$prefix.implode('',array_slice($cs,0,$cut)).'-';
                    $try=$line===''?$head:$line.' '.$head;
                    if(self::measure($try,$size,$font)<=$limit){$choice=[$try,implode('',array_slice($cs,$cut)).$suffix,$pos,$original];}
                }
            }
            if($choice!==null){
                [$done,$remainder,$offset,$originalWord]=$choice;$lines[]=['text'=>$done,'hyphen'=>true];$tokens[$index]=$remainder;$line='';$run++;continue;
            }
            if($line!==''){$lines[]=['text'=>$line,'hyphen'=>false];$line='';$run=0;continue;}
            // A word that cannot fit even alone must not silently cross the margin.
            throw new RuntimeException('No se puede componer dentro del ancho de página: '.$word.'. Revise la palabra o URL demasiado larga.');
        }
        if($line!=='')$lines[]=['text'=>$line,'hyphen'=>false];
        return $lines;
    }
}
