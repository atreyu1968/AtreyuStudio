function kindleButton(b) {
    return '<button type="button" class="secondary" data-kindle="'+encodeURIComponent(b.id)+'">'+
        (b.mode==='kdp'?'EPUB con portada / AZW3':'Generar AZW3')+'</button>';
}
document.addEventListener('click', event => {
    const trigger=event.target.closest('[data-kindle]');
    if (!trigger) return;
    const book=state.builds.find(x=>x.id===decodeURIComponent(trigger.dataset.kindle));
    if (!book) return toast('Actualiza el historial para localizar esta edición.',true);
    const kdp=book.mode==='kdp';
    const dialog=document.createElement('dialog');
    dialog.style.cssText='max-width:min(460px,92vw);border:0;border-radius:16px;padding:24px;color:#183346;background:#fff;box-shadow:0 12px 64px #0005';
    dialog.setAttribute('aria-labelledby','kindleHeading');
    dialog.innerHTML=`<form style="display:grid;gap:14px">
        <h2 id="kindleHeading" style="margin:0">Exportar edición</h2>
        <strong>${esc(book.title)}</strong>
        <span>Se descargará una copia. El EPUB original se conservará en el historial.</span>
        ${kdp?`<label>Portada<select name="cover_mode">
          <option value="saved">Frontal de impresión o portada del proyecto</option>
          <option value="upload">Elegir otra imagen</option>
          <option value="none">Sin añadir portada (solo AZW3)</option></select></label>
          <label hidden>Portada JPG, PNG o WebP · hasta 20 MB<input type="file" accept="image/jpeg,image/png,image/webp"></label>`:
          '<span>Se utilizará la portada integrada en el EPUB final.</span>'}
        <small>AZW3 para lectores Kindle compatibles · Conversión integrada en Atreyu.</small>
        <div role="status" aria-live="polite"></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
          ${kdp?'<button class="primary" value="epub">EPUB final</button>':''}
          <button class="primary" value="azw3">AZW3</button>
          <button type="button" class="secondary">Cerrar</button>
        </div></form>`;
    document.body.append(dialog);
    const form=dialog.querySelector('form'), status=form.querySelector('[role=status]');
    const picker=form.querySelector('input'), mode=form.querySelector('select');
    dialog.onclose=()=>dialog.remove();
    form.querySelector('[type=button]').onclick=()=>dialog.close();
    if (kdp) mode.onchange=()=>{
        picker.parentElement.hidden=mode.value!=='upload';
        picker.required=mode.value==='upload';
        form.querySelector('[value=epub]').disabled=mode.value==='none';
        status.textContent='';
    };
    form.onsubmit=async e=>{
        e.preventDefault();
        const format=e.submitter.value;
        const data=new FormData(form);
        data.set('format',format);
        data.set('id',book.id);
        const buttons=[...form.querySelectorAll('button,select,input')];
        buttons.forEach(el=>el.disabled=true);
        dialog.oncancel=ev=>ev.preventDefault();
        status.textContent='Preparando '+format.toUpperCase()+'…';
        try {
            if (mode?.value==='upload') {
                let file=picker.files[0];
                if (!file || file.size>20971520) throw Error('Selecciona una imagen de hasta 20 MB.');
                if (file.type==='image/webp') {
                    const image=await createImageBitmap(file);
                    const canvas=document.createElement('canvas');
                    if (image.width*image.height>50000000) throw Error('Imagen demasiado grande.');
                    canvas.width=image.width;
                    canvas.height=image.height;
                    canvas.getContext('2d').drawImage(image,0,0);
                    image.close();
                    file=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));
                    if (!file) throw Error('No se pudo leer la portada WebP.');
                }
                data.set('cover',file,'cover');
            }
            const r=await fetch('api.php?action=kindle_export',{method:'POST',headers:{'X-CSRF-Token':state.csrf},body:data});
            if (!r.ok || !r.headers.get('Content-Disposition')?.startsWith('attachment'))
                throw Error((await r.json().catch(()=>({}))).error||'Error de exportación. Comprueba la sesión y el tamaño de la portada.');
            const a=document.createElement('a');
            a.href=URL.createObjectURL(await r.blob());
            a.download=(book.title+' - '+book.author+' - Final.'+format).replace(/[\\/:*?"<>|]/g,'-');
            document.body.append(a);
            a.click();
            a.remove();
            setTimeout(()=>URL.revokeObjectURL(a.href),60000);
            status.textContent='Descarga iniciada.';
        } catch (error) {status.textContent=error.message;}
        finally {
            buttons.forEach(el=>el.disabled=false);
            if (kdp) form.querySelector('[value=epub]').disabled=mode.value==='none';
            dialog.oncancel=null;
        }
    };
    dialog.showModal();
});
