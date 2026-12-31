<?php
/**
 * 로그인한 대시보드가 업무 현황을 읽는다.
 * 쓰기는 없다. 맥미니 파일은 bin/work_status_accept.php 가 검사한 뒤 확정 파일로만 바뀐다.
 * 공개 주소에 JSON 원본을 두지 않고, 이 파일도 상태 파일을 만들지 않는다.
 */

const BOTDASH_WORK_STATUS_MAX_BYTES = 32768;
const BOTDASH_WORK_STATUS_MAX_WORKERS = 30;
const BOTDASH_WORK_STATUS_CHECK_SECONDS = 720;
const BOTDASH_WORK_STATUS_LINK_SECONDS = 180;
const BOTDASH_WORK_STATUS_FUTURE_SECONDS = 120;

function botdash_work_status_default_path() {
    return "/var/lib/bot_dash/confirmed/work_status.json";
}

function botdash_work_status_kinds() {
    return array("research", "draft", "photo", "review", "comment", "apply", "other");
}

function botdash_work_status_phases() {
    return array("running", "waiting", "attention", "error", "scheduled", "idle", "done");
}

function botdash_work_status_is_list($value) {
    if (!is_array($value)) return false;
    $index = 0;
    foreach ($value as $key => $unused) {
        if ($key !== $index) return false;
        $index += 1;
    }
    return true;
}

function botdash_work_status_int($value, $min, $max) {
    if (is_bool($value) || is_float($value) || !is_int($value)) return null;
    if ($value < $min || $value > $max) return null;
    return $value;
}

function botdash_work_status_text($value, $maxChars, $allowEmpty) {
    if (!is_string($value)) return null;
    if (preg_match('/[\x00-\x1F\x7F]/', $value)) return null;
    if (strpos($value, "<") !== false || strpos($value, ">") !== false) return null;
    if (stripos($value, "://") !== false || stripos($value, "url(") !== false) return null;
    if (strlen($value) > $maxChars * 4) return null;
    if (function_exists("mb_strlen") && mb_strlen($value, "UTF-8") > $maxChars) return null;
    if (!$allowEmpty && $value === "") return null;
    return $value;
}

function botdash_work_status_clock($value, $allowEmpty) {
    if (!is_string($value)) return null;
    if ($value === "") return $allowEmpty ? "" : null;
    if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value)) return null;
    return $value;
}

function botdash_work_status_moment($value) {
    if (!is_string($value)) return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $value)) return null;
    $parsed = date_create_immutable($value);
    if (!$parsed) return null;
    return $parsed;
}

function botdash_work_status_deny_key($key) {
    $name = strtolower((string) $key);
    $words = array("password", "passwd", "secret", "token", "notify", "device", "phone", "email", "path", "cookie", "authorization", "private", "credential");
    foreach ($words as $word) {
        if ($name === $word || strpos($name, $word) !== false) return true;
    }
    return false;
}

function botdash_work_status_icons() {
    return array("research", "draft", "photo", "review", "comment", "apply", "other", "clock", "plug", "hourglass");
}

function botdash_work_status_hex($value) {
    if (!is_string($value) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) return null;
    return strtoupper($value);
}

function botdash_work_status_read_progress($value) {
    if ($value === null) return array("ok" => true, "progress" => null);
    if (!is_array($value) || botdash_work_status_is_list($value) || $value === array()) return array("ok" => false, "progress" => null);
    $allowed = array("steps" => true, "step" => true);
    foreach ($value as $key => $unused) {
        if (!is_string($key) || !isset($allowed[$key]) || botdash_work_status_deny_key($key)) return array("ok" => false, "progress" => null);
    }
    foreach ($allowed as $key => $unused) {
        if (!array_key_exists($key, $value)) return array("ok" => false, "progress" => null);
    }
    $steps = botdash_work_status_int($value["steps"], 1, 999);
    $step = botdash_work_status_int($value["step"], 0, 999);
    if ($steps === null || $step === null || $step > $steps) return array("ok" => false, "progress" => null);
    return array("ok" => true, "progress" => array("steps" => $steps, "step" => $step));
}

function botdash_work_status_read_metric($row) {
    if (!is_array($row) || botdash_work_status_is_list($row) || $row === array()) return null;
    $allowed = array("label" => true, "value" => true, "color" => true);
    foreach ($row as $key => $unused) {
        if (!is_string($key) || !isset($allowed[$key]) || botdash_work_status_deny_key($key)) return null;
    }
    foreach ($allowed as $key => $unused) {
        if (!array_key_exists($key, $row)) return null;
    }
    $label = botdash_work_status_text($row["label"], 40, false);
    $value = botdash_work_status_text($row["value"], 80, true);
    $color = botdash_work_status_hex(isset($row["color"]) ? $row["color"] : null);
    if ($label === null || $value === null || $color === null) return null;
    return array("label" => $label, "value" => $value, "color" => $color);
}

