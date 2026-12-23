<?php
declare(strict_types=1);
function uid($p){return $p.'_'.bin2hex(random_bytes(8));}
require __DIR__.'/../creative/Creative.php';
function check($s,$v){if(!$v)throw new RuntimeException('FAIL '.$s);echo "PASS $s\n";}
$p=creative_new(['title'=>'El último telegrama','author'=>'Prueba','target'=>36,'words'=>100000]);
check('presupuesto inicial',$p['budget']===5.0&&$p['goal']===3.0);
$b=['provider'=>'openai','model'=>'test','prompt'=>str_repeat('x',1000),'max_output'=>4000,'input_rate'=>1,'output_rate'=>5];
$q=creative_quote($p,$b);
check('reserva antes de enviar',$q['reserved']>0&&$q['allowed']);
$p['ledger']=[['reserved'=>5.0,'charged'=>null]];
$q=creative_quote($p,$b);check('reserva incierta bloquea',!$q['allowed']);
$p['ledger']=[['reserved'=>5,'charged'=>0.1]];check('conciliación uso',abs(creative_spent($p)-.1)<.00001);
try{creative_quote($p,array_replace($b,['input_rate'=>0]));throw new RuntimeException('Tarifa cero admitida');}catch(RuntimeException $e){check('tarifa remota cero rechazada',strpos($e->getMessage(),'tarifas')!==false);}
$q=creative_quote($p,array_replace($b,['provider'=>'ollama']));check('local gratuito',$q['reserved']===0.0);
check('9 proveedores',count(creative_providers())===9);

check('cosine identical',abs(creative_cos([1,2],[1,2])-1)<0.00001);check('cosine orthogonal',creative_cos([1,0],[0,1])===0.0);

$p['ledger']=[];$p['budget']=20;
$q=creative_quote($p,array_replace($b,['input_rate'=>1000,'output_rate'=>1000]));check('legacy budget clamped to 5',!$q['allowed']);
$p['chapters']=[1=>['memory_reviewed'=>true],2=>['memory_reviewed'=>true],3=>['memory_reviewed'=>true]];$p['facts']=[['chapter'=>2,'valid'=>true]];
creative_invalidate_after($p,1);check('dependent continuity invalidated',!creative_ready_before($p,4)&&$p['chapters'][2]['continuity_stale']&&!$p['facts'][0]['valid']);
$fixture=bench_fixture();$p=bench_project();
check('synthetic fixed fixture',count($p['chapters'])===29&&count($fixture['questions'])===5);
$recent=bench_prompt(['strategy'=>'recent']);$full=bench_prompt(['strategy'=>'full']);$memory=bench_prompt(['strategy'=>'memory']);$lexical=bench_prompt(['strategy'=>'lexical']);
check('recent baseline missing distant evidence',$recent['evidence']===0);
check('memory and full recover all five',$full['evidence']===5&&$memory['evidence']===5&&$memory['context_chars']<$full['context_chars']);
check('lexical recovers all five',$lexical['evidence']===5&&$lexical['context_chars']<$full['context_chars']);
$answers=[];foreach($fixture['questions'] as $x)$answers[$x['id']]=['answer'=>$x['answer'],'chapter'=>$x['chapter']];
check('exact benchmark scoring',bench_evaluate(json_encode($answers))['correct']===5);
$answers['q1']['chapter']=2;
check('incorrect source chapter penalized',bench_evaluate(json_encode($answers))['correct']===4);
check('malformed output not credited',bench_evaluate('not JSON')['correct']===0);
try{bench_local_run(['provider'=>'openai','authorize'=>true]);throw new RuntimeException('provider allowed');}catch(RuntimeException $e){check('remote benchmark forbidden',strpos($e->getMessage(),'sólo')!==false);}
