/* Local cover composition and factual publishing dossier. Does not call AI. */
(function(root,factory){const v=factory();if(typeof module==='object')module.exports=v;else root.AtPrintTools=v;})(typeof globalThis==='object'?globalThis:this,function(){
'use strict';
const enc=new TextEncoder();
const safe=s=>String(s||'libro').replace(/[\\/:*?"<>|]+/g,'-');
function pdfFromJpeg(jpeg,width,height,widthMM,heightMM){
 if(!(jpeg instanceof Uint8Array)||jpeg[0]!==255||jpeg[1]!==216||![width,height,widthMM,heightMM].every(x=>Number.isFinite(x)&&x>0))throw Error('Imagen o dimensiones no válidas.');
 const w=(widthMM*72/25.4).toFixed(4),h=(heightMM*72/25.4).toFixed(4),contents='q\n'+w+' 0 0 '+h+' 0 0 cm\n/Im0 Do\nQ\n';
 const parts=[];let offset=0;const offsets=[0];const add=x=>{const bytes=typeof x==='string'?enc.encode(x):x;parts.push(bytes);offset+=bytes.length};const obj=(i,...chunks)=>{offsets[i]=offset;add(i+' 0 obj\n');for(const c of chunks)add(c);add('\nendobj\n')};
 add('%PDF-1.4\n');obj(1,'<< /Type /Catalog /Pages 2 0 R >>');obj(2,'<< /Type /Pages /Count 1 /Kids [3 0 R] >>');obj(3,'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '+w+' '+h+'] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>');
 obj(4,'<< /Type /XObject /Subtype /Image /Width '+width+' /Height '+height+' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '+jpeg.length+' >>\nstream\n',jpeg,'\nendstream');
 obj(5,'<< /Length '+enc.encode(contents).length+' >>\nstream\n'+contents+'endstream');
 const xref=offset;add('xref\n0 6\n0000000000 65535 f \n');for(let i=1;i<=5;i++)add(String(offsets[i]).padStart(10,'0')+' 00000 n \n');
 add('trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n'+xref+'\n%%EOF\n');
 const out=new Uint8Array(offset);let pos=0;for(const x of parts){out.set(x,pos);pos+=x.length}return out;
}
function dossier(pkg){
 const mm=n=>Number.isFinite(Number(n))?Number(n).toFixed(2):'Pendiente';
 const fmt=(name,x)=>x?.available?'### '+name+'\n- Dimensiones cubierta calculadas: '+mm(x.cover_width_mm)+' × '+mm(x.cover_height_mm)+' mm.\n- Lomo: '+mm(x.spine_mm)+' mm.\n- Píxeles objetivo: '+x.px_width+' × '+x.px_height+'.\n- ISBN: pendiente de confirmar.':'### '+name+'\nNo disponible para este interior.';
 return '# Dossier de publicación\n\n- Título: '+pkg.title+'\n- Autor: '+pkg.author+'\n- Sello: '+pkg.publisher+'\n- Formato interior: 6 × 9 pulgadas, sin sangrado.\n- Páginas PDF: '+pkg.page_count+'\n- Papel: '+pkg.paper+'\n- Acabado: '+pkg.finish+'\n\n## Descripción editorial\n'+(pkg.book_review||'Pendiente de redactar y aprobar.')+'\n\n## Ebook\n- EPUB KDP y EPUB completo: validar exportaciones.\n- Portada: '+(pkg.front_cover?'aportada':'pendiente')+'.\n- ISBN/ASIN, categorías, palabras clave, precio e información sobre IA: pendientes de confirmar.\n\n'+fmt('Tapa blanda',pkg.paperback)+'\n\n'+fmt('Tapa dura',pkg.hardcover)+'\n\n## Antes de publicar\n- Confirmar derechos y declaración de contenido generado por IA según corresponda.\n- Revisar la plantilla oficial de cubierta, especialmente tapa dura.\n- Validar EPUB, PDF y portada en las herramientas de la plataforma.\n- No se ha asignado ISBN, ASIN, precio ni fecha de publicación.';
}
function download(name,data,type){const url=URL.createObjectURL(new Blob([data],{type})),a=document.createElement('a');a.href=url;a.download=safe(name);a.click();setTimeout(()=>URL.revokeObjectURL(url),1200)}
function contain(ctx,img,x,y,w,h){const s=Math.min(w/img.width,h/img.height),iw=img.width*s,ih=img.height*s;ctx.drawImage(img,x+(w-iw)/2,y+(h-ih)/2,iw,ih)}
function wrap(ctx,text,x,y,w,maxY,font,lineHeight){ctx.font=font;let line='';for(const word of String(text||'').trim().split(/\s+/)){const trial=line?line+' '+word:word;if(ctx.measureText(trial).width>w&&line){if(y+lineHeight>maxY)throw Error('La contraportada no cabe; acorta la sinopsis.');ctx.fillText(line,x,y);y+=lineHeight;line=word}else line=trial;if(ctx.measureText(line).width>w)throw Error('Una palabra no cabe en la contraportada.')}if(line){if(y+lineHeight>maxY)throw Error('La contraportada no cabe; acorta la sinopsis.');ctx.fillText(line,x,y)}return y;}
async function image(pkg){const r=await fetch('api.php?action=download_print_package_cover&id='+encodeURIComponent(pkg.id),{credentials:'same-origin'});if(!r.ok)throw Error('No se pudo leer la portada frontal.');return createImageBitmap(await r.blob())}
async function compose(pkg,format,color='#182332'){
 if(!pkg.front_cover)throw Error('Aporta primero la portada frontal en Impresión KDP.');
 const img=await image(pkg);try{
 const canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');const ebook=format==='ebook',d=ebook?null:pkg[format];
 if(!ebook&&(!d?.available||!Number.isFinite(Number(d.cover_width_mm))||!Number.isFinite(Number(d.cover_height_mm))))throw Error('La encuadernación no está disponible.');
 canvas.width=ebook?1600:d.px_width;canvas.height=ebook?2560:d.px_height;if(!canvas.width||!canvas.height||canvas.width*canvas.height>40000000)throw Error('Dimensiones demasiado grandes.');
 const w=canvas.width,h=canvas.height;ctx.fillStyle=color;ctx.fillRect(0,0,w,h);
 if(ebook)contain(ctx,img,0,0,w,h);
 else {
  const scale=w/d.cover_width_mm,spine=d.spine_mm*scale,mid=w/2,backEnd=mid-spine/2,frontStart=mid+spine/2,edge=(format==='hardcover'?Math.max(18,Number(d.wrap_mm||15)+5):6.5)*scale,hinge=(format==='hardcover'?Number(d.hinge_mm||10):0)*scale;
  const fw=w-frontStart-edge-hinge,fh=h-2*edge;
  if(fw<=0||fh<=0)throw Error('Área frontal inválida.');
  contain(ctx,img,frontStart+hinge,edge,fw,fh);
  ctx.fillStyle='#f8f6f0';ctx.textBaseline='top';
  const bx=edge,tw=backEnd-edge*2-hinge,bottom=h-edge-300;
  if(tw<=0)throw Error('Área trasera inválida.');
  wrap(ctx,pkg.title,bx,edge+10,tw,edge+250,'bold 58px Georgia',70);
  if(pkg.book_review&&pkg.back_cover_mode!=='minimal')wrap(ctx,pkg.book_review,bx,edge+270,tw,bottom,'36px Georgia',50);
  ctx.font='bold 46px Georgia';ctx.fillText('Atreyu',bx,h-edge-80);
  // Clear a barcode area on the back's lower right. Do not generate a fabricated barcode.
  ctx.fillStyle=color;ctx.fillRect(backEnd-edge-hinge-610,h-edge-265,610,245);
  if((format==='hardcover'||d.spine_text_allowed)&&spine>55){ctx.save();ctx.translate(mid,h/2);ctx.rotate(Math.PI/2);ctx.fillStyle='#f8f6f0';ctx.textAlign='center';ctx.textBaseline='middle';ctx.font='bold '+Math.min(46,Math.floor(spine*.52))+'px Georgia';ctx.fillText(pkg.title+' · '+pkg.author,0,0,h-2*edge-80);ctx.restore()}
 }
 const blob=await new Promise((resolve,reject)=>canvas.toBlob(b=>b?resolve(b):reject(Error('No se pudo codificar la cubierta.')),'image/jpeg',.95));const jpeg=new Uint8Array(await blob.arrayBuffer());
 const warning=img.width<1600||img.height<2400?'La imagen original tiene '+img.width+' × '+img.height+' px; la ampliación no añade detalle. Revisa resolución efectiva.':'';return ebook?{data:jpeg,type:'image/jpeg',extension:'.jpg',width:w,height:h,warning}:{data:pdfFromJpeg(jpeg,w,h,d.cover_width_mm,d.cover_height_mm),type:'application/pdf',extension:'.pdf',width:w,height:h,warning};
 }finally{img.close()}
}
function attach(pkg,container){if(!container)return;const box=document.createElement('div');box.className='cr-actions';const status=document.createElement('p');status.className='hint';status.textContent='Composición local: borrador dimensional; comprueba resolución, zonas seguras, color y plantilla KDP antes de publicar.';
 const button=(label,fn)=>{const b=document.createElement('button');b.type='button';b.className='secondary';b.textContent=label;b.onclick=async()=>{b.disabled=true;try{const warning=await fn();status.textContent='Archivo preparado. Comprueba el borrador antes de publicar. '+(warning||'')}catch(e){status.textContent=e.message;}finally{b.disabled=false}};box.append(b)};
 for(const [type,label] of [['ebook','Portada eBook JPG'],['paperback','Cubierta blanda PDF'],['hardcover','Cubierta dura PDF']])if(pkg.front_cover&&(type==='ebook'||pkg[type]?.available))button(label,async()=>{const r=await compose(pkg,type);download(pkg.title+' - '+type+' - BORRADOR'+r.extension,r.data,r.type);return r.warning});
 button('Dossier KDP (Markdown)',()=>download(pkg.title+' - Dossier KDP.md',dossier(pkg),'text/markdown'));
 container.append(box,status);
}
if(typeof window!=='undefined'&&typeof window.renderPrintPackage==='function'){const original=window.renderPrintPackage;window.renderPrintPackage=function(pkg){original(pkg);if(pkg)attach(pkg,document.getElementById('printDownloadActions'))}}
return {pdfFromJpeg,dossier,compose,attach};
});
