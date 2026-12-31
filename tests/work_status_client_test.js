"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
class Element {
  constructor() {
    this.className = "";
    this.hidden = false;
    this.children = [];
    this.textContent = "";
    this.style = {};
    this.dataset = {};
    this.attrs = {};
    this.listeners = {};
    this.classList = {
      contains: value => this.className.split(" ").includes(value),
      toggle: (value, state) => {
        const classes = new Set(this.className.split(" ").filter(Boolean));
        if (state) classes.add(value); else classes.delete(value);
        this.className = Array.from(classes).join(" ");
      }
    };
  }
  setAttribute(key, value) { this.attrs[key] = value; }
  appendChild(child) { child.parentElement = this; this.children.push(child); }
  replaceChildren() { this.children = []; }
  addEventListener(key, handler) { this.listeners[key] = handler; }
  querySelector(selector) {
    if (this.selectors) return this.selectors[selector] || null;
    if (selector === '[aria-current="true"]') {
      for (const child of this.children) {
        for (const row of child.children) {
          if (row.attrs["aria-current"] === "true") return row;
        }
      }
    }
    return null;
  }
  click() { this.listeners.click(); }
}
const card = new Element();
card.className = "work-status-card is-collapsed";
card.selectors = {};
for (const name of ["head", "mark", "title", "fraction", "note", "grid", "bar", "workers", "badge"]) {
  card.selectors[".work-status-" + name] = new Element();
}
const t = card.selectors[".work-status-title"];
const f = card.selectors[".work-status-fraction"];
const bar = card.selectors[".work-status-bar"];
const list = card.selectors[".work-status-workers"];
const grid = card.selectors[".work-status-grid"];
const page = {
  getElementById: id => id === "workStatusPanel" ? card : null,
  createElement: () => new Element(),
  visibilityState: "visible",
  addEventListener: () => {}
};
function display(title, tint, progress) {
  return { title, icon: "apply", tint, trailing: "3/" + progress,
    metrics: [{ label: "작업", value: title, color: tint },
      { label: "다음 12:52", value: "댓글 확인 (6/12)", color: "#8E8E93" }],
    progress: { steps: progress, step: 3 } };
}
const main = display("폰과 동일한 대표", "#FFD60A", 20);
const workers = [
  { id: "a", kind: "draft", title: "원고봇", step: "작성", done: 3, total: 4, tone: "green", display: display("작업봇 상세", "#30D158", 4) },
  { id: "b", kind: "review", title: "검수봇", step: "대기", done: 3, total: 5, tone: "yellow", display: display("또 다른 봇", "#FFD60A", 5) }
];
let payload = { ok: true, link: "live", workId: "work-1", seq: 1, receivedAt: "2026-12-31T11:00:00+09:00", display: main, mirror: true, workers, pin: "b", cycle: true };
const timers = new Map();
let counter = 0;
const sandbox = {
  window: { matchMedia: () => ({ matches: false }) },
  document: page, fetch: async () => ({ ok: true, json: async () => payload }),
  setInterval: (cb, ms) => { timers.set(++counter, { cb, ms }); return counter; },
  clearInterval: id => timers.delete(id)
};
vm.runInNewContext(fs.readFileSync(require("node:path").join(__dirname, "../js/work-status.js"), "utf8"), sandbox);
sandbox.window.BotDashWorkStatus.start();
function tick() { return new Promise(resolve => setImmediate(resolve)); }
async function refresh(next) {
  payload = next;
  const poll = [...timers.values()].find(timer => timer.ms === 10000);
  assert.ok(poll);
  poll.cb();
  await tick();
}
setImmediate(async () => {
  assert.equal(t.textContent, main.title);
  assert.equal(f.textContent, "3/20");
  assert.equal(f.style.color, "#FFD60A");
  assert.equal(grid.children[1].children[0].textContent, "다음 12:52");
  assert.equal(bar.children.length, 20);
  assert.equal(bar.children.filter(piece => piece.className.includes("is-on")).length, 3);
  assert.ok(![...timers.values()].some(timer => timer.ms === 8000));
  const first = list.children[0].children[0];
  first.click();
  assert.equal(t.textContent, "작업봇 상세");
  assert.equal(f.style.color, "#30D158");
  await refresh({ ...payload, seq: 2, receivedAt: "2026-12-31T11:01:00+09:00" });
  assert.equal(t.textContent, "작업봇 상세", "heartbeat keeps manual drilldown");
  assert.equal(list.children[0].children[0].attrs["aria-current"], "true");
  list.children[0].children[0].click();
  assert.equal(t.textContent, main.title, "same button returns to primary mirror");
  list.children[0].children[0].click();
  const updated = workers.map(worker => worker.id === "a" ? { ...worker, display: display("갱신된 작업봇", "#30D158", 6) } : worker);
  await refresh({ ...payload, seq: 3, workers: updated });
  assert.equal(t.textContent, "갱신된 작업봇", "selected worker tracks live updates");
  await refresh({ ...payload, seq: 4, workers: workers.slice(1) });
  assert.equal(t.textContent, main.title, "removed worker falls back to authoritative display");
  await refresh({ ...payload, seq: 5, workers });
  assert.equal(t.textContent, main.title);
  list.children[0].children[0].click();
  await refresh({ ...payload, seq: 6, workId: "work-2" });
  assert.equal(t.textContent, main.title, "new work resets manual drilldown");
  await refresh({ ...payload, seq: 7, mirror: false, workId: "legacy", pin: "a",
    workers: workers.map(worker => ({ ...worker, tone: "green" })) });
  assert.equal(t.textContent, "작업봇 상세", "legacy uses assigned worker");
  const cycle = [...timers.values()].find(timer => timer.ms === 8000);
  assert.ok(cycle, "legacy retains automatic cycle");
  cycle.cb();
  assert.equal(t.textContent, "또 다른 봇", "legacy rotation still advances");
  console.log("OK actual card renders primary mirror, drilldown, heartbeat, live update, disappearance, new work, labels, color and 20 segments");
});