// Notify와 웹이 같이 그리는 표시. 없는 경우는 null이고, 있으면 받은 문구와 색을 유지한다.
function botdash_work_status_read_display($value) {
    if (!is_array($value) || botdash_work_status_is_list($value) || $value === array()) return null;
    $allowed = array("title" => true, "icon" => true, "tint" => true, "trailing" => true, "metrics" => true, "progress" => true);
    foreach ($value as $key => $unused) {
        if (!is_string($key) || !isset($allowed[$key]) || botdash_work_status_deny_key($key)) return null;
    }
    foreach ($allowed as $key => $unused) {
        if (!array_key_exists($key, $value)) return null;
    }
    $title = botdash_work_status_text($value["title"], 80, false);
    $trailing = botdash_work_status_text($value["trailing"], 24, true);
    $tint = botdash_work_status_hex($value["tint"]);
    if ($title === null || $trailing === null || $tint === null) return null;
    if (!in_array($value["icon"], botdash_work_status_icons(), true)) return null;
    if (!botdash_work_status_is_list($value["metrics"]) || count($value["metrics"]) > 6) return null;
    $metrics = array();
    foreach ($value["metrics"] as $metric) {
        $parsed = botdash_work_status_read_metric($metric);
        if ($parsed === null) return null;
        $metrics[] = $parsed;
    }
    $progress = botdash_work_status_read_progress($value["progress"]);
    if (!$progress["ok"]) return null;
    return array(
        "title" => $title,
        "icon" => $value["icon"],
        "tint" => $tint,
        "trailing" => $trailing,
        "metrics" => $metrics,
        "progress" => $progress["progress"]
    );
}

function botdash_work_status_worker($row) {
    if (!is_array($row) || botdash_work_status_is_list($row) || $row === array()) return null;
    $required = array("id" => true, "title" => true, "step" => true, "kind" => true, "phase" => true, "done" => true, "total" => true);
    foreach ($row as $key => $unused) {
        if (!is_string($key) || (!isset($required[$key]) && $key !== "display") || botdash_work_status_deny_key($key)) return null;
    }
    foreach ($required as $key => $unused) {
        if (!array_key_exists($key, $row)) return null;
    }
    $id = botdash_work_status_text($row["id"], 32, false);
    if ($id === null || !preg_match('/^[A-Za-z0-9_-]+$/', $id)) return null;
    $title = botdash_work_status_text($row["title"], 80, false);
    $step = botdash_work_status_text($row["step"], 80, true);
    if ($title === null || $step === null) return null;
    if (!in_array($row["kind"], botdash_work_status_kinds(), true)) return null;
    if (!in_array($row["phase"], botdash_work_status_phases(), true)) return null;
    $done = botdash_work_status_int($row["done"], 0, 999);
    $total = botdash_work_status_int($row["total"], 0, 999);
    if ($done === null || $total === null || $done > $total) return null;
    $display = null;
    if (array_key_exists("display", $row) && $row["display"] !== null) {
        $display = botdash_work_status_read_display($row["display"]);
        if ($display === null) return null;
    }
    return array(
        "id" => $id,
        "title" => $title,
        "step" => $step,
        "kind" => $row["kind"],
        "phase" => $row["phase"],
        "done" => $done,
        "total" => $total,
        "display" => $display
    );
}

// Optional overview: strict data only, within the existing 32KiB envelope.
function botdash_work_status_overview_fields($value, $keys) {
    if (!is_array($value) || botdash_work_status_is_list($value) || count($value) !== count($keys)) return false;
    foreach ($keys as $key) if (!array_key_exists($key, $value)) return false;
    return true;
}
function botdash_work_status_overview_key($value) {
    return is_string($value) && strlen($value) <= 100 && preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]*$/D', $value);
}
function botdash_work_status_read_overview($value) {
    $categories = array("selection", "campaign", "review", "publish", "comments", "revision");
    $statuses = array("running", "planned", "waiting", "answer_blocked", "answer_parallel", "error", "held", "unknown", "completed");
    if (!botdash_work_status_overview_fields($value, array("version", "scope", "revision", "currentCategory", "queue", "coverage", "tasks"))) return null;
    if ($value["version"] !== 1 || !botdash_work_status_overview_key($value["scope"]) || botdash_work_status_int($value["revision"], 1, 2147483647) === null) return null;
    $current = $value["currentCategory"];
    if ($current !== "" && !in_array($current, $categories, true)) return null;
    $queue = $value["queue"];
    if (!botdash_work_status_is_list($queue) || count($queue) !== count($categories)) return null;
    foreach ($categories as $category) if (!in_array($category, $queue, true)) return null;
    if (!botdash_work_status_overview_fields($value["coverage"], $categories)) return null;
    $coverage = array();
    foreach ($categories as $category) {
        $state = $value["coverage"][$category];
        if (!in_array($state, array("known", "partial", "unknown"), true)) return null;
        $coverage[$category] = $state;
    }
    if (!botdash_work_status_is_list($value["tasks"]) || count($value["tasks"]) > 120) return null;
    $tasks = array();
    $currentActive = $current === "";
    foreach ($value["tasks"] as $task) {
        if (!botdash_work_status_overview_fields($task, array("id", "category", "status", "title", "character", "platform", "kind"))) return null;
        if (!botdash_work_status_overview_key($task["id"]) || !in_array($task["category"], $categories, true) || !in_array($task["status"], $statuses, true)) return null;
        if ($coverage[$task["category"]] === "unknown") return null;
        $title = botdash_work_status_text($task["title"], 140, false);
        $character = botdash_work_status_text($task["character"], 40, false);
        $platform = botdash_work_status_text($task["platform"], 60, false);
        $kind = botdash_work_status_text($task["kind"], 40, false);
        if ($title === null || $character === null || $platform === null || $kind === null) return null;
        $normalized = array("id" => $task["id"], "category" => $task["category"], "status" => $task["status"], "title" => $title, "character" => $character, "platform" => $platform, "kind" => $kind);
        if (isset($tasks[$task["id"]]) && $tasks[$task["id"]] !== $normalized) return null;
        $tasks[$task["id"]] = $normalized;
        if ($task["category"] === $current && in_array($task["status"], array("running", "waiting"), true)) $currentActive = true;
    }
    if (!$currentActive) return null;
    ksort($tasks, SORT_STRING);
    return array("version" => 1, "scope" => $value["scope"], "revision" => $value["revision"], "currentCategory" => $current, "queue" => $queue, "coverage" => $coverage, "tasks" => array_values($tasks));
}

