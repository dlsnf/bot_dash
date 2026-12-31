"use strict";
const assert=require("node:assert/strict");
const f=require("../js/remaining-work.js");
const ids=["selection","campaign","review","publish","comments","revision"];
const coverage=Object.fromEntries(ids.map(k=>[k,"known"]));
function task(id,category,status,kind="선정 확인"){return {id,category,status,title:"테스트 "+id,character:"테스트 캐릭터",platform:"테스트 플랫폼",kind}}
function snapshot(revision,tasks,extra={}){return {version:1,scope:"demo-scope",revision,currentCategory:tasks.some(t=>t.category==="selection"&&t.status==="running")?"selection":"",queue:ids,coverage:{...coverage},tasks,...extra}}
const tasks=[task("s1","selection","completed"),task("s2","selection","completed"),task("s3","selection","completed"),task("s4","selection","running"),task("s5","selection","planned"),
  task("r1","review","answer_blocked"),task("r2","review","held"),task("c1","campaign","answer_parallel"),task("c2","campaign","planned"),task("c3","campaign","error"),
  task("p1","publish","planned","일상글"),task("p2","publish","planned","정보글")];
const st=f.createStore();
let checks=0;
function eq(a,b){checks++;assert.deepEqual(a,b)}
eq(st.accept(snapshot(1,[...tasks,tasks[0]])).ok,true);
let v=f.summarize(st.current());
eq(v.rows.map(x=>x.label),["1. 체험단 선정 확인","2. 체험단 조사·신청","3. 리뷰·정산","4. 글 발행"]);
eq([v.rows[0].done,v.rows[0].ordinal,v.rows[0].total,v.rows[0].ratio,v.rows[0].ending],[3,4,5,"4/5","진행 중"]);
eq(v.rows[0].tasks.length,2);
eq(v.rows[2].total,1);eq(v.rows[2].held,1);eq(v.rows[2].color,"#AEAEB2");
eq(v.rows[1].counts.map(x=>x.color),["#FF453A","#FFD60A","#30D158"]);
eq(v.rows[3].ratio,"0/2");eq(v.rows[3].ending,"예정");eq(v.rows.length,4);
eq(st.accept(snapshot(1,tasks)).changed,false);
const finished=tasks.map(t=>t.id==="s4"?{...t,status:"completed"}:t.id==="s5"?{...t,status:"running"}:t);
eq(st.accept(snapshot(2,finished)).ok,true);
v=f.summarize(st.current());eq([v.rows[0].done,v.rows[0].ordinal,v.rows[0].ratio],[4,5,"5/5"]);
eq(v.rows[0].tasks.map(t=>t.id),["s5"]);
eq(st.accept(snapshot(1,tasks)).stale,true);
eq(st.accept(snapshot(3,[...finished,{...finished[0],status:"running"}])).ok,false);
eq(st.accept(snapshot(3,tasks)).ok,false);
eq(st.accept(snapshot(3,finished.filter(t=>t.id!=="s5"))).ok,false);
const kept=finished.filter(t=>t.id!=="s4");eq(st.accept(snapshot(3,kept)).ok,true);eq(f.summarize(st.current()).rows[0].total,5);
const allDone=finished.map(t=>({...t,status:"completed"}));
eq(st.accept(snapshot(4,allDone)).ok,true);v=f.summarize(st.current());eq(v.complete,true);eq(v.rows,[]);
eq(st.accept(snapshot(1,[],{scope:"new-scope",coverage:{...coverage,comments:"partial",revision:"unknown"}})).ok,true);
v=f.summarize(st.current());eq(v.complete,false);eq(v.rows,[]);eq(v.uncertain,2);
eq(f.summarize(null).uncertain,6);
eq(f.normalize(snapshot(1,tasks)).tasks.length,tasks.length);
const moved=tasks.map(t=>t.id==="p1"?{...t,status:"running"}:t);
const reordered=f.summarize(f.normalize(snapshot(1,moved,{currentCategory:"publish",queue:["publish","comments","selection","campaign","review","revision"]})));
eq(reordered.rows[0].label,"1. 글 발행");eq(reordered.rows[1].label,"2. 체험단 선정 확인");
eq(f.createStore().accept(snapshot(1,tasks,{currentCategory:"publish"})).ok,false);
eq(f.createStore().accept(snapshot(2147483648,tasks)).ok,false);
eq(f.createStore().accept(snapshot(1,[{...tasks[0],title:"https://example.invalid"}])).ok,false);
const partial=f.summarize(f.normalize(snapshot(1,tasks,{coverage:{...coverage,selection:"partial"}})));
eq(partial.rows[0].ratio,"4/5");eq(partial.rows[0].ending,"진행 중");eq(partial.rows[0].color,"#30D158");eq(partial.rows[0].complete,false);
eq(partial.uncertain,1);eq(partial.complete,false);
const partialDone=f.summarize(f.normalize(snapshot(1,tasks.filter(t=>t.category==="selection"&&t.status==="completed"),{currentCategory:"",coverage:{...coverage,selection:"partial"}})));
eq(partialDone.rows,[]);eq(partialDone.complete,false);eq(partialDone.uncertain,1);
let day="2026-12-31";
const daily=f.createStore(()=>day);
const previous=snapshot(99,tasks,{scope:"2026-12-31-confirmed-queue"});
eq(daily.accept(previous).ok,true);
day="2027-01-01";
eq(daily.current(),null);
eq(daily.accept(previous).stale,true);
eq(daily.accept(snapshot(1,[],{scope:"2027-01-01-confirmed-queue"})).ok,true);
eq(daily.accept(previous).stale,true);
eq(daily.current().scope,"2027-01-01-confirmed-queue");
eq(f.createStore(()=>day).accept(previous).stale,true);
const mixed=f.summarize(snapshot(1,[task("a","selection","completed"),task("b","selection","held"),task("c","revision","waiting")],{currentCategory:"revision"}));
eq(mixed.rows.map(r=>[r.label,r.ratio]),[["1. 원고 수정","1/1"],["2. 체험단 선정 확인","보류 1건"]]);
const activeView=f.summarize(f.normalize(snapshot(1,tasks)));
eq(activeView.rows.filter(r=>r.color!=="#AEAEB2").map(r=>r.id),["selection"]);
eq(activeView.rows[0].counts.map(x=>[x.status,x.displayColor]),[["running","#30D158"],["planned","#AEAEB2"]]);
eq(activeView.rows.slice(1).flatMap(r=>r.counts).every(x=>x.displayColor==="#AEAEB2"),true);
eq(activeView.rows[2].counts.find(x=>x.status==="answer_blocked").color,"#FF9F0A");
const noCurrent=f.summarize(f.normalize(snapshot(1,tasks,{currentCategory:""})));
eq(noCurrent.rows.every(r=>r.color==="#AEAEB2"&&r.counts.every(x=>x.displayColor==="#AEAEB2")),true);
const selection=Array.from({length:35},(_,i)=>({
  ...task("check"+i,"selection",i<14?"completed":i<30?"planned":"held"),
  title:i<14||i>=30?"13:00 기존 계정 선정 결과 확인":"15:00 발표 결과 후속 확인"
}));
function schedule(items){
  return f.summarize(f.normalize(snapshot(1,items,{coverage:{...coverage,selection:"partial"}}))).rows[0];
}
const scheduled=schedule(selection);
eq([scheduled.ratio,scheduled.ending,scheduled.remaining,scheduled.held,scheduled.complete,scheduled.color],["14/30","15시 예정",16,5,false,"#AEAEB2"]);
for(const title of ["13:00 다른 시간","미정","24:00 오류","15:60 오류","발표 15:00","15:00 또는 16:00 발표"]){
  eq(schedule(selection.map((t,i)=>i===29?{...t,title}:t)).ending,"예정");
}
eq(schedule(selection.map(t=>({...t,title:"09:30 발표"}))).ending,"09:30 예정");
for(const publish of ["known","partial"]){
  const heldOnly=f.summarize(f.normalize(snapshot(1,[task("h1","publish","held"),task("h2","publish","held")],{coverage:{...coverage,publish}})));
  const row=heldOnly.rows.find(r=>r.id==="publish");
  eq([row.ratio,row.ending,row.total,heldOnly.complete],["보류 2건","",0,false]);
}
console.log("PASS",checks,"assertions");
module.exports={tasks,snapshot,coverage,task};
