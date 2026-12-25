<?php
declare(strict_types=1);
// Entry point is the existing authenticated API. No direct endpoint.
require_once __DIR__.'/LocalBenchmark.php';
function creative_providers(): array {
    return [
        'openai'=>['https://api.openai.com/v1/chat/completions','max_completion_tokens'],
        'anthropic'=>['https://api.anthropic.com/v1/messages','max_tokens'],
        'deepseek'=>['https://api.deepseek.com/chat/completions','max_tokens'],
        'qwen'=>['https://dashscope-intl.aliyuncs.com/compatible-mode/v1/chat/completions','max_tokens'],
        'kimi'=>['https://api.moonshot.ai/v1/chat/completions','max_tokens'],
        'gemini'=>['https://generativelanguage.googleapis.com/v1beta/openai/chat/completions','max_tokens'],
        'openrouter'=>['https://openrouter.ai/api/v1/chat/completions','max_tokens'],
        'ollama'=>['http://127.0.0.1:11434/v1/chat/completions','max_tokens'],
        'lmstudio'=>['http://127.0.0.1:1234/v1/chat/completions','max_tokens']
    ];
}
function creative_local(string $p): bool {return in_array($p,['ollama','lmstudio'],true);}
function creative_fields():array{return ['premisa','biblia','escaleta','personajes','cronologia','secretos','estilo','documentacion','canon'];}
function creative_count(string $t):int {return preg_match_all("/[\\p{L}\\p{N}]+(?:[-’'][\\p{L}\\p{N}]+)*/u",$t);}
function creative_text($x,int $max=1000000):string {
    if(!is_string($x)||strlen($x)>$max||!preg_match('//u',$x))throw new RuntimeException('Texto no válido o demasiado extenso.');
    return $x;
}
function creative_project(array $db,string $id):array{
    if(!preg_match('/^creative_[a-f0-9]{16}$/D',$id)||!isset($db['creative_projects'][$id]))throw new RuntimeException('Proyecto creativo no encontrado.');
    return $db['creative_projects'][$id];
}
function creative_save(array $db,array $p):void {
    $p['revision']=(int)$p['revision']+1;$p['updated_at']=gmdate('c');
    $db['creative_projects'][$p['id']]=$p;
    save_db($db);
}
function creative_new(array $body):array{
    $title=trim(creative_text($body['title']??'',500));$author=trim(creative_text($body['author']??'Javier González',200));
    $target=(int)($body['target']??36);$w=(int)($body['words']??100000);
    if($title===''||$author===''||$target<1||$target>100||$w<500||$w>500000)throw new RuntimeException('Ficha de novela no válida.');
    $p=['id'=>uid('creative'),'title'=>$title,'author'=>$author,'seal'=>'Atreyu','target'=>$target,'words'=>$w,'revision'=>0,'chapters'=>[],'facts'=>[],'reports'=>[],'benchmark'=>[],'ledger'=>[],'budget'=>5.0,'goal'=>3.0,'approved'=>false,'plan_approved'=>false,'created_at'=>gmdate('c')];
    foreach(creative_fields() as $field)$p[$field]='';
    return $p;
}
function creative_rate($v):float {
    if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>10000)throw new RuntimeException('Tarifa no válida.');
    return (float)$v;
}
function creative_spent(array $p):float {return array_sum(array_map(static function($x){return (float)($x['charged']??$x['reserved']??0);},$p['ledger']));}
function creative_quote(array $p,array $b):array{
    $provider=(string)($b['provider']??'');$model=trim(creative_text($b['model']??'',180));$prompt=creative_text($b['prompt']??'',1500000);
    if(!isset(creative_providers()[$provider])||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_.:/@+ -]{0,179}$~D',$model)||trim($prompt)==='')throw new RuntimeException('Selecciona proveedor, modelo y prompt.');
    $max=(int)($b['max_output']??0);if($max<64||$max>32768)throw new RuntimeException('Límite de salida: 64–32768 tokens.');
    $in=creative_rate($b['input_rate']??null);$out=creative_rate($b['output_rate']??null);
    if(!creative_local($provider)&&($in<=0||$out<=0))throw new RuntimeException('Confirma las tarifas máximas en EUR/millón; para servicios remotos no se admite tarifa cero.');
    if(creative_local($provider)){$in=0;$out=0;}
    // Bytes UTF-8 + margen para protocolo: estimación conservadora, no contador oficial.
    $upper=strlen($prompt)+2048;
    $reserved=ceil((($upper*$in+$max*$out)/1000000)*1000000)/1000000;
    $spent=creative_spent($p);
    return compact('provider','model','prompt','max','in','out','upper','reserved','spent')+['remaining'=>max(0,min(5.0,(float)$p['budget'])-$spent),'allowed'=>creative_local($provider)||$spent+$reserved<=min(5.0,(float)$p['budget'])+1e-9];
}
function creative_http(string $url,array $headers,array $payload):array{
    if(!function_exists('curl_init'))throw new RuntimeException('La extensión PHP cURL no está habilitada. Usa modo manual o instala cURL con TLS seguro.');
    $ch=curl_init($url);$json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>240,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_NOPROXY=>'127.0.0.1,localhost']);
    $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if(!is_string($raw)||$status<200||$status>=300)throw new RuntimeException('Petición no confirmada (HTTP '.$status.'). Se mantiene la reserva para evitar cargos duplicados.');
    return json_decode($raw,true,128,JSON_THROW_ON_ERROR);
}
function creative_call(array $q,string $key):array{
    [$url,$limit]=creative_providers()[$q['provider']];$headers=['Content-Type: application/json'];
    $payload=['model'=>$q['model'],'messages'=>[['role'=>'user','content'=>$q['prompt']]],$limit=>$q['max']];
    if($q['provider']==='anthropic'){$headers[]='x-api-key: '.$key;$headers[]='anthropic-version: 2023-06-01';}
    elseif($key!=='')$headers[]='Authorization: Bearer '.$key;
    if($q['provider']==='openrouter')$payload['provider']=['allow_fallbacks'=>false];
    $r=creative_http($url,$headers,$payload);
    if($q['provider']==='anthropic'){
        $text='';foreach($r['content']??[] as $part)if(($part['type']??'')==='text')$text.=$part['text'];
        $input=$r['usage']['input_tokens']??null;
        if(is_int($input))$input+=(int)($r['usage']['cache_creation_input_tokens']??0)+(int)($r['usage']['cache_read_input_tokens']??0);
        $output=$r['usage']['output_tokens']??null;$finish=$r['stop_reason']??'';
    }else{
        $text=$r['choices'][0]['message']['content']??'';$input=$r['usage']['prompt_tokens']??null;$output=$r['usage']['completion_tokens']??null;$finish=$r['choices'][0]['finish_reason']??'';
    }
    if(!is_string($text)||trim($text)==='')throw new RuntimeException('No se recibió texto utilizable. Reserva pendiente de conciliación.');
    $charged=is_int($input)&&is_int($output)&&$input>=0&&$output>=0?($input*$q['in']+$output*$q['out'])/1000000:null;
    return ['text'=>$text,'input'=>$input,'output'=>$output,'charged'=>$charged,'finish'=>$finish,'model'=>$r['model']??$q['model'],'usage'=>$r['usage']??null];
}
function creative_cos(array $a,array $b):float{
    if(count($a)!==count($b)||!count($a))throw new RuntimeException('Dimensiones de embeddings incompatibles.');
    $ab=0.0;$aa=0.0;$bb=0.0;foreach($a as $i=>$v){if(!is_numeric($v)||!is_numeric($b[$i]))throw new RuntimeException('Vector inválido.');$ab+=$v*$b[$i];$aa+=$v*$v;$bb+=$b[$i]*$b[$i];}
    return ($aa>0&&$bb>0)?$ab/sqrt($aa*$bb):0.0;
}
function creative_embed(string $model,array $inputs):array{
    $r=creative_http('http://127.0.0.1:11434/api/embed',['Content-Type: application/json'],['model'=>$model,'input'=>$inputs,'truncate'=>false]);
    $vectors=$r['embeddings']??null;
    if(!is_array($vectors)||count($vectors)!==count($inputs))throw new RuntimeException('Ollama no devolvió todos los embeddings.');
    return $vectors;
}
function creative_semantic(array $p,array $b):array{
    if(!defined('ATREYU_TRUSTED_DESKTOP')&&getenv('ATREYU_ENABLE_LOCAL_AI')!=='1')throw new RuntimeException('Ollama local no está habilitado en el servidor.');
    $model=creative_text($b['model']??'',180);$query=creative_text($b['query']??'',12000);$n=(int)($b['chapter']??0);
    if(!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_.:/-]{0,179}$~D',$model)||trim($query)===''||$n<1||$n>$p['target'])throw new RuntimeException('Consulta, modelo local o capítulo inválido.');
    $docs=[];foreach($p['chapters'] as $k=>$v){if((int)$k>=$n-2)continue;
        $parts=preg_split('/\n\s*\n/u',trim($v['text']));$chunk='';$start=1;
        foreach($parts as $i=>$part){if(strlen($chunk)+strlen($part)>2500&&$chunk!==''){$docs[]=['chapter'=>(int)$k,'paragraph'=>$start,'text'=>$chunk];$chunk='';$start=$i+1;}
            $chunk.=($chunk?"\n\n":'').$part;
        }
        if($chunk!=='')$docs[]=['chapter'=>(int)$k,'paragraph'=>$start,'text'=>$chunk];
    }
    if(!$docs)return [];
    if(count($docs)>2000)throw new RuntimeException('El índice supera el límite de esta versión. Usa recuperación léxica o una consulta más acotada.');
    $q=creative_embed($model,[$query])[0];$cache=STORAGE_DIR.'/tmp/creative-embeddings';
    if(!is_dir($cache)&&!mkdir($cache,0700,true))throw new RuntimeException('No se pudo crear caché local.');
    foreach(array_chunk($docs,16,true) as $batch){$missing=[];$keys=[];
        foreach($batch as $i=>$d){$key=hash('sha256',$model."\0".$d['text']);$keys[$i]=$cache.'/'.$key.'.json';$val=is_file($keys[$i])?json_decode((string)file_get_contents($keys[$i]),true):null;
            if(is_array($val)&&count($val)===count($q))$docs[$i]['score']=creative_cos($q,$val);else $missing[$i]=$d['text'];}
        if($missing){$vectors=creative_embed($model,array_values($missing));$j=0;foreach($missing as $i=>$t){$v=$vectors[$j++];$docs[$i]['score']=creative_cos($q,$v);file_put_contents($keys[$i],json_encode($v,JSON_THROW_ON_ERROR),LOCK_EX);@chmod($keys[$i],0600);}}
    }
    usort($docs,static function($a,$b){return $b['score']<=>$a['score'];});return array_slice($docs,0,12);
}
// Revisar una fuente previa invalida la continuidad dependiente sin borrar texto ni versiones.
function creative_ready_before(array $p,int $chapter):bool{
    for($i=1;$i<$chapter;$i++)if(empty($p['chapters'][$i]['memory_reviewed'])||!empty($p['chapters'][$i]['continuity_stale']))return false;
    return true;
}
function creative_invalidate_after(array &$p,int $chapter):void{
    foreach($p['chapters'] as $k=>&$v)if((int)$k>$chapter){$v['memory_reviewed']=false;$v['continuity_stale']=true;}unset($v);
    foreach($p['facts'] as &$f)if($f['chapter']>$chapter)$f['valid']=false;unset($f);
}
function creative_dispatch(string $action):void{
    if ($action==='kindle_export') {
        require_once __DIR__.'/KindleExport.php';
        kindle_export();
    }
    if(strpos($action,'creative_')!==0)return;
    require_auth();check_csrf();
    if($_SERVER['REQUEST_METHOD']!=='POST')json_response(['ok'=>false,'error'=>'Método no permitido'],405);
    $raw=file_get_contents('php://input',false,null,0,1800000);$b=json_decode((string)$raw,true,128,JSON_THROW_ON_ERROR);
    if(!is_array($b))throw new RuntimeException('Petición no válida.');
    // El cerrojo vive fuera de storage: no desaparece al restaurar la biblioteca.
    $lock=fopen(LIBRARY_BASE.'/.creative.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('No se pudo reservar la biblioteca.');
    register_shutdown_function(static function()use($lock){flock($lock,LOCK_UN);fclose($lock);});
    $db=load_db();
    if($action==='creative_list'){
        $list=[];foreach($db['creative_projects']??[] as $p)$list[]=['id'=>$p['id'],'title'=>$p['title'],'author'=>$p['author'],'chapters'=>count($p['chapters']),'target'=>$p['target'],'spent'=>creative_spent($p),'budget'=>$p['budget']];
        json_response(['ok'=>true,'projects'=>$list,'providers'=>array_keys(creative_providers()),'curl'=>function_exists('curl_init'),'desktop'=>defined('ATREYU_TRUSTED_DESKTOP'),'prompts'=>json_decode(file_get_contents(__DIR__.'/prompts.json'),true)]);
    }
    if($action==='creative_new'){$p=creative_new($b);creative_save($db,$p);json_response(['ok'=>true,'id'=>$p['id']]);}
    $p=creative_project($db,(string)($b['id']??''));
    if($action==='creative_get'){
        $public=$p;foreach($public['benchmark'] as &$row)unset($row['model']);unset($row);
        usort($public['benchmark'],static function($a,$b){return strcmp($a['code'],$b['code']);});
        json_response(['ok'=>true,'project'=>$public,'spent'=>creative_spent($p)]);
    }
    if($action==='creative_reveal'){
        if(($b['confirm']??'')!=='REVELAR')throw new RuntimeException('Confirmación de revelación obligatoria.');
        $rows=[];foreach($p['benchmark'] as $row){
            if(!$row['scores'])throw new RuntimeException('Evalúa todos los candidatos antes de revelar los modelos.');
            $rows[]=['code'=>$row['code'],'model'=>$row['model'],'test'=>$row['test'],'scores'=>$row['scores'],'prompt_sha256'=>$row['prompt_sha256']??null];
        }
        json_response(['ok'=>true,'results'=>$rows]);
    }
    if($action==='creative_semantic')json_response(['ok'=>true,'passages'=>creative_semantic($p,$b)]);
    if($action==='creative_bench_preview'){
        $prepared=bench_prompt($b);unset($prepared['prompt']);json_response(['ok'=>true,'preview'=>$prepared]);
    }
    if($action==='creative_quote'){$q=creative_quote($p,$b);unset($q['prompt']);json_response(['ok'=>true,'quote'=>$q]);}
    if((int)($b['revision']??-1)!==(int)$p['revision'])json_response(['ok'=>false,'error'=>'El proyecto cambió. Recarga antes de guardar.'],409);
    if($action==='creative_bench_local'){
        $r=bench_local_run($b);$p['local_benchmarks'][]=$r;creative_save($db,$p);json_response(['ok'=>true,'result'=>$r]);
    }elseif($action==='creative_plan'){
        if($p['approved']||$p['plan_approved'])throw new RuntimeException('Plan congelado. Reabre de forma expresa.');
        $changed=false;foreach(creative_fields() as $f){$value=creative_text($b[$f]??'',250000);if($p[$f]!==$value)$changed=true;$p[$f]=$value;}
        if($changed&&$p['chapters'])creative_invalidate_after($p,0);
    }elseif($action==='creative_approve_plan'){
        if(!$p['biblia']||!$p['escaleta'])throw new RuntimeException('Completa biblia y escaleta antes de aprobar.');
        $p['plan_approved']=true;
    }elseif($action==='creative_reopen'){
        if(($b['confirm']??'')!=='REABRIR')throw new RuntimeException('Confirmación obligatoria.');
        $p['approved']=false;$p['plan_approved']=false;
    }elseif($action==='creative_approve'){
        for($i=1;$i<=$p['target'];$i++)if(empty($p['chapters'][$i])||empty($p['chapters'][$i]['memory_reviewed'])||!empty($p['chapters'][$i]['continuity_stale']))throw new RuntimeException('Faltan capítulos completos o revisión de continuidad del capítulo '.$i.'.');
        if(!$p['plan_approved'])throw new RuntimeException('Aprueba el plan antes del manuscrito.');
        if(($b['confirm']??'')!=='APROBAR')throw new RuntimeException('Confirmación obligatoria.');
        $p['approved']=true;$p['approval_at']=gmdate('c');
    }elseif($action==='creative_chapter'){
        if(!$p['plan_approved']||$p['approved'])throw new RuntimeException('Aprueba el plan y mantén la fase creativa abierta.');
        $n=(int)($b['chapter']??0);$text=trim(creative_text($b['text']??'',500000));$min=(int)($b['min_words']??200);
        if($n<1||$n>$p['target']||!creative_ready_before($p,$n)||$min<100||!preg_match('/^#{1,3}\s+Cap[ií]tulo\s+'.$n.'(?:\D|$)/iu',$text)||creative_count($text)<$min||preg_match('/\[(?:pendiente|continuar|insertar|resumen)\]|\bTODO\b/i',$text)||($n>1&&empty($p['chapters'][$n-1])))throw new RuntimeException('Capítulo incompleto, fuera de secuencia o con marcadores.');
        foreach($p['chapters'] as $k=>$v)if((int)$k!==$n&&trim($v['text'])===$text)throw new RuntimeException('Capítulo duplicado.');
        $old=$p['chapters'][$n]??null;
        if($old&&($b['replace']??false)!==true)throw new RuntimeException('Confirma reescritura para conservar versión anterior.');
        $versions=$old['versions']??[];if($old)$versions[]=['text'=>$old['text'],'date'=>$old['date']];
        $p['chapters'][$n]=['text'=>$text,'words'=>creative_count($text),'date'=>gmdate('c'),'versions'=>$versions,'memory_reviewed'=>false,'continuity_stale'=>false];
        if($old)creative_invalidate_after($p,$n);
        // Las citas que ya no existen se conservan como incidencias, no como hechos válidos.
        foreach($p['facts'] as &$f)if($f['chapter']===$n)$f['valid']=($f['valid']??true)&&strpos($text,$f['quote'])!==false;unset($f);
    }elseif($action==='creative_memory'){
        $n=(int)($b['chapter']??0);
        if($p['approved']||!$p['plan_approved']||!isset($p['chapters'][$n])||!creative_ready_before($p,$n))throw new RuntimeException('Capítulo no disponible para actualizar memoria.');
        $facts=$b['facts']??[];
        if(!is_array($facts)||count($facts)>100)throw new RuntimeException('Registro de hechos no válido.');
        $new=[];
        foreach($facts as $f){
            if(!is_array($f))throw new RuntimeException('Hecho no válido.');
            $quote=creative_text($f['quote']??'',10000);$fact=trim(creative_text($f['fact']??'',10000));$kind=(string)($f['kind']??'');
            if(!in_array($kind,['acontecimiento','personaje','cronologia','pista','conocimiento','estilo'],true)||$fact===''||trim($quote)===''||strpos($p['chapters'][$n]['text'],$quote)===false)throw new RuntimeException('La memoria contiene una cita que no coincide exactamente con el texto.');
            $new[]=['chapter'=>$n,'quote'=>$quote,'fact'=>$fact,'kind'=>$kind,'valid'=>true];
        }
        foreach($new as $f){$exists=false;foreach($p['facts'] as &$old)if($old['chapter']===$n&&$old['quote']===$f['quote']&&$old['fact']===$f['fact']){$exists=true;$old['valid']=true;break;}unset($old);if(!$exists)$p['facts'][]=$f;}
        if(!$new&&($b['confirmed']??false)!==true)throw new RuntimeException('Memoria vacía: requiere revisar manualmente el capítulo.');
        if(!empty($p['chapters'][$n]['continuity_stale'])&&($b['confirmed']??false)!==true)throw new RuntimeException('La reescritura requiere revisión humana explícita de este capítulo dependiente.');
        $p['chapters'][$n]['memory_reviewed']=true;$p['chapters'][$n]['continuity_stale']=false;
    }elseif($action==='creative_fact'){
        if($p['approved'])throw new RuntimeException('Manuscrito aprobado; reabre para modificar continuidad.');
        $n=(int)($b['chapter']??0);$quote=creative_text($b['quote']??'',10000);$fact=trim(creative_text($b['fact']??'',10000));$kind=(string)($b['kind']??'');
        if(!in_array($kind,['acontecimiento','personaje','cronologia','pista','conocimiento','estilo'],true)||$fact===''||trim($quote)===''||!isset($p['chapters'][$n])||strpos($p['chapters'][$n]['text'],$quote)===false)throw new RuntimeException('El hecho requiere una cita literal del capítulo indicado.');
        $p['facts'][]=['chapter'=>$n,'quote'=>$quote,'fact'=>$fact,'kind'=>$kind,'valid'=>true];
    }elseif($action==='creative_report'){
        $p['reports'][]=['prompt'=>creative_text($b['prompt_id']??'',10),'text'=>creative_text($b['text']??'',1000000),'date'=>gmdate('c')];
    }elseif($action==='creative_benchmark'){
        $text=creative_text($b['text']??'',500000);$label=creative_text($b['model']??'',180);$test=creative_text($b['test']??'',80);
        if(trim($text)===''||trim($label)==='')throw new RuntimeException('Faltan texto o modelo.');
        $prompt=creative_text($b['prompt']??'',1500000);
        if(trim($prompt)==='')throw new RuntimeException('Prepara el prompt de prueba antes de registrar un candidato.');
        $p['benchmark'][]=['code'=>bin2hex(random_bytes(5)),'test'=>$test,'model'=>$label,'text'=>$text,'scores'=>[],'prompt_sha256'=>hash('sha256',$prompt)];
    }elseif($action==='creative_score'){
        $code=(string)($b['code']??'');$values=$b['scores']??[];$weights=[15,15,10,10,10,10,10,10,5,5];$total=0;
        if(!is_array($values)||count($values)!==10)throw new RuntimeException('Se requieren diez notas.');
        foreach($weights as $i=>$w){$v=$values[$i]??null;if(!is_numeric($v)||$v<0||$v>10)throw new RuntimeException('Notas de 0 a 10.');$total+=$v*$w/100;}
        $found=false;foreach($p['benchmark'] as &$row)if($row['code']===$code){$row['scores'][]=['values'=>$values,'total'=>$total,'note'=>creative_text($b['note']??'',5000)];$found=true;}unset($row);
        if(!$found)throw new RuntimeException('Código no válido.');
    }elseif($action==='creative_budget'){
        $budget=creative_rate($b['budget']??null);if($budget<creative_spent($p)||$budget>5)throw new RuntimeException('Límite inferior al consumo o superior a 5 EUR.');
        $p['budget']=$budget;
    }elseif($action==='creative_run'){
        $q=creative_quote($p,$b);
        if(!$q['allowed']||($b['authorize']??false)!==true)throw new RuntimeException('Presupuesto insuficiente o autorización no confirmada.');
        if(!function_exists('curl_init'))throw new RuntimeException('PHP cURL no disponible; no se ha enviado ninguna petición.');
        if(creative_local($q['provider'])&&!defined('ATREYU_TRUSTED_DESKTOP')&&getenv('ATREYU_ENABLE_LOCAL_AI')!=='1')throw new RuntimeException('Modelos locales desactivados en el servidor web.');
        $key=creative_text($b['key']??'',1000);
        if($key==='')$key=(string)getenv('ATREYU_API_'.strtoupper($q['provider']));
        if(!creative_local($q['provider'])&&trim($key)==='')throw new RuntimeException('Falta la clave API.');
        if(preg_match('/[\r\n]/',$key))throw new RuntimeException('Clave API no válida.');
        $idx=count($p['ledger']);$p['ledger'][]=['id'=>uid('call'),'provider'=>$q['provider'],'model'=>$q['model'],'reserved'=>$q['reserved'],'status'=>'reserved','date'=>gmdate('c'),'input_rate'=>$q['in'],'output_rate'=>$q['out']];creative_save($db,$p);
        $db=load_db();$p=creative_project($db,$p['id']);
        try{$r=creative_call($q,$key);}
        catch(Throwable $e){$p['ledger'][$idx]['status']='uncertain';creative_save($db,$p);throw new RuntimeException('Petición no confirmada. Reserva conservada; consulta la facturación antes de reintentar.');}
        $p['ledger'][$idx]['status']=$r['charged']===null?'uncertain':'reported';$p['ledger'][$idx]['input']=$r['input'];$p['ledger'][$idx]['output']=$r['output'];$p['ledger'][$idx]['charged']=$r['charged'];$p['ledger'][$idx]['finish']=$r['finish'];
        // Conserva incluso una salida truncada, pero no la añade como capítulo.
        $p['reports'][]=['prompt'=>'API','text'=>$r['text'],'date'=>gmdate('c'),'finish'=>$r['finish']];creative_save($db,$p);
        json_response(['ok'=>true,'result'=>$r]);
    }else throw new RuntimeException('Acción creativa desconocida.');
    creative_save($db,$p);json_response(['ok'=>true]);
}