// The sender keeps a stable queue scope. Completed IDs cannot silently reopen;
// a known work item cannot disappear unless its explicit result is retained.
function botdash_work_status_overview_transition($previous, $next) {
    if ($previous === null || $next === null || $previous["scope"] !== $next["scope"]) return true;
    if ($next["revision"] < $previous["revision"]) return false;
    if ($next["revision"] === $previous["revision"]) return $previous === $next;
    $now = array();
    foreach ($next["tasks"] as $task) $now[$task["id"]] = $task;
    foreach ($previous["tasks"] as $old) {
        $id = $old["id"];
        if (!isset($now[$id])) {
            if ($old["status"] === "completed" || $next["coverage"][$old["category"]] === "known") return false;
        } elseif ($now[$id]["category"] !== $old["category"] || ($old["status"] === "completed" && $now[$id]["status"] !== "completed")) return false;
    }
    return true;
}

function botdash_work_status_normalize($data, $now) {
    if (!is_array($data) || $data === array() || botdash_work_status_is_list($data)) return array(null, "schema");
    $required = array(
        "version" => true, "seq" => true, "heartbeat" => true, "workId" => true,
        "title" => true, "step" => true, "kind" => true, "phase" => true,
        "done" => true, "total" => true, "env" => true, "owner" => true,
        "checkedAt" => true, "startAt" => true, "nextTitle" => true, "nextAt" => true,
        "dayIndex" => true, "dayTotal" => true, "awaiting" => true, "workers" => true
    );
    foreach ($data as $key => $unused) {
        if (!is_string($key) || (!isset($required[$key]) && $key !== "display" && $key !== "remainingWork") || botdash_work_status_deny_key($key)) return array(null, "schema");
    }
    foreach ($required as $key => $unused) {
        if (!array_key_exists($key, $data)) return array(null, "schema");
    }
    if ($data["version"] !== 1 || !is_bool($data["heartbeat"])) return array(null, "schema");
    $seq = botdash_work_status_int($data["seq"], 1, 2147483647);
    $workId = botdash_work_status_text($data["workId"], 64, false);
    if ($seq === null || $workId === null || !preg_match('/^[A-Za-z0-9_-]+$/', $workId)) return array(null, "schema");
    $title = botdash_work_status_text($data["title"], 80, false);
    $step = botdash_work_status_text($data["step"], 80, true);
    $env = botdash_work_status_text($data["env"], 40, true);
    $owner = botdash_work_status_text($data["owner"], 40, true);
    $nextTitle = botdash_work_status_text($data["nextTitle"], 80, true);
    if ($title === null || $step === null || $env === null || $owner === null || $nextTitle === null) return array(null, "schema");
    if (!in_array($data["kind"], botdash_work_status_kinds(), true)) return array(null, "schema");
    if (!in_array($data["phase"], botdash_work_status_phases(), true)) return array(null, "schema");
    if ($step === "" && $data["phase"] !== "done" && $data["phase"] !== "scheduled" && $data["phase"] !== "idle") return array(null, "schema");
    $done = botdash_work_status_int($data["done"], 0, 999);
    $total = botdash_work_status_int($data["total"], 0, 999);
    $dayIndex = botdash_work_status_int($data["dayIndex"], 0, 99);
    $dayTotal = botdash_work_status_int($data["dayTotal"], 0, 99);
    $awaiting = botdash_work_status_int($data["awaiting"], 0, 99);
    if ($done === null || $total === null || $done > $total) return array(null, "schema");
    if ($dayIndex === null || $dayTotal === null || $awaiting === null) return array(null, "schema");
    if ($dayTotal === 0 && $dayIndex !== 0) return array(null, "schema");
    if ($dayTotal > 0 && ($dayIndex < 1 || $dayIndex > $dayTotal)) return array(null, "schema");
    $startAt = botdash_work_status_clock($data["startAt"], true);
    $nextAt = botdash_work_status_clock($data["nextAt"], true);
    if ($startAt === null || $nextAt === null) return array(null, "schema");
    $checked = botdash_work_status_moment($data["checkedAt"]);
    if (!$checked) return array(null, "time");
    $skew = $checked->getTimestamp() - $now->getTimestamp();
    if ($skew > BOTDASH_WORK_STATUS_FUTURE_SECONDS) return array(null, "time");
    if (!botdash_work_status_is_list($data["workers"]) || count($data["workers"]) > BOTDASH_WORK_STATUS_MAX_WORKERS) return array(null, "schema");
    $workers = array();
    $seen = array();
    foreach ($data["workers"] as $row) {
        $worker = botdash_work_status_worker($row);
        if ($worker === null || isset($seen[$worker["id"]])) return array(null, "schema");
        $seen[$worker["id"]] = true;
        $workers[] = $worker;
    }
    $display = null;
    if (array_key_exists("display", $data) && $data["display"] !== null) {
        $display = botdash_work_status_read_display($data["display"]);
        if ($display === null) return array(null, "schema");
    }
    $overview = null;
    if (array_key_exists("remainingWork", $data) && $data["remainingWork"] !== null) {
        $overview = botdash_work_status_read_overview($data["remainingWork"]);
        if ($overview === null) return array(null, "schema");
    }
    return array(array(
        "version" => 1,
        "seq" => $seq,
        "heartbeat" => $data["heartbeat"],
        "workId" => $workId,
        "title" => $title,
        "step" => $step,
        "kind" => $data["kind"],
        "phase" => $data["phase"],
        "done" => $done,
        "total" => $total,
        "env" => $env,
        "owner" => $owner,
        "checkedAt" => $data["checkedAt"],
        "startAt" => $startAt,
        "nextTitle" => $nextTitle,
        "nextAt" => $nextAt,
        "dayIndex" => $dayIndex,
        "dayTotal" => $dayTotal,
        "awaiting" => $awaiting,
        "workers" => $workers,
        "display" => $display,
        "remainingWork" => $overview
    ), "");
}

