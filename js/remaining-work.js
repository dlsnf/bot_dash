/* Local prototype; optional separate snapshot; the current-task card is untouched. */
(function(root,factory){
  const api=factory();
  if(typeof module==="object"&&module.exports)module.exports=api;
  root.BotDashRemainingWork=api;
})(typeof globalThis!=="undefined"?globalThis:this,function(){
  "use strict";
  const C=[["selection","체험단 선정 확인"],["campaign","체험단 조사·신청"],["review","리뷰·정산"],["publish","글 발행"],["comments","댓글 관리"],["revision","원고 수정"]];
  const S={running:["진행 중","#30D158"],planned:["예정","#30D158"],waiting:["간격 대기","#30D158"],
    answer_blocked:["답변 대기","#FF9F0A"],answer_parallel:["답변 대기·작업 중","#FFD60A"],error:["오류·중단","#FF453A"],
    held:["보류","#8E8E93"],unknown:["미확인","#8E8E93"],completed:["완료","#30D158"]};
  const IDS=C.map(x=>x[0]), ORDER=["error","answer_blocked","answer_parallel","running","planned","waiting","held","unknown"];
  const valid=(s,n)=>typeof s==="string"&&s.length>0&&s.length<=n&&!/[\x00-\x1f\x7f<>]/.test(s)&&!/:\/\/|url\(/i.test(s);
  const key=s=>valid(s,100)&&/^[A-Za-z0-9][A-Za-z0-9:_-]*$/.test(s);
  const fields=(v,a)=>v&&typeof v==="object"&&!Array.isArray(v)&&Object.keys(v).every(k=>a.includes(k));
  function normalize(raw){
    if(!fields(raw,["version","scope","revision","coverage","tasks","currentCategory","queue"])||raw.version!==1||!key(raw.scope)||
      !Number.isSafeInteger(raw.revision)||raw.revision<1||raw.revision>2147483647||!fields(raw.coverage,IDS)||!Array.isArray(raw.tasks)||raw.tasks.length>120||!Array.isArray(raw.queue)||raw.queue.length!==IDS.length||new Set(raw.queue).size!==IDS.length||!raw.queue.every(id=>IDS.includes(id))||!(raw.currentCategory===""||IDS.includes(raw.currentCategory)))throw Error("snapshot");
    const coverage={}; IDS.forEach(id=>{if(!["known","partial","unknown"].includes(raw.coverage[id]))throw Error("coverage");coverage[id]=raw.coverage[id]});
    const byId=new Map();
    raw.tasks.forEach(t=>{
      if(!fields(t,["id","category","status","title","character","platform","kind"])||!key(t.id)||!IDS.includes(t.category)||
        !Object.hasOwn(S,t.status)||!valid(t.title,140)||!valid(t.character,40)||!valid(t.platform,60)||!valid(t.kind,40)||coverage[t.category]==="unknown")throw Error("task");
      const task={id:t.id,category:t.category,status:t.status,title:t.title,character:t.character,platform:t.platform,kind:t.kind};
      if(byId.has(t.id)&&JSON.stringify(task)!==JSON.stringify(byId.get(t.id)))throw Error("conflicting ID");
      byId.set(t.id,task);
    });
    if(raw.currentCategory&&!([...byId.values()].some(t=>t.category===raw.currentCategory&&["running","waiting"].includes(t.status))))throw Error("current category not active");
    return {version:1,scope:raw.scope,revision:raw.revision,currentCategory:raw.currentCategory,queue:raw.queue.slice(),coverage,tasks:[...byId.values()].sort((a,b)=>a.id.localeCompare(b.id))};
  }
  function createStore(){
    let state=null;
    return {accept(raw){
      let next; try{ next=normalize(raw) }catch(e){return {ok:false,error:e.message}}
      if(state&&next.scope===state.scope){
        if(next.revision<state.revision)return {ok:true,changed:false,stale:true};
        const map=new Map(next.tasks.map(t=>[t.id,t]));
        for(const old of state.tasks){
          const now=map.get(old.id);
          if(now&&old.category!==now.category)return {ok:false,error:"category changed"};
          if(old.status==="completed"){
            if(now&&now.status!=="completed")return {ok:false,error:"completed ID reopened"};
            if(!now){
              if(next.coverage[old.category]==="unknown")return {ok:false,error:"completed category unknown"};
              map.set(old.id,old);
            }
          }else if(!now&&next.coverage[old.category]==="known")return {ok:false,error:"task disappeared without result"};
        }
        next.tasks=[...map.values()].sort((a,b)=>a.id.localeCompare(b.id));
        if(next.revision===state.revision){
          const equal=JSON.stringify(next)===JSON.stringify(state);
          return {ok:equal,changed:false,error:equal?"":"revision conflict"};
        }
      }
      state=next;return {ok:true,changed:true};
    },current:()=>state};
  }
  function summarize(snapshot){
    let rows=C.map(([id,label])=>{
      const coverage=snapshot?snapshot.coverage[id]:"unknown";
      const all=snapshot?snapshot.tasks.filter(t=>t.category===id):[];
      const done=all.filter(t=>t.status==="completed").length, held=all.filter(t=>t.status==="held").length;
      const tasks=all.filter(t=>t.status!=="completed"), active=tasks.filter(t=>t.status!=="held");
      const total=done+active.length;
      const counts=ORDER.map(status=>({status,label:S[status][0],color:S[status][1],count:tasks.filter(t=>t.status===status).length})).filter(x=>x.count);
      const started=active.some(t=>["running","waiting","error","answer_blocked","answer_parallel"].includes(t.status));
      const ordinal=Math.min(total,done+(started?1:0));
      const complete=coverage==="known"&&tasks.length===0;
      const uncertain=coverage!=="known";
      const ratio=uncertain?(total?"확인 "+total+"건":"미확인"):ordinal+"/"+total;
      const current=counts.filter(x=>x.status!=="held"&&x.status!=="planned");
      const primary=current.length===1?current[0]:!current.length?counts.find(x=>x.status==="planned"||x.status==="held"):null;
      const ending=complete?"완료":!active.length&&held?"보류":primary?primary.label:"복합 상태";
      const color=complete?S.completed[1]:uncertain?S.unknown[1]:primary?primary.color:"#f2f2f7";
      return {id,label,coverage,done,held,total,ordinal,ratio,ending,color,tasks,counts,complete,uncertain,remaining:active.length};
    });
    const queue=snapshot?snapshot.queue:IDS;
    const rank=row=>snapshot&&snapshot.currentCategory===row.id?0:row.tasks.some(t=>["running","waiting"].includes(t.status))?1:row.tasks.some(t=>["planned","error","answer_blocked","answer_parallel"].includes(t.status))?2:3;
    rows.sort((a,b)=>rank(a)-rank(b)||queue.indexOf(a.id)-queue.indexOf(b.id));
    rows=rows.map((row,index)=>({...row,label:(index+1)+". "+row.label}));
    const observed=rows.reduce((n,x)=>n+x.remaining,0), held=rows.reduce((n,x)=>n+x.held,0), uncertain=rows.filter(x=>x.uncertain).length;
    return {rows,observed,held,uncertain,complete:!uncertain&&!observed&&!held};
  }
  const store=createStore(), expanded=new Set();
  function el(tag,cls,label){const n=document.createElement(tag);if(cls)n.className=cls;if(label!=null)n.textContent=label;return n}
  function render(notice, unavailable){
    const p=document.getElementById("remainingWorkPanel");if(!p)return;
    const v=summarize(unavailable?null:store.current()), top=p.querySelector(".remaining-work-summary"), list=p.querySelector(".remaining-work-list");
    top.textContent=v.complete?"전체 완료":(v.uncertain?(v.observed?"확인 "+v.observed+"건 · 전체 미확인":"전체 미확인"):"남은 "+v.observed+"건")+(v.held?" · 보류 "+v.held:"");
    p.dataset.unavailable=unavailable?"1":"0";top.title=notice||top.textContent;p.classList.toggle("is-complete",v.complete);list.replaceChildren();
    v.rows.forEach(row=>{
      const item=el("li","remaining-work-row"), line=el("div","remaining-work-line"), value=el("span","remaining-work-count",row.ratio+(row.complete?" 완료":!row.uncertain?" "+row.ending:""));
      const label=el("span","remaining-work-label",row.label);label.title=row.label;value.title=value.textContent;line.append(label,value);item.append(line);
      value.style.color=row.color;
      const bits=el("div","remaining-work-breakdown");
      if(!row.complete&&row.done)bits.append(el("span","remaining-work-bit","완료 "+row.done));
      row.counts.forEach(x=>{const b=el("span","remaining-work-bit",x.label+" "+x.count);b.style.color=x.color;bits.append(b)});
      if(row.uncertain&&row.coverage==="partial")bits.append(el("span","remaining-work-bit is-unknown","전체 미확인"));
      if(bits.children.length)item.append(bits);
      if(row.tasks.length){
        const detail=el("details","remaining-work-details");detail.open=expanded.has(row.id);detail.append(el("summary","","캐릭터·플랫폼별 상세"));
        const tasks=el("ul","remaining-work-tasks");
        row.tasks.forEach(t=>{
          const li=el("li","remaining-work-task"), status=el("span","remaining-work-task-status",S[t.status][0]);status.style.color=S[t.status][1];
          li.append(el("span","remaining-work-task-meta",t.character+" · "+t.platform+" · "+t.kind),status,el("span","remaining-work-task-title",t.title));tasks.append(li);
        });
        detail.append(tasks);detail.addEventListener("toggle",()=>detail.open?expanded.add(row.id):expanded.delete(row.id));item.append(detail);
      }
      list.append(item);
    });
  }
  function accept(raw){
    if(raw==null){render("전체 업무 데이터 미확인",true);return}
    const r=store.accept(raw);if(!r.ok){render("자료 검증 실패 · 현재 업무 미확인",true);return r}
    const panel=document.getElementById("remainingWorkPanel");if(r.changed||(panel&&panel.dataset.unavailable==="1"))render("");return r;
  }
  if(typeof document!=="undefined")document.addEventListener("DOMContentLoaded",()=>{
    const panel=document.getElementById("remainingWorkPanel");
    if(panel){
      const button=panel.querySelector(".remaining-work-head");
      button.addEventListener("click",()=>{
        const open=panel.classList.toggle("is-expanded");
        button.setAttribute("aria-expanded",open?"true":"false");
      });
    }
    render("전체 업무 데이터 미확인",true);
  });
  return {accept,normalize,summarize,createStore,statuses:S};
});
