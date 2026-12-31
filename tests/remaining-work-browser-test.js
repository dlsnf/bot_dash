"use strict";
const {chromium,webkit}=require("playwright");
const fs=require("node:fs");
const assert=require("node:assert/strict");
const path=require("node:path");
const {tasks,snapshot,coverage,task}=require("./remaining-work-test.js");
const root=path.join(__dirname,".."), out=process.env.BOTDASH_TEST_ARTIFACTS || fs.mkdtempSync(path.join(require("node:os").tmpdir(),"botdash-overview-test-"));
fs.mkdirSync(out,{recursive:true});
const src=fs.readFileSync(path.join(root,"index.html"),"utf8");
const markup=src.slice(src.indexOf('<div class="view-bar">'),src.indexOf('<p id="statErrors"'));
const style=fs.readFileSync(path.join(root,"css/style.css"),"utf8")+"\n"+fs.readFileSync(path.join(root,"css/remaining-work.css"),"utf8");
const currentScript=fs.readFileSync(path.join(root,"js/work-status.js"),"utf8");
const overallScript=fs.readFileSync(path.join(root,"js/remaining-work.js"),"utf8");
const queue=["publish","comments","selection","campaign","review","revision"];
const example=tasks.map(t=>t.id==="s4"?{...t,status:"planned"}:t.id==="r1"?{...t,status:"answer_parallel"}:t.id==="p1"?{...t,status:"running",character:"테스트 이다영",platform:"네이버"}:t);
const fixture=snapshot(1,[...example,task("pd1","publish","completed","일상글"),task("pd2","publish","completed","정보글"),task("pd3","publish","completed","일상글"),task("m1","comments","planned","댓글 확인"),task("v1","revision","held","미발행 원고")],{coverage:{...coverage,selection:"partial",revision:"partial"},currentCategory:"publish",queue});
const complete=snapshot(3,[...fixture.tasks].map(t=>({...t,status:"completed"})),{currentCategory:"",queue});
const current={ok:true,link:"live",workId:"demo",display:{title:"테스트 · 이다영 글 발행",icon:"review",tint:"#30D158",trailing:"4/5",metrics:[
  {label:"작업",value:"일상글 발행",color:"#30D158"},{label:"상태",value:"진행 중",color:"#30D158"},{label:"실행 환경",value:"테스트 환경",color:"#8E8E93"},{label:"담당",value:"테스트 봇",color:"#8E8E93"},{label:"상태 확인",value:"테스트",color:"#8E8E93"},{label:"다음 작업",value:"댓글 확인",color:"#8E8E93"}],progress:{steps:5,step:3}},mirror:true,workers:[],remainingWork:fixture};
