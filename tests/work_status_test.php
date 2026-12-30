<?php
/**
 * 업무 현황은 로그인 없이 열리지 않고, 잘못된 파일은 확정 상태를 바꾸지 않는다.
 */
define("BOTDASH_WORK_STATUS_LIBRARY", true);
require dirname(__DIR__) . "/work_status.php";

$failed = 0;
$root = sys_get_temp_dir() . "/botdash-work-" . getmypid();
mkdir($root, 0700, true);
$inbox = $root . "/incoming";
$confirmedDir = $root . "/confirmed";
mkdir($inbox, 0700, true);
mkdir($confirmedDir, 0700, true);
$confirmed = $confirmedDir . "/work_status.json";
$uid = function_exists("posix_geteuid") ? posix_geteuid() : getmyuid();

function expect($label, $actual, $expected) {
    global $failed;
    if ($actual !== $expected) {
        fwrite(STDERR, $label . "\n");
        fwrite(STDERR, "  actual: " . var_export($actual, true) . "\n");
        fwrite(STDERR, "  expected: " . var_export($expected, true) . "\n");
        $failed += 1;
    }
}

function stamp($moment) {
    return $moment->setTimezone(new DateTimeZone("Asia/Seoul"))->format("Y-m-d\TH:i:sP");
}

function payload($moment, $overrides) {
    $row = array(
        "version" => 1,
        "seq" => 1,
        "heartbeat" => false,
        "workId" => "draft-morning",
        "title" => "원고 수정",
        "step" => "네이버 공개·색인",
        "kind" => "draft",
        "phase" => "running",
        "done" => 9,
        "total" => 16,
        "env" => "Mac mini",
        "owner" => "내부 작업봇",
        "checkedAt" => stamp($moment),
        "startAt" => "09:00",
        "nextTitle" => "체험단",
        "nextAt" => "18:00",
        "dayIndex" => 8,
        "dayTotal" => 9,
        "awaiting" => 0,
        "workers" => array()
    );
    foreach ($overrides as $key => $value) $row[$key] = $value;
    return $row;
}

function write_incoming($inbox, $data) {
    $path = $inbox . "/work_status.json";
    $body = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents($path, $body);
    return $path;
}

function accept($inbox, $confirmed, $uid, $now) {
    $file = $inbox . "/work_status.json";
    return botdash_work_status_accept($file, $inbox, $confirmed, $uid, null, $now);
}

function saved($confirmed) {
    $raw = file_get_contents($confirmed);
    $data = json_decode(is_string($raw) ? $raw : "", true);
    return is_array($data) ? $data : array();
}

function row_value($view, $label) {
    foreach ($view["rows"] as $row) {
        if ($row["k"] === $label) return $row;
    }
    return array("k" => "", "v" => "", "tone" => "");
}

$now = new DateTimeImmutable("2026-12-30T10:00:00+09:00");
$missing = $root . "/missing.json";
$blank = botdash_work_status_public($missing, $now);
expect("없는 파일은 연동 대기", $blank["link"], "waiting");
expect("없는 파일 제목", $blank["title"], "연동 대기");
expect("없는 파일은 건수를 만들지 않음", $blank["fraction"], "");
expect("조회가 파일을 만들지 않음", is_file($missing), false);
expect("기본 확정 경로", botdash_work_status_default_path(), "/var/lib/bot_dash/confirmed/work_status.json");

file_put_contents($confirmed, "{");
$ignored = botdash_work_status_public($confirmed, $now);
expect("망가진 확정 파일은 무시", $ignored["link"], "waiting");
expect("망가진 파일에 예시 업무가 없음", $ignored["title"], "연동 대기");
@unlink($confirmed);

$runningAt = $now;
write_incoming($inbox, payload($runningAt, array()));
$ok = accept($inbox, $confirmed, $uid, $runningAt);
expect("정상 반영", $ok["ok"], true);
expect("수신 파일은 치움", is_file($inbox . "/work_status.json"), false);
expect("임시 파일 없음", count(glob($confirmedDir . "/.work_status.*.tmp")), 0);
expect("확정 파일 권한", fileperms($confirmed) & 0777, 0440);
$stored = saved($confirmed);
expect("확인 시각 유지", $stored["checkedAt"], stamp($runningAt));
expect("수신 시각 기록", $stored["receivedAt"], stamp($runningAt));
expect("heartbeat 키는 저장하지 않음", isset($stored["heartbeat"]), false);
$view = botdash_work_status_public($confirmed, $runningAt);
expect("진행 상태", $view["link"], "live");
expect("작업 중", row_value($view, "상태")["v"], "작업 중");
expect("초록", $view["tone"], "green");
expect("개별 건수", $view["button"], "9/16");
expect("작업 칸", row_value($view, "작업")["v"], "네이버 공개·색인");
expect("다음 업무 순번", row_value($view, "다음 작업")["v"], "체험단(8/9)");
expect("환경은 평소 회색", row_value($view, "실행 환경")["tone"], "quiet");
expect("상태 확인 시각", row_value($view, "상태 확인")["v"], "10:00");
expect("막대", $view["showBar"], true);
$encoded = json_encode($view);
expect("응답에 경로 없음", strpos($encoded, "/var/") === false, true);