function botdash_work_status_stored($fields, $receivedAt) {
    return array(
        "version" => 1,
        "seq" => $fields["seq"],
        "workId" => $fields["workId"],
        "title" => $fields["title"],
        "step" => $fields["step"],
        "kind" => $fields["kind"],
        "phase" => $fields["phase"],
        "done" => $fields["done"],
        "total" => $fields["total"],
        "env" => $fields["env"],
        "owner" => $fields["owner"],
        "checkedAt" => $fields["checkedAt"],
        "startAt" => $fields["startAt"],
        "nextTitle" => $fields["nextTitle"],
        "nextAt" => $fields["nextAt"],
        "dayIndex" => $fields["dayIndex"],
        "dayTotal" => $fields["dayTotal"],
        "awaiting" => $fields["awaiting"],
        "workers" => $fields["workers"],
        "display" => $fields["display"],
        "remainingWork" => $fields["remainingWork"],
        "receivedAt" => $receivedAt
    );
}

function botdash_work_status_fingerprint($record) {
    $copy = $record;
    unset($copy["seq"], $copy["receivedAt"], $copy["heartbeat"]);
    $body = json_encode($copy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($body) ? $body : "";
}

function botdash_work_status_inside($root, $file) {
    if (!is_string($root) || !is_string($file) || $root === "" || $file === "") return "";
    if (is_link($root) || is_link($file)) return "";
    $rootReal = realpath($root);
    $fileReal = realpath($file);
    if ($rootReal === false || $fileReal === false) return "";
    if (!is_dir($rootReal) || !is_file($fileReal)) return "";
    $prefix = rtrim($rootReal, "/") . "/";
    if (strpos($fileReal, $prefix) !== 0) return "";
    if (basename($fileReal) !== "work_status.json") return "";
    return $fileReal;
}

function botdash_work_status_confirmed_target($path, $inboxReal) {
    if (!is_string($path) || basename($path) !== "work_status.json") return "";
    $parent = dirname($path);
    if ($parent === "" || is_link($parent)) return "";
    $parentReal = realpath($parent);
    if ($parentReal === false || !is_dir($parentReal)) return "";
    $target = rtrim($parentReal, "/") . "/work_status.json";
    if (is_link($target)) return "";
    $inboxPrefix = rtrim($inboxReal, "/") . "/";
    if (strpos($target, $inboxPrefix) === 0 || strpos($parentReal, $inboxPrefix) === 0) return "";
    if ($target === $inboxReal) return "";
    return $target;
}

function botdash_work_status_read_json($path) {
    if (is_link($path) || !is_file($path)) return null;
    $size = filesize($path);
    if ($size === false || $size < 2 || $size > BOTDASH_WORK_STATUS_MAX_BYTES) return null;
    $raw = file_get_contents($path);
    if (!is_string($raw) || strlen($raw) !== $size) return null;
    $data = json_decode($raw, true, 8);
    if (!is_array($data)) return null;
    return $data;
}

function botdash_work_status_load_stored($path) {
    $data = botdash_work_status_read_json($path);
    if (!is_array($data) || botdash_work_status_is_list($data)) return null;
    if (!isset($data["receivedAt"]) || !is_string($data["receivedAt"])) return null;
    $received = botdash_work_status_moment($data["receivedAt"]);
    if (!$received) return null;
    $incoming = $data;
    $incoming["heartbeat"] = false;
    unset($incoming["receivedAt"]);
    list($fields, $error) = botdash_work_status_normalize($incoming, $received);
    if ($fields === null) return null;
    if ($fields["checkedAt"] !== $data["checkedAt"]) return null;
    return botdash_work_status_stored($fields, $data["receivedAt"]);
}

function botdash_work_status_owner_ok($path, $expectUid, $expectUser) {
    clearstatcache(true, $path);
    $uid = fileowner($path);
    if ($uid === false) return false;
    $uid = (int) $uid;
    if ($expectUid !== null && $uid !== (int) $expectUid) return false;
    if ($expectUser !== null) {
        if (!function_exists("posix_getpwnam")) return false;
        $info = posix_getpwnam($expectUser);
        if (!is_array($info) || !isset($info["uid"]) || (int) $info["uid"] !== $uid) return false;
    }
    return true;
}

function botdash_work_status_write_atomic($path, $body) {
    $dir = dirname($path);
    $tmp = $dir . "/.work_status." . getmypid() . "." . bin2hex(random_bytes(4)) . ".tmp";
    $fp = @fopen($tmp, "wb");
    if (!$fp) return false;
    $written = fwrite($fp, $body);
    $flushed = fflush($fp);
    if ($flushed && function_exists("fsync")) fsync($fp);
    fclose($fp);
    if ($written !== strlen($body) || !$flushed) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, 0440);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    @chmod($path, 0440);
    return true;
}

