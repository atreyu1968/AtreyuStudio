const {chromium}=require('playwright'),fs=require('fs'),path=require('path'),os=require('os'),net=require('net'),{spawn}=require('child_process'),assert=require('node:assert/strict');
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
async function getPort(){const s=net.createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const n=s.address().port;await new Promise(r=>s.close(r));return n}
(async()=>{
 const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
 fs.mkdirSync('dist/screenshots',{recursive:true});
 for(const type of ['web','desktop']){
   const temp=fs.mkdtempSync(path.join(os.tmpdir(),'atreyu-ui-'));const root=path.join(temp,'site');fs.cpSync(type==='web'?'dist/web':'dist/Atreyu/estudio',root,{recursive:true});
   const port=await getPort(),host='127.0.0.1:'+port,base='http://'+host;
   const args=['-S',host,'-t',root],env={...process.env},headers={};
   if(type==='desktop'){const lib=path.join(temp,'library'),session=path.join(temp,'session');fs.mkdirSync(lib);fs.mkdirSync(session);Object.assign(env,{ATREYU_DIR:lib,ATREYU_LOCAL_ACCESS:'1',ATREYU_KEY:'integration-ui-secret',ATREYU_HOST:host,ATREYU_SESSION_DIR:session,ATREYU_SHARED:'0'});headers['X-Atreyu']=env.ATREYU_KEY;args.push(path.join(root,'router.php'))}
   const php=spawn('php',args,{cwd:root,env,stdio:['ignore','pipe','pipe']});let log='';php.stderr.on('data',d=>log+=d);
   const page=await browser.newPage({viewport:{width:1366,height:768},extraHTTPHeaders:headers});const errors=[];page.on('pageerror',e=>errors.push(e.message));
   try{
    for(let i=0;i<50;i++){try{await page.goto(base);break}catch{await sleep(150)}}
    if(type==='web'){
     await page.locator('#setupView').waitFor({state:'visible'});
     await page.locator('#setupForm [name=username]').fill('user-test');
     await page.locator('#setupForm [name=password]').fill('Password-test-2026');
     await page.locator('#setupForm button').click();
    }
    await page.locator('#appView').waitFor({state:'visible'});
    await page.locator('[data-tab=creative]').click();await page.locator('#crTitle').fill('El último telegrama · prueba');await page.locator('#crTarget').fill('2');await page.locator('#crCreate').click();
    await page.waitForFunction(()=>document.querySelector('#crHeading').textContent.includes('El último telegrama'));
    await page.locator('#crField_biblia').fill('Lisboa, 1943. Alejandro.');await page.locator('#crField_escaleta').fill('Capítulo 1: la llave. Capítulo 2: continuidad.');await page.locator('#crSavePlan').click();await page.waitForFunction(()=>document.querySelector('#crMessage').textContent==='Operación completada.');
    page.once('dialog',d=>d.accept());await page.locator('#crApprovePlan').click();await page.waitForFunction(()=>document.querySelector('#crStatus').textContent==='Escritura');
    await page.locator('[data-cr=write]').click();await page.locator('#crBuildPrompt').click();await page.waitForFunction(()=>document.querySelector('#crPrompt').value.includes('Capítulo 1'));
    await page.locator('[data-cr=write]').click();await page.locator('#crMin').fill('100');await page.locator('#crChapterText').fill('## Capítulo 1\n\nLa llave de latón. '+('Caminaba por la ciudad. '.repeat(60)));await page.locator('#crSaveChapter').click();await page.waitForFunction(()=>document.querySelector('#crProgress').textContent.startsWith('1 /'));
    await page.locator('[data-cr=memory]').click();await page.locator('#crFact').fill('Llave de latón');await page.locator('#crQuote').fill('La llave de latón.');await page.locator('#crSaveFact').click();await page.waitForFunction(()=>document.querySelector('#crFacts').textContent.includes('Llave de latón'));
    page.once('dialog',d=>d.accept());await page.locator('#crReviewMemory').click();await page.waitForFunction(()=>document.querySelector('#crMessage').textContent==='Operación completada.');
    await page.reload();await page.locator('#appView').waitFor({state:'visible'});await page.locator('[data-tab=creative]').click();await page.waitForFunction(()=>document.querySelector('#crProgress').textContent.startsWith('1 /'));
    await page.locator('[data-cr=bench]').click();await page.locator('#crBenchPreview').click();
    await page.waitForFunction(()=>document.querySelector('#crLabPreview').textContent.includes('lexical: 5/5'));
    // Actual canvas export using a synthetic cover asset served by the production browser.
    await page.route('**/api.php?action=download_print_package_cover&id=fixture-cover',route=>route.fulfill({path:path.join(root,'assets/atreyu-logo.png'),contentType:'image/png'}));
    const cover=await page.evaluate(async()=>{
      const pkg={id:'fixture-cover',front_cover:'test',title:'El expediente ficticio',author:'Autor de prueba',publisher:'Atreyu',page_count:100,paper:'cream',finish:'matte',book_review:'Una sinopsis ficticia de continuidad.',paperback:{available:true,spine_mm:6.35,cover_width_mm:317.5,cover_height_mm:234.95,px_width:3750,px_height:2775,spine_text_allowed:true},hardcover:{available:true,spine_mm:11.15,cover_width_mm:355.95,cover_height_mm:264.6,px_width:4205,px_height:3126,wrap_mm:15,hinge_mm:10}};
      const ebook=await AtPrintTools.compose(pkg,'ebook'),paper=await AtPrintTools.compose(pkg,'paperback'),hard=await AtPrintTools.compose(pkg,'hardcover');
      return {ebook:Array.from(ebook.data),paper:Array.from(paper.data),hard:Array.from(hard.data),dossier:AtPrintTools.dossier(pkg),sizes:[ebook.width,ebook.height,paper.width,paper.height,hard.width,hard.height]};
    });
    assert.deepEqual(cover.sizes,[1600,2560,3750,2775,4205,3126]);assert.match(cover.dossier,/Tapa dura/);
    fs.writeFileSync('dist/screenshots/'+type+'-ebook.jpg',Buffer.from(cover.ebook));fs.writeFileSync('dist/screenshots/'+type+'-paperback.pdf',Buffer.from(cover.paper));fs.writeFileSync('dist/screenshots/'+type+'-hardcover.pdf',Buffer.from(cover.hard));fs.writeFileSync('dist/screenshots/'+type+'-dossier.md',cover.dossier);
    console.log('PASS '+type+' real browser cover exports and automatic benchmark preview');
    await page.screenshot({path:'dist/screenshots/'+type+'-1366.png'});
    await page.setViewportSize({width:800,height:580});await page.screenshot({path:'dist/screenshots/'+type+'-800.png'});
    assert.deepEqual(errors,[]);console.log('PASS '+type+' UI: acceso, proyecto, canon, prompt, escritura, memoria, recuperación y capturas.');
   }catch(e){console.error(type,log,errors);await page.screenshot({path:'dist/screenshots/'+type+'-error.png'});throw e}
   finally{await page.close();php.kill();await sleep(300);fs.rmSync(temp,{recursive:true,force:true})}
 }
 await browser.close()
})().catch(e=>{console.error(e);process.exit(1)});