$previous = file_get_contents($confirmed);
write_incoming($inbox, "{\"version\":");
$bad = accept($inbox, $confirmed, $uid, $runningAt);
expect("잘못된 JSON 거절", $bad["error"], "schema");
expect("거절 뒤 확정 파일 유지", file_get_contents($confirmed), $previous);

write_incoming($inbox, payload($runningAt, array("seq" => 1, "token" => "nope")));
$extra = accept($inbox, $confirmed, $uid, $runningAt);
expect("허용하지 않은 키 거절", $extra["error"], "schema");
expect("키 거절 뒤에도 유지", file_get_contents($confirmed), $previous);

$late = $runningAt->modify("-13 minutes");
write_incoming($inbox, payload($late, array("seq" => 1, "checkedAt" => stamp($late))));
$oldTry = accept($inbox, $confirmed, $uid, $runningAt);
expect("이전 순번 거절", $oldTry["error"], "old");
expect("이전 순번 파일 유지", file_get_contents($confirmed), $previous);

$secret = "SECRETTOKEN";
$outside = $root . "/work_status.json";
file_put_contents($outside, $secret);
$escaped = botdash_work_status_accept($outside, $inbox, $confirmed, $uid, null, $runningAt);
expect("수신함 밖 거절", $escaped["error"], "path");
expect("밖 파일 내용이 들어가지 않음", strpos(file_get_contents($confirmed), $secret) === false, true);

$link = $inbox . "/work_status.json";
if (is_file($link) || is_link($link)) unlink($link);
symlink($outside, $link);
$linked = accept($inbox, $confirmed, $uid, $runningAt);
expect("심볼릭 링크 거절", $linked["error"], "link");
expect("링크 거절 뒤 유지", file_get_contents($confirmed), $previous);
@unlink($link);

$nested = $inbox . "/nested";
mkdir($nested, 0700, true);
$inside = botdash_work_status_accept($inbox . "/work_status.json", $inbox, $nested . "/work_status.json", $uid, null, $runningAt);
write_incoming($inbox, payload($runningAt, array("seq" => 3)));
$inside = botdash_work_status_accept($inbox . "/work_status.json", $inbox, $nested . "/work_status.json", $uid, null, $runningAt);
expect("수신함 안은 확정 경로가 될 수 없음", $inside["error"], "path");
expect("수신함 안에 확정 파일이 생기지 않음", is_file($nested . "/work_status.json"), false);

write_incoming($inbox, str_repeat("a", 20000));
$huge = accept($inbox, $confirmed, $uid, $runningAt);
expect("큰 파일 거절", $huge["error"], "size");

$other = accept($inbox, $confirmed, 1, $runningAt);
write_incoming($inbox, payload($runningAt, array("seq" => 4)));
$other = accept($inbox, $confirmed, 1, $runningAt);
expect("다른 소유자 거절", $other["error"], "owner");
expect("소유자 거절 뒤 유지", file_get_contents($confirmed), $previous);

$beatAt = $runningAt->modify("+1 minute");
write_incoming($inbox, payload($beatAt, array(
    "seq" => 2,
    "heartbeat" => true,
    "checkedAt" => stamp($beatAt)
)));
$beat = accept($inbox, $confirmed, $uid, $beatAt);
expect("확인 시각을 당기는 heartbeat 거절", $beat["error"], "heartbeat");
expect("거절된 heartbeat는 확인 시각을 유지", saved($confirmed)["checkedAt"], stamp($runningAt));

write_incoming($inbox, payload($runningAt, array(
    "seq" => 2,
    "heartbeat" => true,
    "checkedAt" => stamp($runningAt)
)));
$liveBeat = accept($inbox, $confirmed, $uid, $beatAt);
expect("같은 상태 heartbeat", $liveBeat["ok"], true);
$afterBeat = saved($confirmed);
expect("heartbeat 순번", $afterBeat["seq"], 2);
expect("heartbeat는 확인 시각을 유지", $afterBeat["checkedAt"], stamp($runningAt));
expect("heartbeat는 수신 시각만 갱신", $afterBeat["receivedAt"], stamp($beatAt));
expect("heartbeat 뒤 제목 유지", $afterBeat["title"], "원고 수정");

