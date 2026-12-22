const {chromium}=require('playwright'),fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
(async()=>{const browser=await chromium.launch({executablePath:process.env.CHROMIUM||'/usr/bin/chromium',headless:true,args:['--no-sandbox']});
for(const target of ['work/web','work/desktop/Atreyu/estudio']){
 const page=await browser.newPage({viewport:{width:1366,height:768}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 let p=null;
 await page.route('http://atreyu.test/**',async route=>{
  const u=new URL(route.request().url());let f=u.pathname.slice(1)||'index.php';
  if(f==='api.php'){
   const action=u.searchParams.get('action');let b={};try{b=route.request().postDataJSON()||{}}catch{}
   let d={ok:true};if(action==='status')Object.assign(d,{setup:true,authenticated:true,local_access:true});else if(action==='bootstrap')Object.assign(d,{csrf:'test',languages:{es:{name:'Español'}},publishers:[],authors:[],series:[],projects:[],drafts:[],builds:[],print_editions:[],print_packages:[],print_publications:[],settings:{},diagnostics:{writable:true,php:'mock'}});
   else if(action==='creative_list')Object.assign(d,{projects:p?[{id:p.id,title:p.title,chapters:Object.keys(p.chapters).length,target:p.target}]:[],providers:['openai','ollama'],curl:false,prompts:require('../creative/prompts.json')});
   else if(action==='creative_new'){p={id:'creative_test',title:b.title,author:b.author,seal:'Atreyu',target:b.target,words:b.words,revision:1,chapters:{},facts:[],ledger:[],benchmark:[],reports:[],budget:5,plan_approved:false,approved:false};d.id=p.id}
   else if(action==='creative_get')Object.assign(d,{project:p,spent:0});
   else if(action==='creative_plan'){Object.assign(p,b);p.revision++}
   else if(action==='creative_approve_plan'){p.plan_approved=true;p.revision++}
   await route.fulfill({json:d});return;
  }
  const file=path.resolve(target,f);if(!file.startsWith(path.resolve(target)+path.sep)||!fs.existsSync(file))return route.fulfill({status:404,body:''});
  const t=f.endsWith('.js')?'application/javascript':f.endsWith('.css')?'text/css':f.endsWith('.php')?'text/html':undefined;
  await route.fulfill({path:file,contentType:t});
 });
 await page.goto('http://atreyu.test/');await page.locator('#appView').waitFor({state:'visible'});await page.locator('[data-tab=creative]').click();await page.locator('#crTitle').fill('Novela de prueba');await page.locator('#crCreate').click();await page.locator('#crHeading').waitFor();await page.waitForFunction(()=>document.querySelector('#crHeading').textContent.includes('Novela de prueba'));
 await page.locator('#crField_biblia').fill('Lisboa 1943');await page.locator('#crField_escaleta').fill('Capítulo 1: acción.');await page.locator('#crSavePlan').click();await page.waitForFunction(()=>document.querySelector('#crMessage').textContent.includes('completada'));
 page.once('dialog',d=>d.accept());await page.locator('#crApprovePlan').click();await page.waitForFunction(()=>document.querySelector('#crStatus').textContent==='Escritura');await page.locator('[data-cr=write]').click();await page.locator('#crBuildPrompt').click();await page.locator('#crPrompt').waitFor();assert.match(await page.locator('#crPrompt').inputValue(),/Capítulo 1/);
 await page.setViewportSize({width:800,height:580});await page.screenshot({path:target.includes('desktop')?'.out/desktop-ui.png':'.out/web-ui.png',fullPage:false});
 assert.deepEqual(errors,[]);await page.close();console.log('PASS mock UI '+target+': navigation, creation, plan, approval, prompt, narrow layout');
}
await browser.close()})().catch(e=>{console.error(e);process.exit(1)});