function botdash_work_status_accept($incoming, $inboxRoot, $confirmed, $expectUid, $expectUser, $now) {
    if ($expectUid === null && ($expectUser === null || $expectUser === "")) return array("ok" => false, "error" => "owner");
    if (is_string($incoming) && is_link($incoming)) return array("ok" => false, "error" => "link");
    $inboxReal = realpath($inboxRoot);
    if ($inboxReal === false || is_link($inboxRoot)) return array("ok" => false, "error" => "path");
    $file = botdash_work_status_inside($inboxRoot, $incoming);
    if ($file === "") return array("ok" => false, "error" => "path");
    $target = botdash_work_status_confirmed_target($confirmed, $inboxReal);
    if ($target === "" || $target === $file) return array("ok" => false, "error" => "path");
    if (!botdash_work_status_owner_ok($file, $expectUid, $expectUser)) return array("ok" => false, "error" => "owner");
    $size = filesize($file);
    if ($size === false || $size < 2 || $size > BOTDASH_WORK_STATUS_MAX_BYTES) return array("ok" => false, "error" => "size");
    $data = botdash_work_status_read_json($file);
    if (!is_array($data)) return array("ok" => false, "error" => "schema");
    list($fields, $error) = botdash_work_status_normalize($data, $now);
    if ($fields === null) return array("ok" => false, "error" => $error === "" ? "schema" : $error);
    $previous = is_file($target) && !is_link($target) ? botdash_work_status_load_stored($target) : null;
    if ($previous !== null && !botdash_work_status_overview_transition($previous["remainingWork"], $fields["remainingWork"])) return array("ok" => false, "error" => "overview");
    $receivedAt = $now->setTimezone(new DateTimeZone("Asia/Seoul"))->format("Y-m-d\TH:i:sP");
    if (!empty($fields["heartbeat"])) {
        if ($previous === null) return array("ok" => false, "error" => "heartbeat");
        if ($fields["seq"] <= $previous["seq"]) return array("ok" => false, "error" => "old");
        if (botdash_work_status_fingerprint($fields) !== botdash_work_status_fingerprint($previous)) {
            return array("ok" => false, "error" => "heartbeat");
        }
        $next = $previous;
        $next["seq"] = $fields["seq"];
        $next["receivedAt"] = $receivedAt;
    } else {
        if ($previous !== null && $fields["seq"] <= $previous["seq"]) return array("ok" => false, "error" => "old");
        $next = botdash_work_status_stored($fields, $receivedAt);
    }
    $body = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body)) return array("ok" => false, "error" => "schema");
    $body .= "\n";
    // A valid input can grow during normalization; never replace the confirmed
    // record with a file the reader's unchanged size limit would reject.
    if (strlen($body) > BOTDASH_WORK_STATUS_MAX_BYTES) return array("ok" => false, "error" => "size");
    if (!botdash_work_status_write_atomic($target, $body)) return array("ok" => false, "error" => "io");
    if (is_file($file) && !is_link($file)) @unlink($file);
    return array("ok" => true, "error" => "");
}