$staleView = botdash_work_status_public($confirmed, $runningAt->modify("+13 minutes"));
expect("12분이 지나면 지연", $staleView["link"], "delayed");
expect("지연 버튼", $staleView["button"], "지연");
expect("지연 문구", row_value($staleView, "상태")["v"], "상태 확인 지연");
expect("지연이어도 확인 시각은 그대로", $staleView["checkedAt"], stamp($runningAt));

$linkGap = botdash_work_status_public($confirmed, $beatAt->modify("+4 minutes"));
expect("수신이 3분 넘으면 지연", $linkGap["link"], "delayed");

$freshAt = new DateTimeImmutable("2026-12-30T11:00:00+09:00");
write_incoming($inbox, payload($freshAt, array("seq" => 3, "phase" => "scheduled", "step" => "", "startAt" => "11:30")));
$sched = accept($inbox, $confirmed, $uid, $freshAt);
expect("예정 반영", $sched["ok"], true);
$schedView = botdash_work_status_public($confirmed, $freshAt);
expect("예정", $schedView["link"], "live");
expect("예정 시각", $schedView["button"], "11:30");
expect("예정 아이콘", $schedView["icon"], "clock");
expect("예정 막대 없음", $schedView["showBar"], false);
$startNow = new DateTimeImmutable("2026-12-30T11:26:00+09:00");
write_incoming($inbox, payload($startNow, array("seq" => 4, "phase" => "scheduled", "step" => "", "startAt" => "11:25")));
expect("시작 직전 반영", accept($inbox, $confirmed, $uid, $startNow)["ok"], true);
$started = botdash_work_status_public($confirmed, $startNow);
expect("시작 확인 중", $started["link"], "starting");
expect("시작 확인 문구", row_value($started, "상태")["v"], "시작 확인 중");

$doneAt = new DateTimeImmutable("2026-12-30T12:00:00+09:00");
write_incoming($inbox, payload($doneAt, array(
    "seq" => 5,
    "phase" => "done",
    "step" => "",
    "done" => 16,
    "nextTitle" => "체험단",
    "nextAt" => "18:00"
)));
$done = accept($inbox, $confirmed, $uid, $doneAt);
expect("마감 반영", $done["ok"], true);
$doneView = botdash_work_status_public($confirmed, $doneAt);
expect("다음 업무를 같은 칸에", $doneView["title"], "체험단");
expect("다음 시작 시각", $doneView["button"], "18:00");
expect("카드는 하나", isset($doneView["rows"]), true);
$dueAt = new DateTimeImmutable("2026-12-30T18:00:00+09:00");
write_incoming($inbox, payload($dueAt, array(
    "seq" => 6,
    "phase" => "done",
    "step" => "",
    "done" => 16,
    "nextTitle" => "체험단",
    "nextAt" => "17:50"
)));
expect("지난 예정 반영", accept($inbox, $confirmed, $uid, $dueAt)["ok"], true);
$due = botdash_work_status_public($confirmed, $dueAt);
expect("지난 예정은 시작 확인", $due["link"], "starting");

$askAt = new DateTimeImmutable("2026-12-30T18:10:00+09:00");
write_incoming($inbox, payload($askAt, array("seq" => 7, "phase" => "attention", "awaiting" => 1)));
accept($inbox, $confirmed, $uid, $askAt);
$ask = botdash_work_status_public($confirmed, $askAt);
expect("답변 대기", $ask["tone"], "yellow");
expect("문제는 환경색", row_value($ask, "실행 환경")["tone"], "yellow");

$errAt = new DateTimeImmutable("2026-12-30T18:20:00+09:00");
$workers = array(
    array("id" => "bot-a", "title" => "원고", "step" => "색인", "kind" => "draft", "phase" => "running", "done" => 1, "total" => 2),
    array("id" => "bot-b", "title" => "검수", "step" => "오류 확인", "kind" => "review", "phase" => "error", "done" => 0, "total" => 1)
);
write_incoming($inbox, payload($errAt, array("seq" => 8, "workers" => $workers)));
accept($inbox, $confirmed, $uid, $errAt);
$err = botdash_work_status_public($confirmed, $errAt);
expect("오류 봇을 고정", $err["pin"], "bot-b");
expect("오류는 순환하지 않음", $err["cycle"], false);
expect("오류색", $err["tone"], "red");

