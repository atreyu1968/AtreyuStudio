<?php
declare(strict_types=1);

/** Publication tracking is independent of generated PDF/EPUB files. */
function print_pub_formats(): array {return ['paperback'=>'Tapa blanda','hardcover'=>'Tapa dura'];}
function print_pub_states(): array {return [
    'unpublished'=>'No publicado','planned'=>'Planificado','review'=>'En revisión KDP',
    'rejected'=>'Requiere correcciones','published'=>'Publicado','withdrawn'=>'Retirado'
];}
function print_pub_id(string $key,string $language,string $binding): string {
    return 'pubprint_'.substr(hash('sha256',json_encode([$key,$language,$binding],JSON_UNESCAPED_UNICODE)),0,32);
}
function print_pub_defaults(): array {
    return ['status'=>'unpublished','planned_date'=>'','publication_date'=>'','isbn'=>'','asin'=>'','store_url'=>'','notes'=>'','history'=>[],'updated_at'=>null];
}
function print_pub_snapshot(array $row): array {
    $out=[];foreach(['status','planned_date','publication_date','isbn','asin','store_url','notes'] as $k)$out[$k]=(string)($row[$k]??print_pub_defaults()[$k]);return $out;
}
/** Build a catalogue for each project + language; saved entries survive deletion of files. */
function print_pub_catalog(array $db): array {
    $sources=[];$projects=[];$publishers=[];$builds=[];
    foreach($db['projects']??[] as $p)$projects[$p['id']]=$p;
    foreach($db['publishers']??[] as $p)$publishers[$p['id']]=$p['name']??'';
    $add=function(array $b, bool $isBuild=false)use(&$sources,$projects,$publishers){
        $project=(string)($b['project_id']??'');$bid=(string)($isBuild?($b['id']??''):($b['build_id']??''));
        if(!$project&&!$bid)return;
        $key=$project!==''?'project:'.$project:'build:'.$bid;
        $p=$projects[$project]??[];$lang=(string)($b['language']??$p['language']??'es');
        if($lang==='')$lang='es';
        $idx=$key.'|'.$lang;$pub=(string)($b['publisher_id']??$p['publisher_id']??'');
        $item=['source_key'=>$key,'project_id'=>$project,'language'=>$lang,
            'title'=>(string)($b['title']??$p['title']??'Sin título'),'author'=>(string)($b['author']??$p['author_name']??''),
            'publisher'=>(string)($b['publisher']??$publishers[$pub]??''),'publisher_id'=>$pub,
            'author_id'=>(string)($b['author_id']??$p['author_id']??''),'series_id'=>(string)($b['series_id']??$p['series_id']??'')];
        if(!isset($sources[$idx]))$sources[$idx]=$item;
    };
    // Builds are normally newest first; explicit sort avoids any dependence on database order.
    $sorted=$db['builds']??[];usort($sorted,function($a,$b){return strcmp((string)($b['created_at']??''),(string)($a['created_at']??''));});
    foreach($sorted as $b){$builds[$b['id']]=$b;$add($b,true);}
    foreach($projects as $p)$add(['project_id'=>$p['id'],'language'=>$p['language']??'es','title'=>$p['title']??'Sin título']);
    foreach($db['print_packages']??[] as $pkg)$add($pkg);
    foreach($db['print_editions']??[] as $ed) {
        $bid=(string)($ed['build_id']??'');
        if(isset($builds[$bid]))continue;
        $add($ed);
    }
    $catalog=[];
    foreach($sources as $s)foreach(print_pub_formats() as $binding=>$label){
        $id=print_pub_id($s['source_key'],$s['language'],$binding);
        $catalog[$id]=array_merge(print_pub_defaults(),$s,['id'=>$id,'binding'=>$binding,'format'=>$binding,'source_available'=>true]);
    }
    foreach($db['print_publications']??[] as $saved){
        if(!is_array($saved)||empty($saved['id'])||!isset(print_pub_formats()[$saved['binding']??'']))continue;
        $id=$saved['id'];$current=$catalog[$id]??null;
        $row=array_merge(print_pub_defaults(),$saved,['format'=>$saved['binding'],'source_available'=>$current!==null]);
        if($current!==null)foreach(['source_key','project_id','language','title','author','publisher','publisher_id','author_id','series_id'] as $k)$row[$k]=$current[$k];
        $catalog[$id]=$row;
    }
    return array_values($catalog);
}
function print_pub_date(string $s): bool {
    if($s==='')return true;
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s))return false;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
    return $d!==false && $d->format('Y-m-d')===$s;
}
function print_pub_isbn(string $s): bool {
    if($s==='')return true;
    $s=strtoupper(preg_replace('/[ -]/','',$s)??'');
    if(preg_match('/^\d{13}$/D',$s)){
        if(substr($s,0,3)!=='978'&&substr($s,0,3)!=='979')return false;
        $sum=0;for($i=0;$i<13;$i++)$sum+=(int)$s[$i]*($i%2===0?1:3);return $sum%10===0;
    }
    if(preg_match('/^\d{9}[\dX]$/D',$s)){
        $sum=0;for($i=0;$i<10;$i++)$sum+=($s[$i]==='X'?10:(int)$s[$i])*(10-$i);return $sum%11===0;
    }
    return false;
}
function print_pub_save(array &$db,array $input,string $actor): array {
    $id=(string)($input['id']??'');$row=find_record(print_pub_catalog($db),$id);
    if(!$row)throw new InvalidArgumentException('Edición impresa no encontrada.');
    $status=(string)($input['status']??'');
    if(!isset(print_pub_states()[$status]))throw new InvalidArgumentException('Estado no válido.');
    $planned=trim((string)($input['planned_date']??''));$actual=trim((string)($input['publication_date']??''));
    if(!print_pub_date($planned)||!print_pub_date($actual))throw new InvalidArgumentException('Fecha no válida.');
    if($status==='planned'&&$planned==='')throw new InvalidArgumentException('Indique la fecha prevista.');
    if($status==='published'&&$actual==='')throw new InvalidArgumentException('Indique la fecha real de publicación.');
    $today=(new DateTimeImmutable('today',new DateTimeZone('Atlantic/Canary')))->format('Y-m-d');
    if($actual!==''&&$actual>$today)throw new InvalidArgumentException('La fecha real no puede ser futura. Use fecha prevista.');
    $isbn=trim((string)($input['isbn']??''));
    if(strlen($isbn)>22||!print_pub_isbn($isbn))throw new InvalidArgumentException('ISBN no válido. Revise sus dígitos de control.');
    $asin=strtoupper(trim((string)($input['asin']??'')));
    if($asin!==''&&!preg_match('/^[A-Z0-9]{10}$/D',$asin))throw new InvalidArgumentException('ASIN no válido (10 caracteres alfanuméricos).');
    $url=trim((string)($input['store_url']??''));
    if($url!==''&&(strlen($url)>2000||!filter_var($url,FILTER_VALIDATE_URL)||strtolower((string)parse_url($url,PHP_URL_SCHEME))!=='https'))throw new InvalidArgumentException('La URL de venta debe ser una dirección HTTPS válida.');
    $notes=trim((string)($input['notes']??''));
    if(strlen($notes)>8000||preg_match('//u',$notes)!==1)throw new InvalidArgumentException('Observaciones demasiado largas o no válidas.');
    $before=print_pub_snapshot($row);$next=['status'=>$status,'planned_date'=>$planned,'publication_date'=>$actual,'isbn'=>$isbn,'asin'=>$asin,'store_url'=>$url,'notes'=>$notes];
    if($before===$next)return $row;
    $now=gmdate('c');
    $history=is_array($row['history']??null)?$row['history']:[];
    $history[]=['id'=>uid('pubhist'),'at'=>$now,'actor'=>$actor,'before'=>$before,'after'=>$next];
    $row=array_merge($row,$next,['history'=>$history,'updated_at'=>$now]);
    $saved=$row;unset($saved['source_available'],$saved['format']);
    $found=false;foreach($db['print_publications'] as $i=>$old)if(($old['id']??'')===$id){$db['print_publications'][$i]=$saved;$found=true;break;}
    if(!$found)$db['print_publications'][]=$saved;
    return $row;
}