function botdash_work_status_blank() {
    return array(
        "ok" => true,
        "link" => "waiting",
        "tone" => "gray",
        "icon" => "plug",
        "button" => "대기",
        "title" => "연동 대기",
        "fraction" => "",
        "note" => "맥미니에서 상태 파일이 도착하면 여기에 표시됩니다.",
        "rows" => array(),
        "display" => array(
            "title" => "연동 대기",
            "icon" => "plug",
            "tint" => "#8E8E93",
            "trailing" => "",
            "metrics" => array(),
            "progress" => null
        ),
        "done" => 0,
        "total" => 0,
        "showBar" => false,
        "workers" => array(),
        "pin" => "",
        "cycle" => false,
        "checkedAt" => "",
        "receivedAt" => "",
        "seq" => 0,
        "version" => 0,
        "workId" => ""
    );
}

function botdash_work_status_phase_label($phase, $awaiting) {
    if ($phase === "error") return "오류";
    if ($awaiting > 0 || $phase === "attention") return "답변 대기";
    if ($phase === "running") return "작업 중";
    if ($phase === "waiting") return "대기";
    if ($phase === "scheduled") return "예정";
    if ($phase === "idle") return "유휴";
    if ($phase === "done") return "마감";
    return "대기";
}

function botdash_work_status_phase_tone($phase, $awaiting) {
    if ($phase === "error") return "red";
    if ($awaiting > 0 || $phase === "attention") return "yellow";
    if ($phase === "running" || $phase === "waiting") return "green";
    return "gray";
}

function botdash_work_status_clock_reached($clock, $now) {
    if (!is_string($clock) || !preg_match('/^(\d{2}):(\d{2})$/', $clock, $matched)) return false;
    $seoul = $now->setTimezone(new DateTimeZone("Asia/Seoul"));
    $minutes = ((int) $seoul->format("H")) * 60 + (int) $seoul->format("i");
    $target = ((int) $matched[1]) * 60 + (int) $matched[2];
    return $minutes >= $target;
}

function botdash_work_status_hhmm($moment) {
    return $moment->setTimezone(new DateTimeZone("Asia/Seoul"))->format("H:i");
}

function botdash_work_status_show($text) {
    return $text === "" ? "없음" : $text;
}

function botdash_work_status_next_label($title, $index, $total) {
    if ($title === "" && $total === 0) return "없음";
    $label = $title === "" ? "다음 업무" : $title;
    if ($total > 0) $label .= "(" . $index . "/" . $total . ")";
    return $label;
}

function botdash_work_status_count_value($name, $index, $total) {
    if ($name === "" && $total === 0) return "없음";
    $value = $name === "" ? "다음 업무" : $name;
    if ($total > 0) $value .= " (" . $index . "/" . $total . ")";
    return $value;
}

function botdash_work_status_next_cell($stored, $phase) {
    $reserved = $phase === "scheduled" || $phase === "idle" || $phase === "done";
    if (!$reserved) {
        return array(
            "다음 작업",
            botdash_work_status_next_label($stored["nextTitle"], $stored["dayIndex"], $stored["dayTotal"])
        );
    }
    $clock = $phase === "done" ? $stored["nextAt"] : ($stored["startAt"] !== "" ? $stored["startAt"] : $stored["nextAt"]);
    $name = $phase === "done" && $stored["nextTitle"] !== "" ? $stored["nextTitle"] : $stored["title"];
    $label = $clock !== "" ? ("다음 " . $clock) : "다음 작업";
    return array($label, botdash_work_status_count_value($name, $stored["dayIndex"], $stored["dayTotal"]));
}

function botdash_work_status_tint_for($tone, $othersRunning) {
    if ($tone === "red") return "#FF453A";
    if ($tone === "yellow") return $othersRunning ? "#FFD60A" : "#FF9F0A";
    if ($tone === "green") return "#30D158";
    return "#8E8E93";
}

function botdash_work_status_others_running($workers, $exceptId) {
    foreach ($workers as $worker) {
        if (!is_array($worker)) continue;
        if ($exceptId !== "" && isset($worker["id"]) && $worker["id"] === $exceptId) continue;
        $phase = isset($worker["phase"]) ? $worker["phase"] : "";
        if ($phase === "running" || $phase === "waiting") return true;
    }
    return false;
}

function botdash_work_status_derive_display($title, $icon, $trailing, $tone, $othersRunning, $step, $status, $env, $owner, $checked, $nextLabel, $nextValue, $done, $total, $showBar) {
    $tint = botdash_work_status_tint_for($tone, $othersRunning);
    $quiet = ($tone === "red" || $tone === "yellow") ? $tint : "#8E8E93";
    $progress = null;
    if ($showBar && $total >= 2 && $total <= 20) $progress = array("steps" => $total, "step" => $done);
    return array(
        "title" => $title,
        "icon" => $icon,
        "tint" => $tint,
        "trailing" => $trailing,
        "metrics" => array(
            array("label" => "작업", "value" => $step, "color" => $tint),
            array("label" => "상태", "value" => $status, "color" => $tint),
            array("label" => "실행 환경", "value" => $env, "color" => $quiet),
            array("label" => "담당", "value" => $owner, "color" => $quiet),
            array("label" => "상태 확인", "value" => $checked, "color" => $quiet),
            array("label" => $nextLabel, "value" => $nextValue, "color" => $quiet)
        ),
        "progress" => $progress
    );
}

