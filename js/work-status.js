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
    apply: "fa-cube",
    other: "fa-briefcase",
    clock: "fa-clock",
    plug: "fa-plug",
    hourglass: "fa-hourglass-half"
  };

  function iconName(name) {
    return ICONS[name] ? name : "other";
  }

  function hexColor(value) {
    if (typeof value !== "string" || !/^#[0-9A-Fa-f]{6}$/.test(value)) return "";
    return value.toUpperCase();
  }

  function wash(hex, alpha) {
    var color = hexColor(hex) || "#8E8E93";
    var n = parseInt(color.slice(1), 16);
    var r = (n >> 16) & 255;
    var g = (n >> 8) & 255;
    var b = n & 255;
    return "rgba(" + r + ", " + g + ", " + b + ", " + alpha + ")";
  }

  function setIcon(node, name, locked) {
    if (!node) return;
    node.className = (locked ? "work-status-mark " : "") + "fa-solid " + ICONS[iconName(name)];
  }

  function text(node, value) {
    if (!node) return;
    var next = value == null ? "" : String(value);
    if (node.textContent !== next) node.textContent = next;
  }

  function emptyDisplay(title, icon) {
    return {
      title: title,
      icon: icon,
      tint: "",
      trailing: "",
      metrics: [],
      progress: null
    };
  }

  function shownDisplay(source) {
    if (!source || typeof source !== "object") return emptyDisplay("연동 대기", "plug");
    var metrics = [];
    var incoming = Array.isArray(source.metrics) ? source.metrics : [];
    var index;
    for (index = 0; index < incoming.length && metrics.length < 6; index += 1) {
      var metric = incoming[index];
      if (!metric || typeof metric !== "object") continue;
      metrics.push({
        label: metric.label == null ? "" : String(metric.label),
        value: metric.value == null ? "" : String(metric.value),
        color: hexColor(metric.color)
      });
    }
    var progress = null;
    var raw = source.progress;
    if (raw && typeof raw.steps === "number" && typeof raw.step === "number") {
      if (raw.steps > 0 && raw.step >= 0 && raw.step <= raw.steps) {
        progress = { steps: raw.steps, step: raw.step };
      }
    }
    var title = source.title == null ? "" : String(source.title);
    return {
      title: title || "연동 대기",
      icon: ICONS[source.icon] ? source.icon : "other",
      tint: hexColor(source.tint),
      trailing: source.trailing == null ? "" : String(source.trailing),
      metrics: metrics,
      progress: progress
    };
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
      display: emptyDisplay("연동 대기", "plug"),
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
    var display = shownDisplay(copy.display);
    display.tint = "#8E8E93";
    display.icon = "clock";
    display.trailing = "지연";
    display.progress = null;
    display.metrics.forEach(function (metric) { metric.color = "#8E8E93"; });
    copy.display = display;
    if (Array.isArray(copy.workers)) {
      copy.workers.forEach(function (worker) {
        if (worker) worker.display = display;
      });
    }
    return copy;
  }

  function boot() {
    var card = document.getElementById("workStatusPanel");
    if (!card || card.dataset.ready === "1") return;
    card.dataset.ready = "1";
    var head = card.querySelector(".work-status-head");
    var mark = card.querySelector(".work-status-mark");
    var title = card.querySelector(".work-status-title");
    var fraction = card.querySelector(".work-status-fraction");
    var note = card.querySelector(".work-status-note");
    var grid = card.querySelector(".work-status-grid");
    var bar = card.querySelector(".work-status-bar");
    var list = card.querySelector(".work-status-workers");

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
      // The explicit Mac mini display is the same primary display sent to the phone.
      if (payload.mirror) return null;
      var current = workers[focus] || workers[0];
      return current || null;
    }

    function currentDisplay() {
      var worker = focusedWorker();
      if (worker && worker.display) return shownDisplay(worker.display);
      return shownDisplay(payload.display);
    }

    function paintBadge(hex) {
      var badge = card.querySelector(".work-status-badge");
      if (!badge) return;
      var color = hexColor(hex) || "#8E8E93";
      badge.style.color = color;
      badge.style.backgroundColor = wash(color, "0.22");
    }

    function paintBar(display) {
      if (!bar) return;
      var progress = display.progress;
      var show = !!(progress && progress.steps > 0);
      var step = show ? progress.step : 0;
      var steps = show ? progress.steps : 0;
      bar.hidden = !show;
      bar.className = "work-status-bar";
      bar.setAttribute("aria-valuemin", "0");
      bar.setAttribute("aria-valuemax", String(steps));
      bar.setAttribute("aria-valuenow", String(step));
      bar.replaceChildren();
      if (!show) return;
      var slots = steps > 20 ? 20 : steps;
      var filled = Math.round((step / steps) * slots);
      if (step > 0 && filled < 1) filled = 1;
      if (filled > slots) filled = slots;
      var on = hexColor(display.tint) || "#8E8E93";
      var off = wash(on, "0.28");
      var slot;
      for (slot = 0; slot < slots; slot += 1) {
        var piece = document.createElement("span");
        piece.className = "work-status-seg" + (slot < filled ? " is-on" : "");
        piece.style.backgroundColor = slot < filled ? on : off;
        bar.appendChild(piece);
      }
    }

    function setFolded(folded) {
      card.classList.toggle("is-collapsed", folded);
      if (head) head.setAttribute("aria-expanded", folded ? "false" : "true");
    }

    if (head) {
      head.addEventListener("click", function () {
        setFolded(!card.classList.contains("is-collapsed"));
      });
    }

    function paintDisplay() {
      var display = currentDisplay();
      var folded = card.classList.contains("is-collapsed");
      card.className = folded ? "work-status-card is-collapsed" : "work-status-card";
      setIcon(mark, display.icon, true);
      paintBadge(display.tint);
      text(title, display.title);
      text(fraction, display.trailing);
      if (fraction) {
        fraction.hidden = !display.trailing;
        fraction.style.color = hexColor(display.tint) || "#8E8E93";
      }
      var spoken = payload.link === "waiting" ? "연동 대기" : (display.title + " " + display.trailing).trim();
      card.setAttribute("aria-label", "업무 현황, " + (spoken || "대기"));
      if (grid) {
        grid.hidden = display.metrics.length === 0;
        grid.replaceChildren();
        var namedSummary = display.metrics.some(function (metric) {
          return metric.label === "작업" || metric.label === "상태";
        });
        display.metrics.forEach(function (metric, index) {
          var item = document.createElement("div");
          var summary = namedSummary ? (metric.label === "작업" || metric.label === "상태") : index < 2;
          item.className = "work-status-cell" + (summary ? " is-summary" : "");
          var label = document.createElement("span");
          label.className = "work-status-k";
          label.textContent = metric.label;
          var value = document.createElement("span");
          value.className = "work-status-v";
          value.style.color = hexColor(metric.color) || "#8E8E93";
          value.textContent = metric.value;
          item.appendChild(label);
          item.appendChild(value);
          grid.appendChild(item);
        });
      }
      paintBar(display);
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
        row.className = "work-status-worker";
        if (worker.display && hexColor(worker.display.tint)) row.style.color = hexColor(worker.display.tint);
        if (active && worker.id === active.id) row.setAttribute("aria-current", "true");
        var rowIcon = document.createElement("i");
        rowIcon.setAttribute("aria-hidden", "true");
        setIcon(rowIcon, worker.kind);
        var rowText = document.createElement("span");
        rowText.textContent = worker.title + " · " + worker.step + " " + worker.done + "/" + worker.total;
        row.appendChild(rowIcon);
        row.appendChild(rowText);
        row.addEventListener("click", function () {
          userPin = userPin === worker.id ? "" : worker.id;
          focus = workerIndex(worker.id);
          paintWorkers();
          paintDisplay();
          armCycle();
        });
        item.appendChild(row);
        list.appendChild(item);
      });
      var current = list.querySelector('[aria-current="true"]');
      var item = current && current.parentElement;
      if (!item) return;
      var top = item.offsetTop;
      var bottom = top + item.offsetHeight;
      if (top < list.scrollTop) list.scrollTop = top;
      else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
    }

    function paint(next) {
      payload = next || waitingView();
      var workers = payload.workers || [];
      if (payload.pin && !userPin) focus = workerIndex(payload.pin);
      if (focus >= workers.length) focus = 0;
      text(note, payload.note || "");
      if (note) note.hidden = payload.link !== "waiting";
      paintWorkers();
      paintDisplay();
      armCycle();
    }

    function armCycle() {
      if (cycleTimer) clearInterval(cycleTimer);
      cycleTimer = 0;
      var workers = payload.workers || [];
      if (reduceMotion || payload.mirror || !payload.cycle || userPin || workers.length < 2) return;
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
        paintDisplay();
      }, CYCLE_MS);
    }

    function applyPayload(next) {
      var key = JSON.stringify(next);
      if (key === seen && !failed) return;
      // A heartbeat updates receivedAt/seq without changing the selected worker.
      // Keep an explicit drilldown only within the same work and while that worker exists.
      if (key !== seen && userPin) {
        var sameWork = next.workId === payload.workId;
        var workers = Array.isArray(next.workers) ? next.workers : [];
        var pinExists = workers.some(function (worker) { return worker && worker.id === userPin; });
        if (!sameWork || workers.length < 2 || !pinExists) userPin = "";
      }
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
        if (window.BotDashRemainingWork) window.BotDashRemainingWork.accept(body.remainingWork);
      }).catch(function () {
        if (ticket !== gen) return;
        applyFailure();
        if (window.BotDashRemainingWork) window.BotDashRemainingWork.accept(null);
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