$future = payload($runningAt, array("seq" => 9, "checkedAt" => stamp($runningAt->modify("+5 minutes"))));
write_incoming($inbox, $future);
$ahead = accept($inbox, $confirmed, $uid, $runningAt);
expect("미래 확인 시각 거절", $ahead["error"], "time");

$cmd = array(PHP_BINARY, dirname(__DIR__) . "/bin/work_status_accept.php");
$spec = array(0 => array("pipe", "r"), 1 => array("pipe", "w"), 2 => array("pipe", "w"));
$proc = proc_open($cmd, $spec, $pipes);
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
expect("인자 없으면 종료", proc_close($proc), 2);
expect("사용법만", trim($stderr), "usage");
expect("표준출력에 상태를 찍지 않음", $stdout, "");

$cliNow = new DateTimeImmutable("now", new DateTimeZone("Asia/Seoul"));
write_incoming($inbox, payload($cliNow, array("seq" => 10, "step" => "네이버; rm -rf /")));
$cli = array_merge($cmd, array(
    "--inbox-root", $inbox,
    "--incoming", $inbox . "/work_status.json",
    "--confirmed", $confirmed,
    "--expect-uid", (string) $uid
));
$proc = proc_open($cli, $spec, $pipes);
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
expect("검증 프로그램 성공", proc_close($proc), 0);
expect("성공 메시지", trim($stderr), "accepted");
expect("본문은 표준출력에 없음", $stdout, "");
expect("쉘 문자열은 글자로 저장", saved($confirmed)["step"], "네이버; rm -rf /");

$sources = file_get_contents(dirname(__DIR__) . "/work_status.php");
$sources .= file_get_contents(dirname(__DIR__) . "/bin/work_status_accept.php");
foreach (array("shell_exec", "passthru", "proc_open", "popen", "exec(", "system(") as $word) {
    expect("쉘 함수 없음 " . $word, strpos($sources, $word) === false, true);
}
$caller = file_get_contents(dirname(__DIR__) . "/work_status.php");
$web = substr($caller, (int) strpos($caller, 'if (defined("BOTDASH_WORK_STATUS_LIBRARY")) return;'));
expect("웹 구간은 확정을 쓰지 않음", strpos($web, "botdash_work_status_accept") === false, true);
expect("입력 API 파일 없음", is_file(dirname(__DIR__) . "/work_status_ingest.php"), false);

$sshd = file_get_contents(dirname(__DIR__) . "/deploy/sshd-botdash-status.conf");
expect("전용 계정만", strpos($sshd, "Match User botdash-status") !== false, true);
expect("비밀번호 금지", strpos($sshd, "PasswordAuthentication no") !== false, true);
expect("공개키만", strpos($sshd, "AuthenticationMethods publickey") !== false, true);
expect("포트 포워딩 금지", strpos($sshd, "AllowTcpForwarding no") !== false, true);
expect("에이전트 포워딩 금지", strpos($sshd, "AllowAgentForwarding no") !== false, true);
expect("터널 금지", strpos($sshd, "PermitTunnel no") !== false, true);
expect("TTY 금지", strpos($sshd, "PermitTTY no") !== false, true);
expect("sftp만", strpos($sshd, "ForceCommand internal-sftp -d /incoming") !== false, true);
expect("chroot", strpos($sshd, "ChrootDirectory /var/lib/bot_dash/sftp") !== false, true);
expect("기존 root 로그인을 건드리지 않음", strpos($sshd, "PermitRootLogin") === false, true);
expect("sshd 안내가 SELinux를 끄지 않음", strpos($sshd, "setenforce") === false, true);
$unit = file_get_contents(dirname(__DIR__) . "/deploy/botdash-status-apply.service");
expect("검증 계정", strpos($unit, "User=botdash-apply") !== false, true);
expect("root로 검증하지 않음", strpos($unit, "User=root") === false, true);
expect("최소 권한", strpos($unit, "NoNewPrivileges=true") !== false, true);
$readme = file_get_contents(dirname(__DIR__) . "/README.md");
expect("안내 문서", strpos($readme, "internal-sftp") !== false, true);
expect("읽기 API 문서", strpos($readme, "work_status.php") !== false, true);
expect("SELinux 유지", strpos($readme, "SELinux는 끄지 않는다") !== false, true);
expect("문서가 setenforce 0을 지시하지 않음", strpos($readme, "setenforce 0") === false, true);
expect("문서가 SELinux 비활성화를 지시하지 않음", strpos($readme, "SELINUX=disabled") === false, true);
$ht = file_get_contents(dirname(__DIR__) . "/.htaccess");
expect("bin 웹 차단", strpos($ht, "^bin(?:/|$)") !== false, true);
expect("deploy 웹 차단", strpos($ht, "^deploy(?:/|$)") !== false, true);
$app = file_get_contents(dirname(__DIR__) . "/js/app.js");
expect("방문자 갱신 간격 유지", preg_match('/var COUNT_REFRESH_MS = 600000;/', $app) === 1, true);
expect("대시보드 연결", strpos($app, "BotDashWorkStatus") !== false, true);
$client = file_get_contents(dirname(__DIR__) . "/js/work-status.js");
expect("10초 폴링", strpos($client, "var POLL_MS = 10000;") !== false, true);
expect("8초 순환", strpos($client, "var CYCLE_MS = 8000;") !== false, true);
$html = file_get_contents(dirname(__DIR__) . "/index.html");
expect("탭 버튼", strpos($html, 'id="workStatusToggle"') !== false, true);
expect("펼침 카드", strpos($html, 'id="workStatusPanel"') !== false, true);