function botdash_work_status_focus_display($storedWorker, $parentDisplay, $stored, $checkedText, $link, $publicWorker, $workers) {
    if ($link !== "live") return $parentDisplay;
    if (isset($storedWorker["display"]) && is_array($storedWorker["display"])) return $storedWorker["display"];
    $tone = $publicWorker["tone"];
    $showBar = $publicWorker["total"] > 0 && in_array($publicWorker["phase"], array("running", "waiting", "attention", "error"), true);
    $trailing = $showBar ? ($publicWorker["done"] . "/" . $publicWorker["total"]) : "";
    if ($trailing === "") {
        if ($publicWorker["phase"] === "scheduled") $trailing = "예정";
        else if ($publicWorker["phase"] === "idle") $trailing = "유휴";
        else if ($publicWorker["phase"] === "done") $trailing = "마감";
    }
    $icon = $publicWorker["kind"];
    if ($publicWorker["phase"] === "scheduled" || $publicWorker["phase"] === "idle" || $publicWorker["phase"] === "done") $icon = "clock";
    list($nextLabel, $nextValue) = botdash_work_status_next_cell($stored, $stored["phase"]);
    $except = isset($publicWorker["id"]) ? $publicWorker["id"] : "";
    return botdash_work_status_derive_display(
        $publicWorker["title"],
        $icon,
        $trailing,
        $tone,
        botdash_work_status_others_running($workers, $except),
        $publicWorker["step"],
        $publicWorker["label"],
        botdash_work_status_show($stored["env"]),
        botdash_work_status_show($stored["owner"]),
        $checkedText,
        $nextLabel,
        $nextValue,
        $publicWorker["done"],
        $publicWorker["total"],
        $showBar
    );
}

function botdash_work_status_public_workers($workers) {
    $out = array();
    foreach ($workers as $worker) {
        $out[] = array(
            "id" => $worker["id"],
            "title" => $worker["title"],
            "step" => $worker["step"] === "" ? "없음" : $worker["step"],
            "kind" => $worker["kind"],
            "phase" => $worker["phase"],
            "label" => botdash_work_status_phase_label($worker["phase"], 0),
            "tone" => botdash_work_status_phase_tone($worker["phase"], 0),
            "done" => $worker["done"],
            "total" => $worker["total"]
        );
    }
    return $out;
}

function botdash_work_status_pin($workers) {
    $attention = "";
    foreach ($workers as $worker) {
        if ($worker["phase"] === "error") return $worker["id"];
        if ($attention === "" && ($worker["phase"] === "attention")) $attention = $worker["id"];
    }
    if ($attention !== "") return $attention;
    return isset($workers[0]["id"]) ? $workers[0]["id"] : "";
}

