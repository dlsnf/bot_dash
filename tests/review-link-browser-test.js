"use strict";
const {chromium}=require("playwright");
const fs=require("node:fs");
const path=require("node:path");
const assert=require("node:assert/strict");
const root=path.join(__dirname,"..");
const dashboard="https://nuricarrot.com/bot_dash/";
const review="https://nuricarrot.com/review/";
// Use the actual dashboard document and styles with app data/network disabled.
// The boot screen normally disappears after authenticated dashboard startup.
const html=fs.readFileSync(path.join(root,"index.html"),"utf8")
  .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,"")
  .replace('class="is-booting"','');
const css=fs.readFileSync(path.join(root,"css/style.css"),"utf8");
const remaining=fs.readFileSync(path.join(root,"css/remaining-work.css"),"utf8");
(async()=>{
 const browser=await chromium.launch({...(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{}),headless:true,args:["--no-sandbox","--disable-dev-shm-usage"]});
 let checks=0;
 function eq(actual,expected){checks++;assert.deepEqual(actual,expected);}
 try{
   for(const width of [1280,1180,900,768,390,320]){
     const page=await browser.newPage({viewport:{width,height:844}});
     let visited=0;
     await page.route("**/*", async route=>{
       const url=route.request().url();
       if(url===dashboard)return route.fulfill({contentType:"text/html; charset=utf-8",body:html});
       if(url===review){visited++;return route.fulfill({contentType:"text/html; charset=utf-8",body:"<h1>체험단 관리사이트 테스트</h1>"});}
       if(url.startsWith(dashboard+"css/style.css"))return route.fulfill({contentType:"text/css; charset=utf-8",body:css});
       if(url.startsWith(dashboard+"css/remaining-work.css"))return route.fulfill({contentType:"text/css; charset=utf-8",body:remaining});
       return route.abort();
     });
     await page.goto(dashboard,{waitUntil:"domcontentloaded"});
     const link=page.getByRole("link",{name:"체험단 신청"});
     eq(await link.count(),1);
     eq(await link.isVisible(),true);
     eq(await link.getAttribute("href"),review);
     eq(await page.locator(".view-tabs [role=tab]").count(),2);
     eq(await page.locator(".view-tabs a").count(),0);
     eq(await page.locator("#countUpdated").count(),1);
     eq(await page.locator("#countReload").count(),1);
     // Match the real rendered timestamp width (not only the initial —).
     await page.locator("#countUpdated").evaluate(el=>{
       el.replaceChildren(...Array.from("2027-01-02 22:40:22",ch=>{
         const span=document.createElement("span");
         span.className="tab-ch"+(/[0-9]/.test(ch)?" is-digit":ch===" "?" is-gap":"");
         span.textContent=ch;return span;
       }));
     });
     const reload=page.locator("#countReload");
     eq(await link.evaluate(el=>el.previousElementSibling?.id),"countReload");
     eq(await link.evaluate(el=>el.parentElement.classList.contains("tab-action-pair")),true);
     eq(await page.locator(".tab-action-pair").evaluate(el=>getComputedStyle(el).flexWrap),"nowrap");
     const box=await link.boundingBox(), refreshBox=await reload.boundingBox();
     eq(box.x>=refreshBox.x+refreshBox.width-1&&box.x-(refreshBox.x+refreshBox.width)<=10,true);
     eq(Math.abs((box.y+box.height/2)-(refreshBox.y+refreshBox.height/2))<=3,true);
     eq(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
     eq(box.height>=44&&box.x>=0&&box.x+box.width<=width+1,true);
     eq(await link.evaluate(el=>el.scrollWidth<=el.clientWidth+1),true);
     await link.focus();
     await Promise.all([page.waitForURL(review),link.press("Enter")]);
     eq(page.url(),review);
     eq(visited,1);
     eq(await page.getByRole("heading",{name:"체험단 관리사이트 테스트"}).isVisible(),true);
     await page.close();
   }
   console.log("OK review link mobile/desktop exact navigation, accessible label, no tab or refresh change ("+checks+" assertions)");
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