function http_env($dir) {
    $env = array();
    $path = getenv("PATH");
    $env["PATH"] = is_string($path) && $path !== "" ? $path : "/usr/bin:/bin:/usr/local/bin";
    $env["BOTDASH_SESSION_DIR"] = $dir . "/sessions";
    $env["BOTDASH_WORK_STATUS_FILE"] = $dir . "/missing.json";
    $env["BOTDASH_ENV"] = $dir . "/no.env";
    $env["BOTDASH_USER"] = "";
    $env["BOTDASH_PASSWORD"] = "";
    return $env;
}

function http_call($url, $method) {
    $context = stream_context_create(array("http" => array(
        "method" => $method,
        "ignore_errors" => true,
        "timeout" => 3,
        "header" => "Content-Type: application/json\r\n",
        "content" => $method === "POST" ? '{"token":"nope"}' : ""
    )));
    $body = @file_get_contents($url, false, $context);
    $status = isset($http_response_header[0]) ? $http_response_header[0] : "";
    return array($status, $body === false ? "" : $body);
}

$sessionDir = $root . "/sessions";
mkdir($sessionDir, 0700, true);
$serverLog = $root . "/server.log";
$port = 23000 + (getmypid() % 20000);
$listen = null;
$server = null;
for ($try = 0; $try < 5; $try++) {
    $portTry = $port + $try;
    $pipes = array();
    $spec = array(
        0 => array("pipe", "r"),
        1 => array("file", $serverLog, "a"),
        2 => array("file", $serverLog, "a")
    );
    $server = proc_open(
        array(PHP_BINARY, "-S", "127.0.0.1:" . $portTry, "-t", dirname(__DIR__)),
        $spec,
        $pipes,
        dirname(__DIR__),
        http_env($root)
    );
    if (!is_resource($server)) continue;
    if (isset($pipes[0])) fclose($pipes[0]);
    $up = false;
    for ($wait = 0; $wait < 30; $wait++) {
        $probe = @fsockopen("127.0.0.1", $portTry, $errno, $err, 0.2);
        if (is_resource($probe)) {
            fclose($probe);
            $up = true;
            break;
        }
        usleep(100000);
    }
    if ($up) {
        $listen = $portTry;
        break;
    }
    proc_terminate($server);
    proc_close($server);
    $server = null;
}
expect("테스트 서버", is_int($listen), true);
if (is_int($listen)) {
    list($status, $body) = http_call("http://127.0.0.1:" . $listen . "/work_status.php", "GET");
    expect("비로그인 조회 차단", strpos($status, "401") !== false, true);
    expect("비로그인 본문", $body, '{"ok":false}');
    list($postStatus, $postBody) = http_call("http://127.0.0.1:" . $listen . "/work_status.php", "POST");
    expect("비로그인 쓰기도 차단", strpos($postStatus, "401") !== false, true);
    expect("쓰기 본문", $postBody, '{"ok":false}');
    expect("쓰기가 상태 파일을 만들지 않음", is_file($root . "/missing.json"), false);
    list($binStatus, $binBody) = http_call("http://127.0.0.1:" . $listen . "/bin/work_status_accept.php", "GET");
    expect("검증 프로그램은 웹에서 열리지 않음", strpos($binStatus, "404") !== false, true);
    expect("웹 응답에 사용법 없음", strpos($binBody, "usage") === false, true);
}
if (is_resource($server)) {
    proc_terminate($server);
    proc_close($server);
}

$cleanup = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($cleanup as $item) {
    if ($item->isLink() || $item->isFile()) @unlink($item->getPathname());
    else @rmdir($item->getPathname());
}
@rmdir($root);

if ($failed > 0) {
    fwrite(STDERR, $failed . " failed\n");
    exit(1);
}
echo "ok\n";
