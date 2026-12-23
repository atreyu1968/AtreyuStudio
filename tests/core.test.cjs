const assert=require('node:assert/strict'), C=require('../creative/creative-core'), prompts=require('../creative/prompts.json');
const p={title:'El último telegrama',author:'Javier González',target:36,chapters:{},facts:[],biblia:'Lisboa, 1943. Alejandro y Elena.',escaleta:'Capítulo 30: reaparece la llave de latón.'};
for(let n=1;n<30;n++)p.chapters[n]={text:'## Capítulo '+n+'\n\n'+(n===1?'Alejandro recogió una llave de latón con una marca azul.':'En la oficina transcurrió otra jornada sin novedades. '+n)+'\n\n'+('Una conversación entre funcionarios. ').repeat(10)};
p.facts.push({chapter:1,kind:'pista',fact:'La llave de latón tiene marca azul.',quote:'una llave de latón con una marca azul.'});
p.facts.push({chapter:1,kind:'pista',fact:'FALSO',quote:'cita inexistente'});
const c=C.context(p,30,'Recupera la llave marcada',90000,'memory');
assert.match(c,/Capítulo 29/);assert.match(c,/Capítulo 28/);assert.match(c,/marca azul/);assert.match(c,/Texto recuperado: cap\. 1/);assert.doesNotMatch(c,/FALSO/);assert.throws(()=>C.context(p,30,'x',10));
assert.equal(C.next(p),30);assert.equal(C.block(30),5);assert.equal(C.block(31),6);
assert.equal(C.checkChapter(p,30,'## Capítulo 30\n\n'+('texto '.repeat(200)),100).length,0);
assert.ok(C.checkChapter(p,30,'## Capítulo 29\n\ntexto',100).length);
assert.ok(C.checkChapter(p,30,'## Capítulo 30\n\n[pendiente] '+('texto '.repeat(200)),100).length);
assert.ok(C.checkChapter({...p,chapters:{}},2,'## Capítulo 2\n\n'+('texto '.repeat(200)),100).length);
assert.equal(C.weighted(Array(10).fill(8),[15,15,10,10,10,10,10,10,5,5]),8);
assert.equal(prompts.length,37);assert.equal(new Set(prompts.map(v=>v[0])).size,37);
assert.match(C.manuscript(p),/## Capítulo 29/);
assert.match(C.context(JSON.parse(JSON.stringify(p)),30,'llave',90000),/marca azul/);
console.log('PASS: 15 assertions, retrieval 1→30, missing evidence, chapters, budgeted context, restart, rubric, prompts.');

// Large synthetic fixture: 36 chapters, roughly 100,000 words, 1,000+ facts.
const large={title:'Prueba de escala',author:'Ficticio',target:37,chapters:{},facts:[],biblia:'Lisboa, 1943. Elena y Alejandro.',escaleta:'Capítulo 37: reaparece el objeto del capítulo 1.'};
for(let n=1;n<=36;n++){
 let parts=['## Capítulo '+n];
 for(let k=0;k<30;k++){
  const fact=n===1&&k===0?'El relicario de ámbar pertenecía a Inés.':'La oficina registró el documento '+n+'-'+k+'.';
  const para=fact+' '+('Durante la jornada los funcionarios revisaron sus documentos y aguardaron nuevas instrucciones. ').repeat(8);
  parts.push(para);large.facts.push({chapter:n,kind:n===1&&k===0?'pista':'acontecimiento',fact,quote:fact,valid:true});
 }
 large.chapters[n]={text:parts.join('\n\n'),memory_reviewed:true};
}
const total=C.words(C.manuscript(large));assert.ok(total>100000);
const ctx=C.context(large,37,'¿Quién poseía el relicario de ámbar?',90000);
assert.ok(ctx.length<=90000);assert.match(ctx,/relicario de ámbar pertenecía a Inés/);assert.match(ctx,/Capítulo 36/);assert.match(ctx,/Capítulo 35/);assert.match(ctx,/hechos visibles/);assert.match(ctx,/Texto recuperado: cap\. 1/);
large.facts[0].valid=false;
const cf=C.context(large,37,'relicario de ámbar',90000);
assert.doesNotMatch(cf,/pista: El relicario/); // original passage remains independently available
console.log('PASS: synthetic '+total+' words, '+large.facts.length+' facts, bounded context '+ctx.length+' chars, chapter 1→37 evidence.');
