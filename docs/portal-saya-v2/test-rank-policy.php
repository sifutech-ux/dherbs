<?php
declare(strict_types=1);

require __DIR__ . '/rank-policy.php';
use function DLaris\RankPolicy\{quote, applyDispatch, approveStockist};

$n = 0;
function check(bool $ok): void {
    global $n;
    ++$n;
    if (!$ok) throw new RuntimeException("Kes $n gagal");
}
function denied(callable $fn): bool {
    try { $fn(); return false; } catch (DomainException) { return true; }
}
function row(int $id, int $qty, string $rank='agent', string $path='biasa', bool $paid=true, bool $sent=true):array {
    return ['id'=>(string)$id,'qty'=>$qty,'rankAtPurchase'=>$rank,'path'=>$path,'paid'=>$paid,'dispatched'=>$sent];
}
$m = ['rank'=>'agent','pending'=>false,'openingUnits'=>0,'agentUnits'=>0,'leaderUnits'=>0,'applied'=>[],'review'=>[]];
check(quote('agent',2,'biasa',0,false)===22000);
check(denied(fn()=>quote('agent',1,'biasa',0,false)));
check(applyDispatch($m,row(1,2,'agent','biasa',true,false))===$m);
check(applyDispatch($m,row(1,2,'agent','biasa',false,true))===$m);
$a = applyDispatch($m,row(1,2));
check($a['openingUnits']===2 && $a['agentUnits']===0);
check(applyDispatch($a,row(1,2))===$a);
for($i=2;$i<=20;$i++) $a=applyDispatch($a,row($i,1));
check($a['rank']==='agent' && $a['agentUnits']===19);
check(quote($a['rank'],1,'biasa',2,false)===11000);
$a=applyDispatch($a,row(21,1));
check($a['rank']==='leader' && $a['leaderUnits']===0);
check(quote($a['rank'],118,'biasa',2,false)===1062000);
$late=applyDispatch($a,row(900,2));
check(isset($late['review']['900']) && $late['leaderUnits']===0);
for($i=22;$i<=138;$i++) $a=applyDispatch($a,row($i,1,'leader'));
check($a['leaderUnits']===117 && !$a['pending']);
$a=applyDispatch($a,row(139,1,'leader'));
check($a['pending'] && $a['rank']==='leader');
check(denied(fn()=>approveStockist($a,'leader')));
check(quote(approveStockist($a,'rumah')['rank'],1,'biasa',2,false)===8500);
check(denied(fn()=>approveStockist($m,'rumah')));
check(quote('agent',20,'terus-leader',0,false)===220000);
check(applyDispatch($m,row(1,20,'agent','terus-leader'))['rank']==='leader');
check(denied(fn()=>quote('agent',19,'terus-leader',0,false)));
check(denied(fn()=>quote('agent',117,'terus-stokis',0,false)));
$amount=quote('agent',118,'terus-stokis',0,false);
check($amount===1298000);
$direct=applyDispatch($m,row(10,118,'agent','terus-stokis'));
check($direct['pending'] && $direct['rank']==='agent');
check(quote($direct['rank'],2,'biasa',0,true)===22000);
check(approveStockist($direct,'rumah')['rank']==='stokis' && $amount===1298000);
echo "$n kes lulus\n";
