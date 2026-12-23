/* Núcleo compartido, sin dependencias ni red. */
(function(root,factory){const v=factory();if(typeof module==='object')module.exports=v;else root.AtCreative=v;})(typeof globalThis==='object'?globalThis:this,function(){
'use strict';
const fields=['premisa','biblia','escaleta','personajes','cronologia','secretos','estilo','documentacion','canon'];
const norm=s=>String(s||'').normalize('NFD').replace(/\p{M}/gu,'').toLowerCase();
const stop=new Set('para pero como cuando desde donde sobre esta este esto estas estos aquello aquella tiene tenia tienen haber entre porque hasta hacia algo todo toda todos todas ellos ellas unos unas mismo misma puede cada hace sido ser sus del los las una con por que sin mas muy fue era esa ese eso'.split(' '));
function terms(s){return norm(s).match(/[a-z0-9]{3,}/g)?.filter(x=>!stop.has(x))||[]}
function words(s){return String(s||'').match(/[\p{L}\p{N}]+(?:[-’'][\p{L}\p{N}]+)*/gu)?.length||0}
function blocks(s){return String(s||'').trim().split(/\n\s*\n/).filter(Boolean)}
function score(query, docs){const q=new Set(terms(query)), df=new Map();const sets=docs.map(d=>new Set(terms(d.text)));for(const t of q)df.set(t,sets.filter(s=>s.has(t)).length);return docs.map((d,i)=>({...d,score:[...q].reduce((a,t)=>a+(sets[i].has(t)?Math.log(1+(docs.length+1)/(1+df.get(t))):0),0)/Math.sqrt(Math.max(1,sets[i].size))})).sort((a,b)=>b.score-a.score||b.chapter-a.chapter)}
function context(p,n,task='',limit=90000,mode='memory'){
 if(!Number.isInteger(n)||n<1||!Number.isInteger(limit)||limit<1||limit>500000)throw Error('Capítulo o límite inválido');
 const chapter=p.chapters||{},before=Object.entries(chapter).map(([k,v])=>({chapter:+k,text:v.text})).filter(d=>d.chapter<n).sort((a,b)=>a.chapter-b.chapter);
 const sections=[];let size=0;
 const add=(label,t,mandatory=false)=>{if(!t)return true;const s='\n\n### '+label+'\n'+t;if(size+s.length>limit){if(mandatory)throw Error('El contexto imprescindible excede el límite. Aumenta el tamaño o reduce la documentación aprobada.');return false}sections.push(s);size+=s.length;return true;};
 add('1. Canon y biblia',fields.map(k=>k.toUpperCase()+': '+(p[k]||'Pendiente')).join('\n\n'),true);
 add('2. Tarea y escaleta del capítulo',task,true);
 if(mode==='full'){add('Manuscrito íntegro precedente',before.map(d=>d.text).join('\n\n'),true);return sections.join('')}
 const recent=before.filter(d=>d.chapter>=n-2);
 add('3. Texto original inmediato',recent.map(d=>'[Capítulo '+d.chapter+']\n'+d.text).join('\n\n'),true);
 const facts=(p.facts||[]).filter(f=>f.chapter<n&&f.valid!==false&&chapter[f.chapter]?.text.includes(f.quote));
 const query=task+' '+(p.escaleta||'')+' '+(p.secretos||'')+' '+recent.map(d=>d.text).join(' ');
 // The full register is persisted; select bounded evidence rather than silently truncating it.
 const critical=facts.filter(f=>f.kind==='conocimiento'||f.kind==='pista');
 const ordinary=facts.filter(f=>!critical.includes(f));
 const rank=ls=>score(query,ls.map(f=>({...f,text:f.fact+' '+f.quote})));
 const ordered=[...rank(critical),...rank(ordinary)];
 const notice='Registro total: '+facts.length+' hechos verificables. El texto se recupera por relevancia; los hechos no incluidos siguen en el registro. Si falta evidencia, no inventes continuidad.';
 add('4. Alcance de memoria',notice,true);
 let included=0;
 // Reserve space for literal evidence and original voice even on a long novel.
 const factCeiling=size+Math.floor((limit-size)*.58);
 for(const f of ordered){
   const label=(f.kind==='pista'||f.kind==='conocimiento'?'6. Pistas y conocimientos':'4. Memoria episódica')+' · capítulo '+f.chapter;
   const body=f.kind+': '+f.fact+' — Cita: '+f.quote;
   if(size+label.length+body.length+8<=factCeiling&&add(label,body))included++;
 }
 add('4. Cobertura de hechos',included+' de '+facts.length+' hechos visibles en este contexto. '+(included<facts.length?'Consulta el registro completo si necesitas verificar otros hechos.':'Registro completo incluido.'),true);
 if(mode==='summary')return sections.join('');
 add('7. Muestra de voz original',before[0]?blocks(before[0].text).slice(1,4).join('\n\n').slice(0,2000):'');
 const old=before.filter(d=>d.chapter<n-2).flatMap(d=>blocks(d.text).map((text,i)=>({chapter:d.chapter,paragraph:i+1,text})));
 for(const d of score(query,old).filter(d=>d.score>0).slice(0,30))add('5. Texto recuperado: cap. '+d.chapter+' / párrafo '+d.paragraph,d.text);
 return sections.join('');
}
function checkChapter(p,n,text,min=200){const problems=[];if(!Number.isInteger(n)||n<1||n>p.target)problems.push('Numeración fuera de rango');if(!new RegExp('^#{1,3}\\s+Cap[ií]tulo\\s+'+n+'(?:\\D|$)','i').test(text.trim()))problems.push('Encabezado de capítulo incorrecto');if(words(text)<min)problems.push('Extensión insuficiente');if(/\[(?:pendiente|continuar|insertar|resumen)\]|\bTODO\b/i.test(text))problems.push('Marcadores provisionales');if(n>1&&!p.chapters[n-1])problems.push('Falta el capítulo anterior');for(const [k,v] of Object.entries(p.chapters||{}))if(+k!==n&&norm(v.text)===norm(text))problems.push('Capítulo duplicado');return problems}
function manuscript(p){return '# '+p.title+'\n\n**'+p.author+'**\n\n'+Object.entries(p.chapters||{}).sort((a,b)=>+a[0]-+b[0]).map(([_,v])=>v.text.trim()).join('\n\n')}
function next(p){let n=1;while(p.chapters[n])n++;return n<=p.target?n:null}
function block(n){return Math.ceil(n/6)}
function weighted(values,weights){if(values.length!==weights.length||values.some(v=>!Number.isFinite(v)||v<0||v>10))throw Error('Puntuaciones fuera de rango');return values.reduce((a,v,i)=>a+v*weights[i]/100,0)}
return {fields,words,blocks,score,context,checkChapter,manuscript,next,block,weighted};
});