const html='<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>로컬 카드 테스트</title><style>'+style+'</style></head><body><main class="wrap"><p style="color:#FFD60A;font-size:15px;font-weight:700;margin:18px 0 0">로컬 테스트 · 예시 데이터 (실제 업무 수량 아님)</p>'+markup+'</main><script>window.fetch=async()=>({ok:true,json:async()=>('+JSON.stringify(current)+')});</script><script>'+overallScript+'</script><script>'+currentScript+'</script><script>window.BotDashWorkStatus.start();</script></body></html>';
fs.writeFileSync(path.join(out,"preview.html"),html);
(async()=>{
if(process.env.PREVIEW_ONLY){console.log("preview created",out);return;}
const browser=process.env.BOTDASH_WEBKIT?await webkit.launch({headless:true}):await chromium.launch({...(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{}),headless:true,args:["--no-sandbox","--disable-dev-shm-usage"]});
let checks=0;
function eq(a,b){checks++;assert.deepEqual(a,b)}
for(const [name,width,height] of [["desktop",1280,900],["mobile",390,844]]){
 const page=await browser.newPage({viewport:{width,height},deviceScaleFactor:1});
 const errors=[];page.on("pageerror",e=>errors.push(String(e)));
 await page.setContent(html,{waitUntil:"load"});
 await page.locator("#remainingWorkPanel .remaining-work-row").first().waitFor();
 await page.waitForFunction(()=>document.querySelector(".remaining-work-count")?.textContent==="4/5 · 진행 중");
 eq(await page.locator(".remaining-work-row").count(),6);
 eq(await page.locator(".remaining-work-row:visible").count(),2);
 eq(await page.locator(".remaining-work-note").count(),0);
 eq(await page.locator(".work-status-title").textContent(),"테스트 · 이다영 글 발행");
 eq(await page.locator(".work-status-fraction").textContent(),"4/5");
 eq(await page.locator(".remaining-work-count").first().textContent(),"4/5 · 진행 중");
 eq(await page.locator(".remaining-work-label").first().textContent(),"1. 글 발행");
 eq(await page.locator(".remaining-work-number").first().evaluate(el=>getComputedStyle(el).color),"rgb(48, 209, 88)");
 eq(await page.locator(".remaining-work-number").nth(1).evaluate(el=>getComputedStyle(el).color),"rgb(174, 174, 178)");
 eq(await page.locator(".remaining-work-count").nth(1).textContent(),"0/1 · 예정");
 eq(await page.locator(".remaining-work-count").nth(2).textContent(),"3/5 · 예정");
 eq(await page.locator(".remaining-work-count").nth(5).textContent(),"보류 1건");
 eq(await page.locator(".remaining-work-bit").allTextContents().then(x=>x.includes("답변 대기·작업 중 1")),true);
 const currentBox=await page.locator("#workStatusPanel").boundingBox(), remainingBox=await page.locator("#remainingWorkPanel").boundingBox();
 eq(width>767?remainingBox.x+remainingBox.width<=currentBox.x+1:remainingBox.y>=currentBox.y+currentBox.height,true);
 eq(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 eq(await page.locator(".remaining-work-list").evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(" ").length),2);
 eq(remainingBox.height<=(width>767?100:120),true);
 if(width>767){eq(remainingBox.width>=500&&remainingBox.width<=560,true);eq(Math.abs(currentBox.width-400)<=1,true);}else{eq(Math.abs(remainingBox.width-currentBox.width)<=1,true);}
 eq(await page.locator(".remaining-work-details").count(),0);
 const currentHead=page.locator(".work-status-head");
 const arrow=page.locator(".work-status-chevron");
 eq(await arrow.isVisible(),true);
 const collapsedArrow=await arrow.evaluate(el=>getComputedStyle(el).transform);
 await currentHead.focus();
 await currentHead.press("Enter");
 eq(await currentHead.getAttribute("aria-expanded"),"true");
 eq(await arrow.evaluate(el=>getComputedStyle(el).transform)===collapsedArrow,false);
 eq(await page.locator(".work-status-title").textContent(),"테스트 · 이다영 글 발행");
 eq(await page.locator(".work-status-fraction").textContent(),"4/5");
 await currentHead.press("Space");
 eq(await currentHead.getAttribute("aria-expanded"),"false");
 eq(await arrow.evaluate(el=>getComputedStyle(el).transform),collapsedArrow);
 await page.screenshot({path:path.join(out,name+".png"),fullPage:true});
 await page.locator(".remaining-work-head").click();
 eq(await page.locator(".remaining-work-head").getAttribute("aria-expanded"),"true");
 eq(await page.locator(".remaining-work-row:visible").count(),6);
 eq(await page.locator(".remaining-work-row.is-current").count(),1);
 eq(await page.locator(".remaining-work-row.is-current .remaining-work-bit").evaluateAll(els=>els.map(el=>getComputedStyle(el).color).filter(c=>c!=="rgb(174, 174, 178)")),["rgb(48, 209, 88)"]);
 eq(await page.locator(".remaining-work-row:not(.is-current) .remaining-work-number,.remaining-work-row:not(.is-current) .remaining-work-bit").evaluateAll(els=>els.every(el=>getComputedStyle(el).color==="rgb(174, 174, 178)")),true);
 eq(await page.locator(".remaining-work-number,.remaining-work-state").evaluateAll(els=>els.every(el=>getComputedStyle(el).whiteSpace==="nowrap"&&el.scrollWidth<=el.clientWidth+1)),true);
 eq(await page.locator(".remaining-work-list").evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(" ").length),2);
 eq(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 eq(await page.locator(".remaining-work-details").count(),0);
 eq(await page.locator(".remaining-work-task").count(),0);
 eq(await page.locator(".remaining-work-breakdown").first().textContent(),"진행 중 1예정 1");
 eq(await page.locator(".remaining-work-list").evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(" ").length),2);
 eq(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await page.screenshot({path:path.join(out,name+"-detail.png"),fullPage:true});
 const advanced=snapshot(2,fixture.tasks.map(t=>t.id==="p1"?{...t,status:"completed"}:t.id==="p2"?{...t,status:"running"}:t),{coverage:fixture.coverage,currentCategory:"publish",queue});
 for(const task of advanced.tasks){
   if(task.category==="selection"&&task.status==="planned")task.title="15:00 발표 결과 후속 확인";
 }
 await page.evaluate(data=>BotDashRemainingWork.accept(data),advanced);
 eq(await page.locator(".remaining-work-count").nth(2).textContent(),"3/5 · 15시 예정");
 eq(await page.locator(".remaining-work-count").nth(2).getAttribute("aria-label"),"확인된 5건 중 완료 3건 · 전체 미확인");
 eq(await page.locator(".remaining-work-count").first().textContent(),"5/5 · 진행 중");
 eq(await page.locator(".remaining-work-details").count(),0);
 eq(await page.locator(".remaining-work-breakdown").first().textContent(),"진행 중 1");
 await page.evaluate(data=>BotDashRemainingWork.accept(data),advanced);
 eq(await page.locator(".remaining-work-breakdown").first().textContent(),"진행 중 1");
 await page.evaluate(data=>BotDashRemainingWork.accept(data),complete);
 eq(await page.locator(".remaining-work-summary").textContent(),"전체 완료");
 eq(await page.locator(".remaining-work-row").count(),0);
 eq(await page.locator(".remaining-work-details").count(),0);
 await page.evaluate(()=>BotDashRemainingWork.accept(null));
 eq(await page.locator(".remaining-work-summary").textContent(),"전체 미확인");
 eq(await page.locator(".remaining-work-row").count(),0);
 await page.evaluate(data=>BotDashRemainingWork.accept(data),complete);
 eq(await page.locator(".remaining-work-summary").textContent(),"전체 완료");
 await page.locator(".remaining-work-head").click();
 eq(await page.locator(".remaining-work-row:visible").count(),0);
 eq(await page.locator(".remaining-work-note").count(),0);
 eq(errors,[]);
 await page.close();
}
// Load the real dashboard, including its ResizeObserver, with all requests intercepted.
const mobileTasks=[
 ...Array.from({length:29},(_,i)=>task("s"+i,"selection",i<27?"completed":i===27?"waiting":"planned")),
 ...Array.from({length:3},(_,i)=>task("c"+i,"campaign","completed")),
 ...Array.from({length:12},(_,i)=>task("h"+i,"publish","held"))
];
const mobileSnapshot=snapshot(1,mobileTasks,{currentCategory:"selection",coverage:{...coverage,campaign:"partial"}});
const mobileStatus={...current,remainingWork:mobileSnapshot,display:{...current.display,title:"체험단 · 선정 확인",trailing:"18:30",
 metrics:[{label:"작업",value:"18:30",color:"#AEAEB2"},{label:"상태",value:"예정 대기 (18:30)",color:"#AEAEB2"},...current.display.metrics.slice(2)]}};
for(const [width,height] of [[320,568],[375,812],[390,844],[430,932]]){
 const page=await browser.newPage({viewport:{width,height},isMobile:true,hasTouch:true,reducedMotion:"reduce"});
 const errors=[];
 page.on("pageerror",e=>errors.push(String(e)));
 let response={...mobileStatus,remainingWork:{...mobileSnapshot,scope:"2026-12-31-confirmed-queue"}};
 await page.clock.setFixedTime(new Date("2026-12-31T23:59:59+09:00"));
 await page.route("**/*",route=>{
   const url=new URL(route.request().url());
   if(url.hostname!=="dashboard.test")return route.abort();
   const file=url.pathname.slice(1);
   if(file==="index.html"||/^(js|css)\/[\w-]+\.(js|css)$/.test(file))
     return route.fulfill({path:path.join(root,file==="js/config.js"?"js/config.example.js":file)});
   return route.fulfill({json:file==="work_status.php"?response:url.searchParams.has("list")?[]:{ok:true,posts:[]}});
 });
 await page.goto("https://dashboard.test/index.html");
 await page.locator(".remaining-work-row").first().waitFor({timeout:5000});
 // Give the empty character list enough height to exercise the sticky boundary.
 await page.evaluate(()=>{document.querySelector("#content > .wrap").style.minHeight="2400px"});
 eq(await page.locator(".remaining-work-count").first().textContent(),"28/29 · 간격 대기");
 eq(await page.locator(".remaining-work-count").nth(1).textContent(),"보류 12건");
 eq(await page.locator(".remaining-work-summary").textContent(),"확인 2건 · 전체 미확인 · 보류 12");
 eq(await page.locator(".remaining-work-label").allTextContents(),["1. 체험단 선정 확인","2. 글 발행"]);
 const measure=async y=>page.evaluate(async y=>{
   window.scrollTo({top:y,behavior:"instant"});
   await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
   const rect=s=>document.querySelector(s).getBoundingClientRect();
   const header=rect(".topbar"),now=rect("#workStatusPanel"),overview=rect("#remainingWorkPanel");
   const overflow=Array.from(document.querySelectorAll(".remaining-work-head,.remaining-work-summary,.remaining-work-label,.remaining-work-count,.remaining-work-bit,.remaining-work-row")).filter(e=>e.scrollWidth>e.clientWidth+1).map(e=>e.textContent);
   return {scroll:scrollY,header:header.bottom,current:now.top,gap:overview.top-now.bottom,overview:overview.top,tabs:rect(".view-side").top,overflow,width:document.documentElement.scrollWidth};
 },y);
 for(const expanded of [false,true]){
   if(expanded){
     await measure(0);
     await page.locator(".remaining-work-head").click();
   }
   const start=await measure(0);
   eq(start.scroll,0);eq(start.gap,8);eq(start.overflow,[]);eq(start.width,width);
   eq(await page.locator(".remaining-work-row:visible").count(),2);
   eq(await page.locator(".remaining-work-count:visible").evaluateAll(nodes=>nodes.every(n=>n.offsetHeight<=Math.ceil(parseFloat(getComputedStyle(n).lineHeight)))),true);
   await page.screenshot({path:path.join(out,"dashboard-"+width+(expanded?"-open":"-start")+".png")});
   const mid=await measure(400),end=await measure(960);
   console.log(width,expanded?"open":"closed",JSON.stringify([start,mid,end]));
   eq(mid.scroll,400);eq(end.scroll,960);
   for(const m of [mid,end]){
     eq(Math.abs(m.current-m.header-12)<1,true);eq(m.current,start.current);eq(m.overflow,[]);
     eq(m.overview,start.overview-m.scroll);eq(m.tabs,start.tabs-m.scroll);
   }
   await page.screenshot({path:path.join(out,"dashboard-"+width+(expanded?"-open-scroll":"-scroll")+".png")});
 }
 await page.locator(".work-status-head").click();
 const bothStart=await measure(0),both=await measure(600);
 eq(await page.locator(".remaining-work-row").filter({hasText:"글 발행"}).locator(".remaining-work-count").textContent(),"보류 12건");
 eq(bothStart.gap,8);eq(both.current,bothStart.current);eq(both.overview,bothStart.overview-600);eq(both.overflow,[]);
 eq(await page.locator(".work-status-head").getAttribute("aria-expanded"),"true");
 // A live status heartbeat must not revive the previous day's queue.
 await page.clock.setFixedTime(new Date("2027-01-01T00:00:01+09:00"));
 await page.reload();
 await page.waitForFunction(()=>document.querySelector(".remaining-work-summary").title.includes("검증 실패"),null,{timeout:5000});
 eq(await page.locator(".remaining-work-row").count(),0);
 eq(await page.locator(".remaining-work-summary").textContent(),"전체 미확인");
 response={...mobileStatus,remainingWork:{...complete,scope:"2027-01-01-confirmed-queue"}};
 await page.evaluate(()=>document.dispatchEvent(new Event("visibilitychange")));
 await page.getByText("전체 완료",{exact:true}).waitFor({timeout:5000});
 eq(await page.locator(".remaining-work-row").count(),0);
 eq(errors,[]);
 await page.close();
}
await browser.close();
console.log("PASS browser",checks,"assertions, desktop/mobile, screenshots:",out);
})().catch(e=>{console.error(e);process.exitCode=1});
