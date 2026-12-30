/**
 * 로그인한 대시보드의 업무 현황.
 * 10초마다 읽기 전용 API만 다시 받는다. 방문자·최근 게시물 갱신과는 따로 돈다.
 * 같은 응답이면 다시 그리지 않는다. 상태 파일이 없으면 연동 대기만 보여 주고 진행을 만들지 않는다.
 */
(function () {
  var POLL_MS = 10000;
  var CYCLE_MS = 8000;
  var ICONS = {
    research: "fa-magnifying-glass",
    draft: "fa-pen",
    photo: "fa-camera",
    review: "fa-clipboard-check",
    comment: "fa-comment",
    apply: "fa-paper-plane",
    other: "fa-briefcase",
    clock: "fa-clock",
    plug: "fa-plug",
    hourglass: "fa-hourglass-half"
  };
  var TONES = { green: 1, yellow: 1, red: 1, gray: 1, quiet: 1 };

  function iconName(name) {
    return ICONS[name] ? name : "other";
  }

  function setIcon(node, name) {
    if (!node) return;
    node.className = "fa-solid " + ICONS[iconName(name)];
  }

  function text(node, value) {
    if (!node) return;
    var next = value == null ? "" : String(value);
    if (node.textContent !== next) node.textContent = next;
  }

  function toneClass(tone) {
    return TONES[tone] ? "is-" + tone : "";
  }

  function waitingView() {
    return {
      ok: true,
      link: "waiting",
      tone: "gray",
      icon: "plug",
      button: "대기",
      title: "연동 대기",
      fraction: "",
      note: "맥미니에서 상태 파일이 도착하면 여기에 표시됩니다.",
      rows: [],
      done: 0,
      total: 0,
      showBar: false,
      workers: [],
      pin: "",
      cycle: false,
      checkedAt: "",
      receivedAt: "",
      seq: 0,
      version: 0,
      workId: ""
    };
  }

  function delayedView(source) {
    var copy = JSON.parse(JSON.stringify(source));
    copy.link = "delayed";
    copy.tone = "gray";
    copy.icon = "clock";
    copy.button = "지연";
    copy.cycle = false;
    if (Array.isArray(copy.rows)) {
      copy.rows.forEach(function (row) {
        if (!row) return;
        if (row.k === "상태") {
          row.v = "상태 확인 지연";
          row.tone = "gray";
        } else if (row.tone === "green" || row.tone === "yellow" || row.tone === "red") {
          row.tone = "quiet";
        }
      });
    }
    return copy;
  }

  function boot() {
    var button = document.getElementById("workStatusToggle");
    var panel = document.getElementById("workStatusPanel");
    if (!button || !panel || button.dataset.ready === "1") return;
    button.dataset.ready = "1";
    var card = panel.querySelector(".work-status-card");
    var mark = panel.querySelector(".work-status-mark");
    var title = panel.querySelector(".work-status-title");
    var fraction = panel.querySelector(".work-status-fraction");
    var note = panel.querySelector(".work-status-note");
    var grid = panel.querySelector(".work-status-grid");
    var bar = panel.querySelector(".work-status-bar");
    var list = panel.querySelector(".work-status-workers");
    var cells = [];
    var index;
    for (index = 0; index < 6; index += 1) {
      var cell = document.createElement("div");
      cell.className = "work-status-cell";
      var label = document.createElement("span");
      label.className = "work-status-k";
      var value = document.createElement("span");
      value.className = "work-status-v";
      cell.appendChild(label);
      cell.appendChild(value);
      cells.push({ label: label, value: value });
      if (grid) grid.appendChild(cell);
    }

    var seen = "";
    var failed = false;
    var payload = waitingView();
    var userPin = "";
    var focus = 0;
    var pollTimer = 0;
    var cycleTimer = 0;
    var gen = 0;
    var reduceMotion = false;
    try {
      reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    } catch (error) {}

    function setOpen(open) {
      button.setAttribute("aria-expanded", open ? "true" : "false");
      panel.hidden = !open;
      armCycle();
    }

    button.addEventListener("click", function () {
      setOpen(button.getAttribute("aria-expanded") !== "true");
    });

    function workerIndex(id) {
      var workers = payload.workers || [];
      var found = 0;
      workers.forEach(function (worker, item) {
        if (worker && worker.id === id) found = item;
      });
      return found;
    }

    function focusedWorker() {
      var workers = payload.workers || [];
      if (workers.length < 2) return null;
      if (userPin) return workers[workerIndex(userPin)] || null;
      var current = workers[focus] || workers[0];
      return current || null;
    }

    function paintBar() {
      if (!bar) return;
      var show = !!payload.showBar && payload.total > 0;
      bar.hidden = !show;
      bar.className = "work-status-bar is-" + (payload.tone || "gray");
      bar.setAttribute("aria-valuemin", "0");
      bar.setAttribute("aria-valuemax", String(show ? payload.total : 0));
      bar.setAttribute("aria-valuenow", String(show ? payload.done : 0));
      bar.replaceChildren();
      if (!show) return;
      var slots = payload.total > 16 ? 16 : payload.total;
      var filled = Math.round((payload.done / payload.total) * slots);
      if (payload.done > 0 && filled < 1) filled = 1;
      if (filled > slots) filled = slots;
      var slot;
      for (slot = 0; slot < slots; slot += 1) {
        var piece = document.createElement("span");
        piece.className = "work-status-seg" + (slot < filled ? " is-on" : "");
        bar.appendChild(piece);
      }
    }

    function paintWorkers() {
      if (!list) return;
      var workers = payload.workers || [];
      list.hidden = workers.length < 2;
      list.replaceChildren();
      if (workers.length < 2) return;
      var active = focusedWorker();
      workers.forEach(function (worker) {
        var item = document.createElement("li");
        var row = document.createElement("button");
        row.type = "button";
        row.className = "work-status-worker is-" + (worker.tone || "gray");
        if (active && worker.id === active.id) row.setAttribute("aria-current", "true");
        var rowIcon = document.createElement("i");
        rowIcon.setAttribute("aria-hidden", "true");
        setIcon(rowIcon, worker.kind);
        var rowText = document.createElement("span");
        rowText.textContent = worker.title + " · " + worker.step + " " + worker.done + "/" + worker.total;
        row.appendChild(rowIcon);
        row.appendChild(rowText);
        row.addEventListener("click", function () {
          userPin = worker.id;
          focus = workerIndex(worker.id);
          paintWorkers();
          paintFocus();
          armCycle();
        });
        item.appendChild(row);
        list.appendChild(item);
      });
    }

    function paintFocus() {
      var worker = focusedWorker();
      if (!worker || !cells[0] || !cells[1]) return;
      text(cells[0].value, worker.step);
      text(cells[1].value, worker.label);
      cells[1].value.className = "work-status-v " + toneClass(worker.tone);
    }

    function paint(next) {
      payload = next || waitingView();
      var workers = payload.workers || [];
      if (payload.pin && !userPin) focus = workerIndex(payload.pin);
      if (focus >= workers.length) focus = 0;
      button.className = "work-status-toggle is-" + (payload.tone || "gray");
      setIcon(button.querySelector("i"), payload.icon);
      text(button.querySelector(".work-status-count"), payload.button || "대기");
      var spoken = payload.link === "waiting" ? "연동 대기" : ((payload.title || "") + " " + (payload.button || "")).trim();
      button.setAttribute("aria-label", "업무 현황, " + (spoken || "대기"));
      card.className = "work-status-card is-" + (payload.tone || "gray");
      setIcon(mark, payload.icon);
      text(title, payload.title || "연동 대기");
      text(fraction, payload.fraction || "");
      if (fraction) fraction.hidden = !payload.fraction;
      text(note, payload.note || "");
      if (note) note.hidden = !payload.note;
      var rows = Array.isArray(payload.rows) ? payload.rows : [];
      if (grid) grid.hidden = rows.length === 0;
      cells.forEach(function (cell, cellIndex) {
        var row = rows[cellIndex];
        text(cell.label, row ? row.k : "");
        text(cell.value, row ? row.v : "");
        cell.value.className = "work-status-v " + toneClass(row && row.tone);
      });
      paintBar();
      paintWorkers();
      paintFocus();
      armCycle();
    }

    function armCycle() {
      if (cycleTimer) clearInterval(cycleTimer);
      cycleTimer = 0;
      var open = button.getAttribute("aria-expanded") === "true";
      var workers = payload.workers || [];
      if (!open || reduceMotion || !payload.cycle || userPin || workers.length < 2) return;
      if (document.visibilityState === "hidden") return;
      cycleTimer = setInterval(function () {
        var current = workers[focus];
        if (current && (current.tone === "red" || current.tone === "yellow")) return;
        focus = (focus + 1) % workers.length;
        var next = workers[focus];
        if (next && (next.tone === "red" || next.tone === "yellow")) {
          focus = (focus + workers.length - 1) % workers.length;
          return;
        }
        paintWorkers();
        paintFocus();
      }, CYCLE_MS);
    }

    function applyPayload(next) {
      var key = JSON.stringify(next);
      if (key === seen && !failed) return;
      if (key !== seen) userPin = "";
      seen = key;
      failed = false;
      paint(next);
    }

    function applyFailure() {
      if (failed) return;
      failed = true;
      if (!seen || payload.link === "waiting") paint(waitingView());
      else paint(delayedView(payload));
    }

    function load() {
      var ticket = ++gen;
      fetch("work_status.php", {
        cache: "no-store",
        credentials: "same-origin",
        headers: { "Accept": "application/json" }
      }).then(function (response) {
        if (ticket !== gen) return null;
        if (!response.ok) throw new Error("status");
        return response.json();
      }).then(function (body) {
        if (ticket !== gen || !body) return;
        if (!body.ok || body.link === undefined) throw new Error("body");
        applyPayload(body);
      }).catch(function () {
        if (ticket !== gen) return;
        applyFailure();
      });
    }

    function armPoll() {
      if (pollTimer) clearInterval(pollTimer);
      pollTimer = 0;
      if (document.visibilityState === "hidden") return;
      pollTimer = setInterval(load, POLL_MS);
    }

    document.addEventListener("visibilitychange", function () {
      if (document.visibilityState === "hidden") {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = 0;
        if (cycleTimer) clearInterval(cycleTimer);
        cycleTimer = 0;
        return;
      }
      load();
      armPoll();
      armCycle();
    });

    paint(waitingView());
    load();
    armPoll();
  }

  window.BotDashWorkStatus = { start: boot };
})();