function botdash_work_status_public($path, $now) {
    $blank = botdash_work_status_blank();
    if (!is_string($path) || $path === "" || is_link($path) || !is_file($path)) return $blank;
    $stored = botdash_work_status_load_stored($path);
    if ($stored === null) return $blank;
    $checked = botdash_work_status_moment($stored["checkedAt"]);
    $received = botdash_work_status_moment($stored["receivedAt"]);
    if (!$checked || !$received) return $blank;
    if ($checked->getTimestamp() - $now->getTimestamp() > BOTDASH_WORK_STATUS_FUTURE_SECONDS) return $blank;
    $checkLate = ($now->getTimestamp() - $checked->getTimestamp()) >= BOTDASH_WORK_STATUS_CHECK_SECONDS;
    $linkLate = ($now->getTimestamp() - $received->getTimestamp()) >= BOTDASH_WORK_STATUS_LINK_SECONDS;
    $delayed = $checkLate || $linkLate;
    $phase = $stored["phase"];
    $awaiting = $stored["awaiting"];
    $startClock = $phase === "done" ? $stored["nextAt"] : $stored["startAt"];
    $starting = !$delayed && ($phase === "scheduled" || $phase === "done") && botdash_work_status_clock_reached($startClock, $now);
    $workers = botdash_work_status_public_workers($stored["workers"]);
    $tone = botdash_work_status_phase_tone($phase, $awaiting);
    $label = botdash_work_status_phase_label($phase, $awaiting);
    foreach ($workers as $worker) {
        if ($worker["tone"] === "red") {
            $tone = "red";
            $label = "오류";
            break;
        }
        if ($worker["tone"] === "yellow" && $tone !== "red") {
            $tone = "yellow";
            $label = "답변 대기";
        }
    }
    $icon = $stored["kind"];
    $button = $stored["done"] . "/" . $stored["total"];
    $showFraction = $stored["total"] > 0 && ($phase === "running" || $phase === "waiting" || $phase === "attention" || $phase === "error");
    $title = $stored["title"];
    $step = botdash_work_status_show($stored["step"]);
    if ($phase === "scheduled" || $phase === "idle" || $phase === "done") {
        $showFraction = false;
        $clock = $phase === "done" ? $stored["nextAt"] : ($stored["startAt"] !== "" ? $stored["startAt"] : $stored["nextAt"]);
        $button = $clock !== "" ? $clock : ($phase === "idle" ? "유휴" : ($phase === "done" ? "마감" : "예정"));
        $icon = "clock";
    }
    if ($phase === "done" && $stored["nextTitle"] !== "") {
        $title = $stored["nextTitle"];
        $step = $stored["nextAt"] !== "" ? ($stored["nextAt"] . " 시작") : "시작 전";
        $label = "예정";
        $tone = "gray";
        $icon = "clock";
    }
    if ($starting) {
        $label = "시작 확인 중";
        $tone = "gray";
        $icon = "hourglass";
        $button = $startClock !== "" ? $startClock : "확인";
        $showFraction = false;
    }
    if ($delayed) {
        $label = "상태 확인 지연";
        $tone = "gray";
        $icon = "clock";
        $button = "지연";
    }
    $problem = $tone === "red" || $tone === "yellow";
    $quiet = $problem ? $tone : "quiet";
    $statusTone = $tone === "green" || $tone === "yellow" || $tone === "red" || $tone === "gray" ? $tone : "quiet";
    $rows = array(
        array("k" => "작업", "v" => $step, "tone" => ""),
        array("k" => "상태", "v" => $label, "tone" => $statusTone),
        array("k" => "실행 환경", "v" => botdash_work_status_show($stored["env"]), "tone" => $quiet),
        array("k" => "담당", "v" => botdash_work_status_show($stored["owner"]), "tone" => $quiet),
        array("k" => "상태 확인", "v" => botdash_work_status_hhmm($checked), "tone" => $quiet),
        array("k" => "다음 작업", "v" => botdash_work_status_next_label($stored["nextTitle"], $stored["dayIndex"], $stored["dayTotal"]), "tone" => "")
    );
    $pin = botdash_work_status_pin($stored["workers"]);
    $blocked = $delayed || $starting || $problem || $awaiting > 0;
    foreach ($workers as $worker) {
        if ($worker["tone"] === "red" || $worker["tone"] === "yellow") $blocked = true;
    }
    $link = "live";
    if ($delayed) $link = "delayed";
    else if ($starting) $link = "starting";
    $checkedText = botdash_work_status_hhmm($checked);
    $fractionText = $showFraction ? ($stored["done"] . "/" . $stored["total"]) : $button;
    list($nextLabel, $nextValue) = botdash_work_status_next_cell($stored, $phase);
    $sent = !$delayed && !$starting && isset($stored["display"]) && is_array($stored["display"]);
    if ($sent) {
        $display = $stored["display"];
    } else {
        $display = botdash_work_status_derive_display(
            $title,
            $icon,
            $fractionText,
            $tone,
            botdash_work_status_others_running($workers, ""),
            $step,
            $label,
            botdash_work_status_show($stored["env"]),
            botdash_work_status_show($stored["owner"]),
            $checkedText,
            $nextLabel,
            $nextValue,
            $showFraction ? $stored["done"] : 0,
            $showFraction ? $stored["total"] : 0,
            $showFraction && $stored["total"] > 0
        );
    }
    foreach ($workers as $index => $worker) {
        $source = isset($stored["workers"][$index]) ? $stored["workers"][$index] : array();
        $workers[$index]["display"] = botdash_work_status_focus_display($source, $display, $stored, $checkedText, $link, $worker, $workers);
    }
    return array(
        "ok" => true,
        "link" => $link,
        "tone" => $tone,
        "icon" => $icon,
        "button" => $button,
        "title" => $title,
        "fraction" => $showFraction ? ($stored["done"] . "/" . $stored["total"]) : "",
        "note" => "",
        "rows" => $rows,
        "display" => $display,
        "mirror" => $sent,
        "remainingWork" => $delayed ? null : $stored["remainingWork"],
        "done" => $showFraction ? $stored["done"] : 0,
        "total" => $showFraction ? $stored["total"] : 0,
        "showBar" => $showFraction && $stored["total"] > 0,
        "workers" => $workers,
        "pin" => count($workers) >= 2 ? $pin : "",
        "cycle" => count($workers) >= 2 && !$blocked && !$sent,
        "checkedAt" => $stored["checkedAt"],
        "receivedAt" => $stored["receivedAt"],
        "seq" => $stored["seq"],
        "version" => 1,
        "workId" => $stored["workId"]
    );
}

if (defined("BOTDASH_WORK_STATUS_LIBRARY")) return;

require_once __DIR__ . "/auth.php";

ini_set("display_errors", "0");
header("X-Robots-Tag: noindex, nofollow, noarchive, nosnippet");
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");
header("Content-Type: application/json; charset=utf-8");

if (!botdash_logged_in()) {
    http_response_code(401);
    echo '{"ok":false}';
    exit;
}
if (!isset($_SERVER["REQUEST_METHOD"]) || $_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo '{"ok":false}';
    exit;
}

$path = getenv("BOTDASH_WORK_STATUS_FILE");
if (!is_string($path) || $path === "") $path = botdash_work_status_default_path();
$now = new DateTimeImmutable("now", new DateTimeZone("Asia/Seoul"));
echo json_encode(botdash_work_status_public($path, $now), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
