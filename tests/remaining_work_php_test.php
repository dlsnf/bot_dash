<?php
define("BOTDASH_WORK_STATUS_LIBRARY", true);
require dirname(__DIR__) . "/work_status.php";
$checks=0;
function expect_rw($actual,$expected,$message) {
    global $checks;
    $checks++;
    if ($actual !== $expected) { fwrite(STDERR,$message."\n"); exit(1); }
}
function rw_task($id,$category,$status) {
    return array("id"=>$id,"category"=>$category,"status"=>$status,"title"=>"테스트","character"=>"테스트 캐릭터","platform"=>"테스트 플랫폼","kind"=>"일상글");
}
function rw_snapshot($revision=1) {
    return array("version"=>1,"scope"=>"demo-scope","revision"=>$revision,"currentCategory"=>"publish",
        "queue"=>array("publish","comments","selection","campaign","review","revision"),
        "coverage"=>array("selection"=>"known","campaign"=>"known","review"=>"partial","publish"=>"known","comments"=>"known","revision"=>"unknown"),
        "tasks"=>array(rw_task("p1","publish","completed"),rw_task("p2","publish","running"),rw_task("p3","publish","planned"),rw_task("m1","comments","planned")));
}
$sample=rw_snapshot();
$normalized=botdash_work_status_read_overview($sample);
expect_rw(is_array($normalized),true,"valid overview");
$duplicate=$sample;$duplicate["tasks"][]=$sample["tasks"][0];
expect_rw(botdash_work_status_read_overview($duplicate),$normalized,"identical ID dedup");
$conflict=$sample;$conflict["tasks"][]=rw_task("p1","publish","running");
expect_rw(botdash_work_status_read_overview($conflict),null,"conflicting ID");
$wrong=$sample;$wrong["currentCategory"]="campaign";expect_rw(botdash_work_status_read_overview($wrong),null,"current must be active");
$wrong=$sample;$wrong["queue"][0]="comments";expect_rw(botdash_work_status_read_overview($wrong),null,"unique complete queue");
$wrong=$sample;$wrong["tasks"][0]["title"]="<script>";expect_rw(botdash_work_status_read_overview($wrong),null,"no HTML");
$wrong=$sample;$wrong["tasks"][0]["token"]="secret";expect_rw(botdash_work_status_read_overview($wrong),null,"unknown sensitive key");
$wrong=$sample;$wrong["tasks"][]=rw_task("r1","revision","planned");expect_rw(botdash_work_status_read_overview($wrong),null,"unknown category cannot contain tasks");
$wrong=$sample;$wrong["tasks"]=array_fill(0,121,$sample["tasks"][0]);expect_rw(botdash_work_status_read_overview($wrong),null,"item limit");
$advanced=rw_snapshot(2);$advanced["tasks"][1]["status"]="completed";$advanced["tasks"][2]["status"]="running";
$next=botdash_work_status_read_overview($advanced);
expect_rw(botdash_work_status_overview_transition($normalized,$next),true,"completion allowed");
expect_rw(botdash_work_status_overview_transition($next,$normalized),false,"revision stale");
$wrong=$next;$wrong["tasks"][1]["status"]="running";expect_rw(botdash_work_status_overview_transition($next,$wrong),false,"same revision conflict");
$wrong=$next;$wrong["revision"]=3;$wrong["tasks"]=array_values(array_filter($wrong["tasks"],function($t){return $t["id"]!=="p1";}));expect_rw(botdash_work_status_overview_transition($next,$wrong),false,"tombstone omitted");
$wrong=$next;$wrong["revision"]=3;foreach($wrong["tasks"] as &$t){if($t["id"]==="p1")$t["status"]="planned";}unset($t);expect_rw(botdash_work_status_overview_transition($next,$wrong),false,"completed ID reopened");
$wrong=$next;$wrong["revision"]=3;$wrong["tasks"]=array_values(array_filter($wrong["tasks"],function($t){return $t["id"]!=="p3";}));expect_rw(botdash_work_status_overview_transition($next,$wrong),false,"known task disappeared");

$root=sys_get_temp_dir()."/botdash-rw-".getmypid();
mkdir($root,0700,true);mkdir($root."/inbox",0700);mkdir($root."/confirmed",0700);
$in=$root."/inbox/work_status.json";$out=$root."/confirmed/work_status.json";
$time=new DateTimeImmutable("2026-12-31T12:30:00+09:00");
$uid=function_exists("posix_geteuid")?posix_geteuid():getmyuid();
$payload=array("version"=>1,"seq"=>1,"heartbeat"=>false,"workId"=>"demo","title"=>"테스트","step"=>"테스트","kind"=>"draft","phase"=>"running","done"=>1,"total"=>3,"env"=>"테스트","owner"=>"테스트","checkedAt"=>"2026-12-31T12:30:00+09:00","startAt"=>"","nextTitle"=>"","nextAt"=>"","dayIndex"=>0,"dayTotal"=>0,"awaiting"=>0,"workers"=>array(),"remainingWork"=>$sample);
function send_rw($payload,$in,$out,$uid,$time){
    file_put_contents($in,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    return botdash_work_status_accept($in,dirname($in),$out,$uid,null,$time);
}
expect_rw(send_rw($payload,$in,$out,$uid,$time)["ok"],true,"accept overview");
expect_rw(botdash_work_status_public($out,$time)["remainingWork"],$normalized,"exact forwarding");
expect_rw(botdash_work_status_public($out,$time->modify("+4 minutes"))["remainingWork"],null,"stale overview hidden");
$payload["seq"]=2;$payload["heartbeat"]=true;
expect_rw(send_rw($payload,$in,$out,$uid,$time->modify("+1 minute"))["ok"],true,"heartbeat identical overview");
$payload["seq"]=3;$payload["remainingWork"]=$advanced;
expect_rw(send_rw($payload,$in,$out,$uid,$time->modify("+2 minutes"))["error"],"heartbeat","heartbeat cannot alter overview");
$payload["heartbeat"]=false;
expect_rw(send_rw($payload,$in,$out,$uid,$time->modify("+2 minutes"))["ok"],true,"new event completion");
expect_rw(botdash_work_status_public($out,$time->modify("+2 minutes"))["remainingWork"],$next,"completed snapshot accepted");
$payload["seq"]=4;$payload["remainingWork"]=$sample;
expect_rw(send_rw($payload,$in,$out,$uid,$time->modify("+2 minutes"))["error"],"overview","old overview blocked");
expect_rw(botdash_work_status_public($out,$time->modify("+2 minutes"))["remainingWork"],$next,"bad update preserves confirmed");
@unlink($in);@unlink($out);@rmdir(dirname($in));@rmdir(dirname($out));@rmdir($root);
echo "PASS ".$checks." assertions\n";
