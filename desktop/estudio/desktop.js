const glyphs={"library": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 4v16M7 4v16M11 7v13M15 4l5 15M3 7h4M3 17h4M16 8l3-1\"/></svg>", "book": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M12 6Q6 2 2 5v14q5-2 10 1 5-3 10-1V5q-5-3-10 1v14\"/></svg>", "print": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M6 8V3h12v5M6 17H3V9h18v8h-3M6 14h12v7H6zM17 11h1\"/></svg>", "people": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M15 20v-1a6 6 0 0 0-12 0v1M9 4a3.5 3.5 0 1 0 .01 0M16 4q6 3.5 0 7M17 14q4 1 4 6\"/></svg>", "publications": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 6h18v15H3zM7 3v5M17 3v5M3 11h18M7 15h1m4 0h1m4 0h.1M7 18h1m4 0h1\"/></svg>", "publishers": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M2 9l10-6 10 6H2M5 12v6m4-6v6m6-6v6m4-6v6M2 21h20\"/></svg>", "history": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 11a9 9 0 1 1 2 7M3 5v6h6M12 7v6l3 2\"/></svg>", "settings": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 6h4m4 0h10M3 12h10m4 0h4M3 18h5m4 0h9M7 4h4v4H7zM13 10h4v4h-4zM8 16h4v4H8z\"/></svg>", "exit": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M10 3H4v18h6M9 12h12m-5-5 5 5-5 5\"/></svg>", "plus": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M5 12h14M12 5v14\"/></svg>", "search": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0M15 15l6 6\"/></svg>", "fold": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 4h18v16H3zM9 4v16\"/></svg>", "folder": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M2 5h8l2 3h10v12H2z\"/></svg>", "up": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M12 16V3m-6 6 6-6 6 6M4 15v6h16v-6\"/></svg>", "down": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M12 3v13m-6-6 6 6 6-6M4 16v5h16v-5\"/></svg>", "arrow": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M5 12h14m-6-6 6 6-6 6\"/></svg>", "edit": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 21l5-1 13-13-4-4L4 16zM14 6l4 4\"/></svg>", "grid": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z\"/></svg>", "list": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 5h1m4 0h13M3 12h1m4 0h13M3 19h1m4 0h13\"/></svg>", "pc": "<svg class=\"ico\" aria-hidden=\"true\" viewBox=\"0 0 24 24\"><path d=\"M3 4h18v13H3zM12 17v4m-5 0h10\"/></svg>"};
function switchPrint(){
 $('#printFrontCover').value='';$('#printManuscript').value='';$('#printProgress').hidden=true;
 syncPrintEditorialFields();
 const b=state.builds.find(x=>x.id===$('#printBuildSelect').value);
 const pkg=state.print_packages.find(x=>x.build_id===b?.id);
 if(pkg){
  $('#printPaper').value=pkg.paper;$('#printFinish').value=pkg.finish;renderPrintPackage(pkg)
 }else{
  $('#printDownloadActions').hidden=true;
  $('#paperbackPrompt').value=$('#hardcoverPrompt').value='';
  $('#printDimensions').innerHTML=b?'<div class="mock"><div class="dummyBook"><strong>'+esc(b.title)+'</strong><span>'+esc(b.author)+'</span></div></div><p class="hint">La paginación y el lomo se calcularán al generar el PDF.</p>':'<p class="hint">Selecciona una obra de la biblioteca para preparar la edición en papel.</p>'
 }
}
const host=window.chrome?.webview,send=x=>host?.postMessage(x);
let activeCalls=0,dirty=false,delay,font=18,loading=false;
host?.addEventListener('message',e=>toast(e.data==='saved'?'Archivo guardado':'No se completó el guardado',e.data!=='saved'));
async function api(...args){
 if(!activeCalls++)send('busy');
 const lock=['save_draft','generate','prepare_print_package','restore_zip','editorial_upload','editorial_delete'].includes(args[0]);
 if(lock){$('#appView').inert=true;document.body.style.cursor='progress'}
 try{return await requestApi(...args)}
 finally{if(lock){$('#appView').inert=false;document.body.style.cursor=''}if(!--activeCalls)send('idle')}
}
function changed(value){dirty=value;$('#saveState').textContent=value?'Sin guardar':'Guardado';send(value?'dirty':'clean');$('#where').textContent=$('.tabs button.active').title+(value&&$('#tab-book').classList.contains('active')?' *':'')}
function leave(){return !dirty||confirm('Hay cambios sin guardar en el editor. ¿Quieres descartarlos?')}
function go(id){$('.tabs button[data-tab="'+id+'"]').click()}
$$('.tabs button').forEach(b=>b.addEventListener('click',()=>{
 $('#where').textContent=b.title+(dirty&&b.dataset.tab==='book'?' *':'');
 document.body.classList.remove('wide');window.scrollTo(0,0);
 if(b.dataset.tab==='library')drawLibrary();if(typeof updateContext==='function')updateContext()
}));
$('#fold').onclick=()=>document.body.classList.toggle(innerWidth<=1150?'wide':'slim');
$('#logoutBtn').addEventListener('click',e=>{if(!leave()){e.stopImmediatePropagation();return}changed(false)},true);
function shelf(){
 const drafts=Object.values(state.drafts||{});
 return [...drafts,...state.projects.filter(p=>!state.drafts?.[p.id])]
}
function stats(){
 const n=shelf().length;
 $('#footStats').textContent=n+' obra'+(n===1?'':'s')+'    ·    '+state.builds.length+' EPUB    ·    '+state.print_packages.length+' PDF';
}
let selectedWork='',gridView=localStorage.getItem('atreyuView')==='tiles';
window.scopeWork='';
function workFacts(id){
 const p=shelf().find(x=>x.id===id),b=state.builds.find(x=>x.project_id===id);
 const pdf=b&&state.print_packages.find(x=>x.build_id===b.id);
 const pubs=state.print_publications.filter(x=>x.project_id===id);
 const published=state.builds.some(x=>x.project_id===id&&publicationStatus(x).key==='published')||pubs.some(x=>x.status==='published');
 return {p,b,pdf,pubs,published,draft:!!state.drafts?.[id]};
}
function drawLibrary(){
 stats();const all=shelf(),has=!!all.length;
 $('#welcome').hidden=$('#emptyHelp').hidden=has;$('#order').disabled=!has;$('#lookup').disabled=!has;
 const q=norm($('#lookup').value),status=$('#libStatus').value;
 const series=p=>state.series.find(s=>s.id===p.series_id)?.name||'';
 const arr=all.filter(p=>norm([p.title,p.author_name,series(p)].join(' ')).includes(q)).filter(p=>{const f=workFacts(p.id);return !status||({draft:f.draft,generated:!!f.b,printed:!!f.pdf,published:f.published})[status]});
 const sort=$('#order').value;arr.sort((a,b)=>sort==='recent'?String(b.updated_at).localeCompare(String(a.updated_at)):String(a[sort==='name'?'title':'author_name']).localeCompare(String(b[sort==='name'?'title':'author_name']),'es'));
 if(!arr.some(p=>p.id===selectedWork))selectedWork=arr[0]?.id||'';
 $('#shelfLabel').textContent=arr.length+' de '+all.length+' obras';
 $('#items').classList.toggle('tiles',gridView);$('#libraryHeader').hidden=gridView||!arr.length;$('#asRows').classList.toggle('selected',!gridView);$('#asTiles').classList.toggle('selected',gridView);
 $('#items').innerHTML=arr.map((p,i)=>{
 const {b,pdf,published,draft}=workFacts(p.id),id=encodeURIComponent(p.id),color=['#234e53','#804333','#284565','#826332','#40593e'][i%5];
 return '<div class="entry '+(p.id===selectedWork?'current':'')+'" data-row="'+id+'" tabindex="0" role="group" aria-label="'+escAttr(p.title)+'"><div class="bookcell"><div class="bookcover" style="--jacket:'+color+'"><span>'+esc((p.title||'A').slice(0,1))+'</span>'+(p.cover_file?'<img loading="lazy" alt="" src="api.php?action=cover&id='+id+'">':'')+'</div><div class="entryInfo"><b>'+esc(p.title||'Sin título')+'</b><small>'+esc(p.author_name||'Sin autor')+' · '+esc(state.languages[p.language]?.name||p.language)+(draft?' · Borrador':'')+'</small></div></div><span class="cellStatus" title="Último EPUB">'+(b?'<span class="pill ok">Generado</span>':'—')+'</span><span class="cellStatus">'+(pdf?'<span class="pill ok">'+Number(pdf.page_count)+' págs.</span>':'—')+'</span><span class="cellStatus">'+(published?'<span class="pill ok">Publicado</span>':'Pendiente')+'</span><div class="rowActions"><button class="secondary" data-edit="'+id+'">Abrir</button>'+(b?'<a class="secondary button-link" title="Descargar EPUB" href="api.php?action=download&id='+encodeURIComponent(b.id)+'">↓ EPUB</a>':'')+'</div></div>'
 }).join('')||(has?'<p class="hint emptyList">No hay obras con estos filtros.</p>':'');
 $$('#items img').forEach(el=>el.onerror=()=>el.hidden=true);drawSelected();
}
function drawSelected(){
 const f=workFacts(selectedWork),el=$('#selection');el.hidden=!f.p;if(!f.p)return;
 el.innerHTML='<div><strong>'+esc(f.p.title)+'</strong><small>'+esc(fmtDate(f.p.updated_at))+'</small></div><div class="tools"><button class="primary" data-step="manuscript">Editar</button><button class="secondary" data-step="epub">EPUB</button><button class="secondary" data-step="print">Impresión</button><button class="secondary" data-step="publications">Publicación</button><button class="secondary" data-step="history">Versiones</button><button class="secondary" data-step="files">Archivos</button></div>';
}
$('#selection').onclick=e=>{const step=e.target.closest('[data-step]')?.dataset.step;if(step)openWork(selectedWork,step)};
$('#items').onclick=e=>{const ed=e.target.closest('[data-edit]');if(ed)return openWork(decodeURIComponent(ed.dataset.edit),'manuscript');const row=e.target.closest('[data-row]');if(row&&!e.target.closest('a,button')){selectedWork=decodeURIComponent(row.dataset.row);$$('#items [data-row]').forEach(x=>x.classList.toggle('current',x===row));drawSelected()}};
$('#items').ondblclick=e=>{const r=e.target.closest('[data-row]');if(r&&!e.target.closest('a,button'))openWork(decodeURIComponent(r.dataset.row),'manuscript')};
$('#items').onkeydown=e=>{if(e.key==='Enter'&&e.target.matches('[data-row]'))openWork(decodeURIComponent(e.target.dataset.row),'manuscript')};
$('#lookup').oninput=drawLibrary;$('#order').onchange=drawLibrary;$('#libStatus').onchange=drawLibrary;
for(const key of ['asRows','asTiles'])$('#'+key).onclick=()=>{gridView=key==='asTiles';localStorage.setItem('atreyuView',gridView?'tiles':'rows');drawLibrary()};
function syncDraft(){
 const t=new DataTransfer();
 if($('#draft').value.trim())t.items.add(new File([$('#draft').value],($('#manuscriptLabel').textContent||'obra').replace(/(\.md|\.txt|\.markdown)$/i,'')+'.md',{type:'text/markdown'}));
 $('#manuscript').files=t.files
}
function outline(){
 const v=$('#draft').value,chapters=Array.from(v.matchAll(/^#{1,4}\s+(.+)$/gm));
 $('#outline').innerHTML='<option value="">Ir a capítulo</option>'+chapters.map(m=>'<option value="'+m.index+'">'+esc(m[1])+'</option>').join('');
 renderChapters(chapters);$('#count').textContent=(v.match(/\S+/g)||[]).length.toLocaleString('es-ES')+' palabras';
}
$('#outline').onchange=()=>{
 if(!$('#outline').value)return;
 const pos=Number($('#outline').value),t=$('#draft');
 $('#write').click();t.focus();t.setSelectionRange(pos,pos);
 const measure=document.createElement('div'),css=getComputedStyle(t);
 Object.assign(measure.style,{position:'absolute',visibility:'hidden',whiteSpace:'pre-wrap',overflowWrap:'anywhere',font:css.font,lineHeight:css.lineHeight,width:(t.clientWidth-parseFloat(css.paddingLeft)-parseFloat(css.paddingRight))+'px'});
 measure.textContent=t.value.slice(0,pos)+'|';document.body.append(measure);t.scrollTop=Math.max(0,measure.offsetHeight-font*2);measure.remove()
};
$('#draft').oninput=()=>{$('#buildResult').hidden=true;clearTimeout(delay);delay=setTimeout(outline,250);$('#analysisBox').hidden=true};
$('#bookForm').addEventListener('input',()=>{changed(true);$('#buildResult').hidden=true});
$('#bookForm').addEventListener('invalid',e=>{const box=e.target.closest('details');if(box)box.open=true},true);
$('#bookForm').addEventListener('submit',e=>{
 if(!$('#draft').value.trim()){e.stopImmediatePropagation();e.preventDefault();toast('Abre o escribe el manuscrito.',true);return}
 for(const sel of ['#bookTitle','#authorName'])if(!$(sel).value.trim()){e.stopImmediatePropagation();e.preventDefault();$(sel).closest('details').open=true;$(sel).focus();toast('Completa el título y el autor o pulsa Analizar.',true);return}
},true);
function afterBuild(d){
 $('#projectId').value=d.project.id;
 $('#savedCover').textContent=d.project.cover_file?'Portada guardada. Puedes elegir otra para sustituirla.':'';
 if($('#saveManuscript').checked&&state.drafts)delete state.drafts[d.project.id];changed(!$('#saveManuscript').checked);window.scopeWork=d.project.id;drawLibrary();populatePrintBuilds();updateContext();
}
function resetEditor(){window.scopeWork='';currentStep='manuscript';
 $('#bookForm').reset();$('#projectId').value='';$('#draft').value='';$('#manuscriptLabel').textContent='Sin título';
 $('#savedCover').textContent='';$('#analysisBox').hidden=$('#buildResult').hidden=$('#coverWrap').hidden=$('#customWebWrap').hidden=true;
 $('#languageSelect').value='es';refreshBookSelectors();renderSettings();syncLegalNoticeMode();outline();$('#write').click();$('.inspector').scrollTop=0;changed(false)
}
async function reopen(id){
 if(!leave())return false;
 const p=shelf().find(x=>x.id===id);if(!p)return false;
 try{
  const content=p.source_file?(await api('source', {method:'POST',body:new URLSearchParams({id}),csrf:true})).text:'';
  resetEditor();go('book');
  $('#projectId').value=id;$('#draft').value=content;$('#manuscriptLabel').textContent=p.title+'.md';
  $('#bookTitle').value=p.title;$('#authorName').value=p.author_name;$('#languageSelect').value=p.language;
  $('#authorSelect').value=p.author_id||'';refreshBookSelectors();$('#seriesSelect').value=p.series_id||'';$('#publisherSelect').value=p.publisher_id;renderPublisherMini();
  $('#yearInput').value=p.year;$('#legalNoticeMode').value=p.legal_notice_mode;$('#legalNoticeCustom').value=p.legal_notice_custom||'';syncLegalNoticeMode();
  $('#customWebsite').value=p.website||'';
  $$('input[name=website_mode]').find(x=>x.value===p.website_mode)?.click();
  if(p.cover_file)$('#savedCover').textContent='Portada guardada. Puedes elegir otra para sustituirla.';
  if((p.mode||state.builds.find(x=>x.project_id===id)?.mode)==='final')$('input[name=mode][value=final]').click();
  outline();changed(false);if(!content)toast('La ficha no conserva el texto. Abre el manuscrito para continuar.');return true
 }catch(err){toast(err.message,true);return false}
}
function reading(show){
 $('#draft').hidden=show;$('#reading').hidden=!show;
 $('#read').classList.toggle('selected',show);$('#write').classList.toggle('selected',!show);
 if(show){
  $('#reading').innerHTML=$('#draft').value.split(/\n+/).filter(Boolean).map(line=>{
   const tag=line.startsWith('# ')?'h1':/^#{2,4} /.test(line)?'h2':'p';
   return '<'+tag+'>'+esc(line.replace(/^#{1,4} +/,'')).replace(/\*\*(.+?)\*\*/g,'<b>$1</b>').replace(/\*([^*]+?)\*/g,'<i>$1</i>')+'</'+tag+'>'
  }).join('');$('#reading').scrollTop=0
 }else $('#reading').textContent=''
}
$('#write').onclick=()=>reading(false);$('#read').onclick=()=>reading(true);
for(const id of ['smaller','larger'])$('#'+id).onclick=()=>{font=Math.min(32,Math.max(14,font+(id==='larger'?2:-2)));$('.stage').style.setProperty('--text',font+'px')};
async function importMD(file,fresh=false){
 if(!file||!leave())return;
 if(!/\.(md|markdown|txt)$/i.test(file.name)||file.size>25*1024*1024)return toast('Selecciona un manuscrito Markdown de hasta 25 MB.',true);
 try{
  const content=new TextDecoder('utf-8',{fatal:true}).decode(await file.arrayBuffer());
  if(fresh)resetEditor();
  go('book');$('#write').click();$('#draft').value=content;$('#manuscriptLabel').textContent=file.name;
  changed(true);outline();$('#analyzeBtn').click();
 }catch(e){toast('No se pudo leer el manuscrito. Comprueba que esté guardado en UTF-8.',true)}
}
function pick(fresh){const f=document.createElement('input');f.type='file';f.accept='.md,.markdown,.txt';f.onchange=()=>importMD(f.files[0],fresh);f.click()}
$('#openMD').onclick=()=>pick(false);
$('#keep').onclick=async()=>{
 if(!$('#draft').value.trim())return toast('Escribe o abre un manuscrito para guardar la obra.',true);
 if($('#keep').disabled)return;
 syncDraft();const form=new FormData($('#bookForm'));
 if(!form.get('title').trim())form.set('title',$('#draft').value.match(/^# +(.+)$/m)?.[1]||'Sin título');
 $('#keep').disabled=true;
 try{
  const {draft}=await api('save_draft',{method:'POST',body:form,csrf:true});
  state.drafts=Object.assign({},state.drafts,{[draft.id]:draft});
  $('#projectId').value=draft.id;$('#bookTitle').value=draft.title;
  if(draft.cover_file)$('#savedCover').textContent='Portada guardada. Puedes elegir otra para sustituirla.';
  changed(false);window.scopeWork=draft.id;drawLibrary();updateContext();toast('Borrador guardado en la biblioteca')
 }catch(e){toast(e.message,true)}finally{$('#keep').disabled=false}
};
$('#saveMD').onclick=()=>{
 const t=$('#draft').value;if(!t)return toast('El manuscrito está vacío.',true);
 const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([t],{type:'text/markdown;charset=utf-8'}));
 a.download=($('#bookTitle').value||'Manuscrito').replace(/[\\/:*?"<>|]/g,'-')+'.md';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),60000)
};
window.addEventListener('dragover',e=>{e.preventDefault();if($('#tab-book').classList.contains('active'))$('#draft').classList.add('drag')});
window.addEventListener('dragleave',()=>$('#draft').classList.remove('drag'));
window.addEventListener('drop',e=>{e.preventDefault();$('#draft').classList.remove('drag');if(!$('#appView').hidden&&!$('#appView').inert&&currentStep!=='files'&&e.dataTransfer.files[0]&&['tab-book','tab-library'].includes($('.tab-panel.active').id))importMD(e.dataTransfer.files[0],!$('#tab-book').classList.contains('active'))});
function newBook(){if(!leave())return;resetEditor();go('book');$('#draft').focus()}
$$('[data-go]').forEach(b=>b.onclick=()=>b.dataset.go==='new'?newBook():b.dataset.go==='import'?pick(true):go(b.dataset.go));
$('#demo').onclick=async()=>{try{const r=await fetch('samples/ejemplo.md');if(!r.ok)throw Error('Ejemplo no disponible');importMD(new File([await r.blob()],'Ejemplo.md'),true)}catch(e){toast(e.message,true)}};
$('#checkUpdates').onclick=()=>host?send('check-updates'):toast('Disponible en la ventana de escritorio de Windows.');
$('#locationLibrary').onclick=()=>host?send('configure-library'):toast('Disponible en la ventana de escritorio de Windows.');
$('#storage').onclick=()=>host?send('folder'):toast('La carpeta está en %LOCALAPPDATA% / Atreyu / EPUB Studio / storage');
$('#restore').onclick=()=>$('#backupFile').click();
$('#backupFile').onchange=async e=>{
 const file=e.target.files[0];e.target.value='';if(!file||!leave())return;
 if(!confirm('¿Sustituir la biblioteca activa por esta copia de confianza? Se conservarán la cuenta local y la biblioteca anterior en una carpeta separada.'))return;
 const fd=new FormData();fd.append('backup',file);$('#restore').disabled=true;
 try{const res=await api('restore_zip',{method:'POST',body:fd,csrf:true});changed(false);alert('Biblioteca importada. La copia anterior está en '+res.previous+'.');location.reload()}catch(err){toast(err.message,true)}finally{$('#restore').disabled=false}
};
document.addEventListener('keydown',e=>{
 if($('#appView').hidden||$('#appView').inert||!e.ctrlKey||document.body.classList.contains('modal-open'))return;
 const k=e.key.toLowerCase();if(!['k','n','o','s'].includes(k))return;e.preventDefault();
 if(k==='k'){go('library');$('#lookup').select();$('#lookup').focus()}
 if(k==='n')newBook();
 if(k==='o')pick(!$('#tab-book').classList.contains('active'));
 if(k==='s'){go('book');$(e.shiftKey?'#saveMD':'#keep').click()}
});

let currentStep='manuscript',contextJump=false,chapterData=[],autoTimer,autoBusy=false;
function tabActive(){return $('.tabs button.active').dataset.tab}
function scopedGo(tab){if(tabActive()===tab)return;contextJump=true;try{go(tab)}finally{contextJump=false}}
function updateContext(){
 const tab=tabActive(),id=window.scopeWork,f=workFacts(id),isBook=tab==='book';
 $('#workContext').hidden=!(isBook||id&&['print','publications','history'].includes(tab));
 if($('#workContext').hidden)return;
 $('#contextTitle').textContent=isBook?$('#bookTitle').value||'Nueva obra':f.p?.title||'Obra';
 $('#contextState').textContent=dirty&&$('#projectId').value===id?'● Sin guardar':f.draft&&f.b?'Borrador más reciente que EPUB':f.draft?'Borrador':f.b?'EPUB generado':'En preparación';
 $('#clearContext').hidden=isBook;$('#wizardBtn').disabled=!id;
 $$('#workTabs button').forEach(x=>{x.classList.toggle('active',x.dataset.work===currentStep);x.disabled=!id&&!['metadata','manuscript','epub'].includes(x.dataset.work)});
 if(!$('#wizard').hidden)renderWizard();
}
function resetPublicationFilters(){
 for(const id of ['calendarSearch','calendarStatus','calendarFormat','calendarLanguage','calendarPublisher','calendarAuthor','calendarSeries','historySearch','historyStatus','historyLanguage','historyPublisher','historyAuthor','historySeries','historyMode','historyDateFrom','historyDateTo','printSearch'])$('#'+id).value='';
}
async function openWork(id,step){
 if($('#projectId').value!==id){
  if(!(await reopen(id)))return;
 }
 window.scopeWork=id;selectedWork=id;resetPublicationFilters();await workStep(step);
}
async function workStep(step){
 currentStep=step;const id=window.scopeWork||$('#projectId').value;
 if(step==='files'){scopedGo('book');setArchiveMode(true);updateContext();await loadEditorialFiles(id);return;}
 setArchiveMode(false);
 if(['manuscript','metadata','epub'].includes(step)){
  scopedGo('book');document.body.classList.remove('noProps');
  $('#bookForm').dataset.mode=step;
  if(step==='metadata'){$$('.inspector details').forEach((x,i)=>x.open=i<3);$('.inspector').scrollTop=0;$('#bookTitle').focus()}
  if(step==='epub'){$$('.inspector details').forEach((x,i)=>x.open=i>=3);$('.inspector').scrollTop=0;const b=workFacts(id).b;if(b&&!dirty)showBuildResult(b)}
  if(step==='manuscript')$('#draft').focus();
 }else if(['print','paperback','hardcover'].includes(step)){
  const {b,draft}=workFacts(id);
  if(!b){toast('Genera primero un EPUB de esta obra.',true);return workStep('epub')}
  if(draft||dirty&&$('#projectId').value===id)toast('La impresión usa el EPUB seleccionado, no los cambios del borrador. Genera un EPUB actualizado si es necesario.');
  scopedGo('print');populatePrintBuilds();
  // Preserve the explicitly selected version while moving between print subtabs.
  const current=state.builds.find(x=>x.id===$('#printBuildSelect').value&&x.project_id===id);
  if(!current){$('#printBuildSelect').value=b.id;switchPrint()}
  else if(!$('#printDownloadActions').hidden||step!=='print'){const pkg=state.print_packages.find(x=>x.build_id===current.id);if(pkg)renderPrintPackage(pkg)}
  printView(step);
 }else if(step==='publications'){
  scopedGo('publications');pubView('catalog');renderCalendar();
 }else if(step==='history'){scopedGo('history');renderHistory()}
 updateContext();
}
function printView(step){
 const isCover=['paperback','hardcover'].includes(step);$$('[data-print]').forEach(x=>x.classList.toggle('active',x.dataset.print===step));
 $('#tab-print').dataset.mode=step;
 $('#printPrompts').hidden=!isCover;
 [...$('#printPrompts').children].forEach((x,i)=>x.hidden=isCover&&i!==(step==='paperback'?0:1));
 $('#printArchive').hidden=isCover||!!window.scopeWork;
 $('#printSetup').classList.toggle('coverMode',isCover);
}
function pubView(view){
 $$('[data-pub]').forEach(x=>x.classList.toggle('active',x.dataset.pub===view));
 $$('[data-pub-pane]').forEach(x=>x.hidden=x.dataset.pubPane!==view);
}
$$('[data-pub]').forEach(x=>x.onclick=()=>pubView(x.dataset.pub));pubView('catalog');printView('print');$$('[data-print]').forEach(x=>x.onclick=()=>{if(window.scopeWork)workStep(x.dataset.print);else printView(x.dataset.print)});
$$('[data-work]').forEach(x=>x.onclick=()=>workStep(x.dataset.work));
$('#backLibrary').onclick=()=>go('library');
$('#clearContext').onclick=()=>go(tabActive());
$$('.tabs button').forEach(x=>x.addEventListener('click',()=>{
 if(contextJump)return;
 window.scopeWork=x.dataset.tab==='book'?$('#projectId').value:'';
 currentStep=({book:'manuscript',print:'print',publications:'publications',history:'history'})[x.dataset.tab]||'';
 resetPublicationFilters();$('#wizard').hidden=true;
 if(x.dataset.tab==='print'){populatePrintBuilds();switchPrint();printView('print');$('#printArchive').hidden=false;renderPrintPackages()}
 if(x.dataset.tab==='publications'){pubView('catalog');renderCalendar()}
 if(x.dataset.tab==='history')renderHistory();
 if(x.dataset.tab==='book'){setArchiveMode(false);$('#bookForm').dataset.mode='manuscript';}
 updateContext();
},true));
function renderWizard(){
 const f=workFacts(window.scopeWork);if(!f.p){$('#wizard').hidden=true;return}
 const b=f.b,pdf=f.pdf,latest=state.drafts?.[f.p.id],stale=!!latest&&!!b||dirty&&$('#projectId').value===f.p.id;
 const stages=[
 [!!f.p.source_file,'Manuscrito guardado','manuscript'],
 [!!f.p.title&&!!f.p.author_name&&!!f.p.legal_notice_mode,'Ficha y declaración legal','metadata'],
 [!!b&&!!b.validation?.ok&&!stale,'EPUB validado y actualizado','epub'],
 [!!pdf&&!stale,'Interior PDF de la última versión','print'],
 [!!pdf?.paperback?.available&&!stale,'Medidas de tapa blanda calculadas','paperback'],
 [!!pdf?.hardcover?.available&&!stale,'Medidas de tapa dura calculadas','hardcover'],
 [f.published,'Algún formato publicado','publications']];
 $('#wizard').innerHTML='<div class="wizardTitle"><strong>'+stages.filter(s=>s[0]).length+' / '+stages.length+' comprobaciones</strong><span>Las cubiertas finales y la validación en KDP se revisan fuera del programa.</span></div><div class="wizardSteps">'+stages.map(([ok,label,step])=>'<button data-wizard="'+step+'" class="'+(ok?'done':'')+'"><b>'+(ok?'✓':'○')+'</b> '+label+'</button>').join('')+'</div>';
}
$('#wizardBtn').onclick=()=>{$('#wizard').hidden=!$('#wizard').hidden;renderWizard()};
$('#wizard').onclick=e=>{const step=e.target.closest('[data-wizard]')?.dataset.wizard;if(step){$('#wizard').hidden=true;workStep(step)}};
$('#bookTitle').addEventListener('input',updateContext);$('#bookForm').addEventListener('input',updateContext);
function renderChapters(chapters){
 chapterData=chapters;const q=norm($('#chapterFind').value);
 $('#chapterList').innerHTML=chapters.filter(c=>norm(c[1]).includes(q)).map(c=>'<button type="button" data-pos="'+c.index+'">'+esc(c[1])+'</button>').join('')||'<p class="hint">Usa encabezados Markdown (#, ##) para navegar.</p>';
}
$('#chapterFind').oninput=()=>renderChapters(chapterData);
$('#chapterList').onclick=e=>{const b=e.target.closest('[data-pos]');if(!b)return;$('#outline').value=b.dataset.pos;$('#outline').onchange();$$('#chapterList button').forEach(x=>x.classList.toggle('current',x===b))};
for(const [id,cls] of [['hideChapters','noChapters'],['chaptersToggle','noChapters'],['hideProps','noProps'],['propsToggle','noProps']])$('#'+id).onclick=()=>{if(cls==='noChapters'&&innerWidth<=920){document.body.classList.toggle('showSmallChapters');return}document.body.classList.toggle(cls)};
$('#focusMode').onclick=()=>{const v=document.body.classList.toggle('focusEditor');$('#focusMode').textContent=v?'Restaurar':'Ampliar'};
for(const [id,action] of [['undoEdit','undo'],['redoEdit','redo']])$('#'+id).onclick=()=>{$('#write').click();$('#draft').focus();document.execCommand(action)};
function formatText(mark){$('#write').click();const t=$('#draft'),a=t.selectionStart,b=t.selectionEnd;const insert=mark+(t.value.slice(a,b)||'texto')+mark;t.focus();document.execCommand('insertText',false,insert);if(a===b)t.setSelectionRange(a+mark.length,a+mark.length+5)}
$('#boldEdit').onclick=()=>formatText('**');$('#italicEdit').onclick=()=>formatText('*');
$('#findNext').onclick=()=>{const q=$('#textFind').value;if(!q)return;$('#write').click();const t=$('#draft'),hay=t.value.toLocaleLowerCase();let at=hay.indexOf(q.toLocaleLowerCase(),t.selectionEnd);if(at<0)at=hay.indexOf(q.toLocaleLowerCase());if(at<0)return toast('Texto no encontrado');t.focus();t.setSelectionRange(at,at+q.length)};
$('#textFind').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();$('#findNext').click()}};
$('#autoSave').checked=localStorage.getItem('atreyuAuto')==='1';
$('#autoSave').onchange=()=>localStorage.setItem('atreyuAuto',$('#autoSave').checked?'1':'0');
// Autosave only a previously named/saved work. Never interrupt a modal or a running operation.
$('#bookForm').addEventListener('input',()=>{clearTimeout(autoTimer);if($('#autoSave').checked)autoTimer=setTimeout(()=>{if(dirty&&tabActive()==='book'&&$('#projectId').value&&$('#draft').value.trim()&&!activeCalls&&!document.body.classList.contains('modal-open'))$('#keep').click()},15000)});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&document.body.classList.contains('focusEditor'))$('#focusMode').click()});
init();

// Work-level archive, independent of regenerated EPUB and print packages.
const editorialLabels={cover_paperback:'Cubierta tapa blanda',cover_hardcover:'Cubierta tapa dura',epub_kdp:'EPUB KDP',epub_complete:'EPUB completo',dossier_general:'Dosier general',dossier_epub:'Dosier ebook',dossier_paperback:'Dosier tapa blanda',dossier_hardcover:'Dosier tapa dura',cover_ebook:'Portada ebook',interior:'Interior PDF'};
let editorialRows=[],editorialLoaded='',editorialRequest=0;
function setArchiveMode(on){
 $('#tab-book').classList.toggle('archiveMode',on);$('#assetPanel').hidden=!on;
 if(!on)editorialRequest++;
}
function editorialAccept(){
 const k=$('#assetKind').value;
 const formats=k.startsWith('cover_')?'.pdf,.png,.jpg,.jpeg,.webp':k.startsWith('epub_')?'.epub':'.pdf,.docx,.odt,.txt,.md';
 $('#assetFile').accept=formats;$('#assetFile').value='';
 $('#assetHint').textContent='Formatos: '+formats.replaceAll('.','').replaceAll(',',', ')+' · Máximo 100 MB por archivo. Cada carga conserva una versión independiente.';
}
$('#assetKind').onchange=editorialAccept;editorialAccept();
$('#assetFilter').innerHTML+='<option value="cover_ebook">Portada ebook</option><option value="interior">Interior PDF</option>'+Object.entries(editorialLabels).filter(([k])=>!['cover_ebook','interior'].includes(k)).map(([k,v])=>'<option value="'+k+'">'+esc(v)+'</option>').join('');
$('#assetFilter').onchange=renderEditorialFiles;
function editorialGenerated(id){
 const p=shelf().find(x=>x.id===id);
 const builds=state.builds.filter(b=>b.project_id===id);
 const results=builds.map(b=>({kind:b.mode==='kdp'?'epub_kdp':'epub_complete',name:b.title+'.epub',label:'Generado por Atreyu',created_at:b.created_at,url:'api.php?action=download&id='+encodeURIComponent(b.id)}));
 for(const pkg of state.print_packages.filter(x=>x.project_id===id||builds.some(b=>b.id===x.build_id))){
  results.push({kind:'interior',name:pkg.title+' — interior 6 × 9.pdf',label:pkg.page_count+' páginas · Generado por Atreyu',created_at:pkg.updated_at||pkg.created_at,url:'api.php?action=download_print_interior&id='+encodeURIComponent(pkg.id)});
 }
 if(p?.cover_file)results.push({kind:'cover_ebook',name:p.cover_file.split('/').pop(),label:'Portada de la obra',created_at:p.updated_at,url:'api.php?action=cover&download=1&id='+encodeURIComponent(id)});
 return results;
}
function renderEditorialFiles(){
 if(editorialLoaded!==window.scopeWork)return;
 const rows=[...editorialRows.map(x=>({...x,url:'api.php?action=editorial_download&id='+encodeURIComponent(x.id),manual:true})),...editorialGenerated(editorialLoaded)];
 const groups=[['Cubiertas',['cover_ebook','cover_paperback','cover_hardcover']],['EPUB',['epub_kdp','epub_complete']],['Dosieres',['dossier_general','dossier_epub','dossier_paperback','dossier_hardcover']],['Interior PDF',['interior']]];
 $('#assetSummary').innerHTML=groups.map(([label,keys])=>'<div class="assetStat"><strong>'+rows.filter(x=>keys.includes(x.kind)).length+'</strong><span>'+esc(label)+'</span></div>').join('');
 const filtered=rows.filter(x=>!$('#assetFilter').value||x.kind===$('#assetFilter').value).sort((a,b)=>String(b.created_at||'').localeCompare(String(a.created_at||'')));
 $('#assetList').innerHTML=filtered.length?'<div class="assetTable"><div class="assetRow assetHead"><span>Archivo / versión</span><span>Categoría</span><span>Fecha</span><span>Acciones</span></div>'+filtered.map(x=>'<div class="assetRow"><div class="assetName"><strong>'+esc(x.name)+'</strong><small>'+esc(x.label||'Archivo incorporado')+(x.size?' · '+(x.size<1024?x.size+' B':x.size<1048576?(x.size/1024).toFixed(1)+' KB':(x.size/1048576).toFixed(2)+' MB'):'')+'</small></div><span class="assetCategory">'+esc(editorialLabels[x.kind])+'</span><span class="assetDate">'+esc(x.created_at?fmtDate(x.created_at):'—')+'</span><div class="assetActions"><a class="secondary button-link" href="'+escAttr(x.url)+'">Descargar</a>'+(x.manual?'<button class="danger" data-asset-delete="'+escAttr(x.id)+'">Eliminar</button>':'')+'</div></div>').join('')+'</div>':'<p class="hint">No hay archivos en esta categoría.</p>';
}
async function loadEditorialFiles(id){
 const n=++editorialRequest;editorialRows=[];editorialLoaded='';$('#assetFilter').value='';$('#assetList').textContent='Cargando archivos…';$('#assetSummary').textContent='';$('#assetUpload').disabled=true;
 $('#assetFile').value='';$('#assetLabel').value='';
 try{const r=await api('editorial_list',{method:'POST',body:new URLSearchParams({project_id:id}),csrf:true});
  if(n!==editorialRequest||window.scopeWork!==id)return;
  editorialRows=r.files;editorialLoaded=id;renderEditorialFiles();$('#assetUpload').disabled=false;
 }catch(e){if(n===editorialRequest)$('#assetList').textContent=e.message;}
}
$('#assetForm').onsubmit=async e=>{
 e.preventDefault();const id=window.scopeWork;
 if(!id||editorialLoaded!==id)return toast('Selecciona una obra guardada.',true);
 const fd=new FormData(e.target);fd.set('project_id',id);
 try{const r=await api('editorial_upload',{method:'POST',body:fd,csrf:true});
  if(window.scopeWork===id&&editorialLoaded===id){editorialRows.unshift(r.file);$('#assetFile').value='';$('#assetLabel').value='';renderEditorialFiles()}
  toast('Archivo guardado en la obra.');
 }catch(err){toast(err.message,true)}
};
$('#assetList').onclick=async e=>{
 const b=e.target.closest('[data-asset-delete]');if(!b)return;
 const row=editorialRows.find(x=>x.id===b.dataset.assetDelete);if(!row||!confirm('¿Eliminar este archivo de la biblioteca? No afecta a las otras versiones.'))return;
 try{await api('editorial_delete',{method:'POST',body:new URLSearchParams({id:row.id}),csrf:true});editorialRows=editorialRows.filter(x=>x.id!==row.id);renderEditorialFiles();toast('Archivo eliminado.')}
 catch(err){toast(err.message,true)}
};
