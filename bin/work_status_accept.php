<?php
/**
 * 수신 디렉터리의 work_status.json 만 검사해 확정 파일로 원자적 교체한다.
 * 웹에서 열리면 바로 끝난다. 쉘 명령을 실행하지 않는다.
 */
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    header("Content-Type: text/plain; charset=utf-8");
    exit;
}

define("BOTDASH_WORK_STATUS_LIBRARY", true);
require dirname(__DIR__) . "/work_status.php";

function botdash_work_status_cli_value($argv, $name) {
    $count = count($argv);
    for ($i = 1; $i < $count; $i++) {
        if ($argv[$i] === $name && $i + 1 < $count) return $argv[$i + 1];
    }
    return "";
}

$incoming = botdash_work_status_cli_value($argv, "--incoming");
$inbox = botdash_work_status_cli_value($argv, "--inbox-root");
$confirmed = botdash_work_status_cli_value($argv, "--confirmed");
$user = botdash_work_status_cli_value($argv, "--expect-user");
$uidText = botdash_work_status_cli_value($argv, "--expect-uid");
if ($incoming === "" || $inbox === "" || $confirmed === "" || ($user === "" && $uidText === "")) {
    fwrite(STDERR, "usage\n");
    exit(2);
}
$uid = null;
if ($uidText !== "") {
    if (!preg_match('/^\d+$/', $uidText)) {
        fwrite(STDERR, "rejected:owner\n");
        exit(1);
    }
    $uid = (int) $uidText;
}
$expectUser = $user === "" ? null : $user;
$now = new DateTimeImmutable("now", new DateTimeZone("Asia/Seoul"));
$result = botdash_work_status_accept($incoming, $inbox, $confirmed, $uid, $expectUser, $now);
if (empty($result["ok"])) {
    $error = isset($result["error"]) && $result["error"] !== "" ? $result["error"] : "schema";
    fwrite(STDERR, "rejected:" . $error . "\n");
    exit(1);
}
fwrite(STDERR, "accepted\n");
exit(0);
