<?php
declare(strict_types=1);
// Ficción de prueba determinada, nunca utiliza manuscritos del autor.
function bench_fixture():array {
    return json_decode((string)file_get_contents(__DIR__.'/benchmark-fixture.json'),true,128,JSON_THROW_ON_ERROR);
}
function bench_project():array{
    $f=bench_fixture();$p=['title'=>'Prueba ficticia de continuidad','author'=>'Prueba','target'=>30,'biblia'=>'Lisboa ficticia, 1943. Inés, Elena y Alejandro.','escaleta'=>'Capítulo 30: auditoría de hechos anteriores.','chapters'=>[],'facts'=>$f['facts']];
    $routine=['Los funcionarios ordenaron sus carpetas antes de cerrar la oficina.','Una tarde tranquila, las ventanas reflejaron la lluvia.','Los comerciantes alzaron los toldos y los transeúntes cruzaron la plaza.','El funcionario buscó un documento sin obtener noticias nuevas.'];
    for($i=1;$i<30;$i++){
        $text='## Capítulo '.$i."\n\n";
        $text.=implode("\n\n",array_map(static function($x){return $x['quote'];},array_filter($f['facts'],static function($x)use($i){return $x['chapter']===$i;})));
        $text.="\n\n".implode("\n\n",$routine)."\n\nRegistro de jornada ".$i.'.';
        $p['chapters'][$i]=['text'=>$text,'memory_reviewed'=>true];
    }
    return $p;
}
function bench_normalize(string $s):string{
    $s=trim(mb_strtolower($s,'UTF-8'));return trim((string)preg_replace('/[\s\p{P}]+/u',' ',$s));
}
function bench_evaluate(string $response):array{
    $f=bench_fixture();$raw=trim($response);$raw=preg_replace('/^\x60{3}(?:json)?\s*|\s*\x60{3}$/i','',$raw);
    $parsed=json_decode((string)$raw,true);$marks=[];$correct=0;
    foreach($f['questions'] as $q){
        $v=is_array($parsed)?($parsed[$q['id']]??null):null;
        $answer=is_array($v)&&is_string($v['answer']??null)?$v['answer']:'';
        $chapter=is_array($v)?($v['chapter']??null):null;
        $ok=bench_normalize($answer)===bench_normalize($q['answer'])&&((is_int($chapter)||is_string($chapter))&&(string)$chapter===(string)$q['chapter']);
        if($ok)$correct++;
        $marks[]=['id'=>$q['id'],'answer'=>$answer,'chapter'=>$chapter,'expected'=>$q['answer'],'expected_chapter'=>$q['chapter'],'correct'=>$ok];
    }
    return ['correct'=>$correct,'total'=>count($marks),'marks'=>$marks,'valid_json'=>is_array($parsed)];
}
function bench_prompt(array $b):array{
    $f=bench_fixture();$p=bench_project();$mode=(string)($b['strategy']??'');
    if(!in_array($mode,['full','memory','lexical','semantic','recent'],true))throw new RuntimeException('Estrategia de benchmark inválida.');
    // Same question set across strategies; fixed deterministic lexical search using normalized overlapping terms.
    $questions=implode("\n",array_map(static function($q){return $q['id'].': '.$q['question'];},$f['questions']));
    $recent=$p['chapters'][28]['text']."\n\n".$p['chapters'][29]['text'];
    $context=$recent;
    if($mode==='full')$context=implode("\n\n",array_column($p['chapters'],'text'));
    if($mode==='memory')foreach($f['facts'] as $fact)$context.="\n\nCapítulo ".$fact['chapter'].': '.$fact['fact'].' Cita: '.$fact['quote'];
    if($mode==='lexical'){
        $words=preg_split('/[^\p{L}\p{N}]+/u',bench_normalize($questions),-1,PREG_SPLIT_NO_EMPTY);
        $stop=['qué','quién','quiénes','cómo','dónde','cuándo','era','tenía','del','que','una','por','solo','cual','cuál','llevaba','nombre','guardó','pertenecía','conocía','conociera','persona','única'];
        $query=array_unique(array_filter($words,static function($w)use($stop){return mb_strlen($w)>3&&!in_array($w,$stop,true);}));
        $results=[];
        foreach($p['chapters'] as $n=>$c){if($n>=28)continue;foreach(preg_split('/\n\s*\n/u',$c['text']) as $paragraph){$terms=preg_split('/[^\p{L}\p{N}]+/u',bench_normalize($paragraph),-1,PREG_SPLIT_NO_EMPTY);$score=count(array_intersect($query,array_unique($terms)));if($score)$results[]=['chapter'=>$n,'text'=>$paragraph,'score'=>$score];}}
        usort($results,static function($a,$b){return $b['score']<=>$a['score']?:$a['chapter']<=>$b['chapter'];});
        foreach(array_slice($results,0,8) as $r)$context.="\n\nCapítulo ".$r['chapter'].': '.$r['text'];
    }
    if($mode==='semantic'){
        $passages=creative_semantic($p,['model'=>$b['embedding_model']??'','query'=>$questions,'chapter'=>30]);
        foreach($passages as $r)$context.="\n\nCapítulo ".$r['chapter'].': '.$r['text'];
    }
    $prompt="Eres un auditor de continuidad. Responde usando solamente los datos. No inventes; si falta evidencia responde DESCONOCIDO con capítulo 0. Devuelve exclusivamente JSON con las claves q1, q2, q3, q4 y q5; cada valor es un objeto con answer (respuesta breve literal) y chapter (número del capítulo).\n\nPREGUNTAS\n".$questions."\n\nDATOS\n".$context;
    $evidence=0;foreach($f['facts'] as $fact)if(strpos($context,$fact['quote'])!==false)$evidence++;
    return ['prompt'=>$prompt,'strategy'=>$mode,'context_chars'=>mb_strlen($context),'evidence'=>$evidence,'evidence_total'=>count($f['facts']),'fixture'=>$f['version']];
}
function bench_local_run(array $b):array{
    $provider=(string)($b['provider']??'');
    if(!creative_local($provider)||($b['authorize']??false)!==true)throw new RuntimeException('Benchmark sólo con un proveedor local expresamente autorizado.');
    if(!defined('ATREYU_TRUSTED_DESKTOP')&&getenv('ATREYU_ENABLE_LOCAL_AI')!=='1')throw new RuntimeException('Los modelos locales no están habilitados en el servidor.');
    $prepared=bench_prompt($b);$prompt=$prepared['prompt'];unset($prepared['prompt']);
    $q=creative_quote(['ledger'=>[],'budget'=>0],['provider'=>$provider,'model'=>$b['model']??'','prompt'=>$prompt,'max_output'=>512,'input_rate'=>0,'output_rate'=>0]);
    $t=microtime(true);$r=creative_call($q,'');$ms=(int)round((microtime(true)-$t)*1000);
    return $prepared+['date'=>gmdate('c'),'provider'=>$provider,'model'=>$r['model'],'output'=>$r['text'],'input_tokens'=>$r['input'],'output_tokens'=>$r['output'],'milliseconds'=>$ms,'finish'=>$r['finish'],'prompt_sha256'=>hash('sha256',$prompt),'score'=>bench_evaluate($r['text']),'embedding_model'=>$b['strategy']==='semantic'?($b['embedding_model']??''):null];
}
