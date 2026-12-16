<?php require '../includes/layout.php'; require_role(['server','admin']);
$d=db();
$me=user();

// Check active open shift for this staff member
$openStmt=$d->prepare('SELECT * FROM shifts WHERE user_id=? AND clock_out IS NULL ORDER BY id DESC LIMIT 1');
$openStmt->execute([$me['id']]);
$activeShift=$openStmt->fetch() ?: null;

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=(string)($_POST['act']??'');
  if($act==='clock_in'){
    if($activeShift){
      flash('You are already clocked in.','err');
    } else {
      $opening=max(0.0,(float)($_POST['opening_cash']??0));
      $d->prepare('INSERT INTO shifts(user_id,clock_in,opening_cash,expected_cash) VALUES(?,NOW(),?,?)')
        ->execute([$me['id'],$opening,$opening]);
      log_act("staff {$me['name']} clocked in (opening cash ".money($opening).')');
      flash('Clocked in & cash drawer opened!');
    }
    go('server/shift.php');
  }
  if($act==='clock_out' && $activeShift){
    $closing=max(0.0,(float)($_POST['closing_cash']??0));
    $notes=substr(trim((string)($_POST['notes']??'')),0,255);
    $cs=$d->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN orders o ON o.id=p.order_id WHERE COALESCE(p.collected_by, o.server_id)=? AND p.method='Cash' AND o.payment_status='paid' AND o.status<>'cancelled' AND p.paid_at>=?");
    $cs->execute([$me['id'],$activeShift['clock_in']]);
    $cashSales=round((float)$cs->fetchColumn(),2);
    $expected=round((float)$activeShift['opening_cash']+$cashSales,2);
    $variance=round($closing-$expected,2);
    $d->prepare('UPDATE shifts SET clock_out=NOW(), cash_sales=?, expected_cash=?, closing_cash=?, variance=?, notes=? WHERE id=?')
      ->execute([$cashSales,$expected,$closing,$variance,$notes?:null,$activeShift['id']]);
    log_act("staff {$me['name']} clocked out (closing ".money($closing).", variance ".money($variance).')');
    flash('Shift closed! Variance: '.($variance>=0?'+':'−').money(abs($variance)));
    go('server/shift.php');
  }
  go('server/shift.php');
}

// Compute live X-reading for active shift
$liveCashSales=0.0; $liveExpected=0.0;
if($activeShift){
  $cs=$d->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN orders o ON o.id=p.order_id WHERE COALESCE(p.collected_by, o.server_id)=? AND p.method='Cash' AND o.payment_status='paid' AND o.status<>'cancelled' AND p.paid_at>=?");
  $cs->execute([$me['id'],$activeShift['clock_in']]);
  $liveCashSales=round((float)$cs->fetchColumn(),2);
  $liveExpected=round((float)$activeShift['opening_cash']+$liveCashSales,2);
}

$day=$_GET['date']??date('Y-m-d');
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$day)) $day=date('Y-m-d');
$from=$day.' 00:00:00';
$to=$day.' 23:59:59';

$myStmt=$d->prepare('SELECT o.*,u.name cust FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.server_id=? AND o.created_at>=? AND o.created_at<=? ORDER BY o.id DESC');
$myStmt->execute([$me['id'],$from,$to]);
$myOrders=$myStmt->fetchAll();

$myCompleted=0; $myCancelled=0; $myPaidTotal=0.0; $myByMethod=[];
foreach($myOrders as $o){
  if($o['status']==='completed') $myCompleted++;
  if($o['status']==='cancelled') $myCancelled++;
  if($o['status']!=='cancelled' && $o['payment_status']==='paid'){
    $myPaidTotal+=(float)$o['total'];
    $pm=$o['payment_method'] ?: 'Other';
    $myByMethod[$pm]=($myByMethod[$pm]??0)+(float)$o['total'];
  }
}

$cafeDrawer=$d->prepare("SELECT COALESCE(NULLIF(payment_method,''),'Other') m, COUNT(*) cnt, COALESCE(SUM(total),0) total FROM orders WHERE status<>'cancelled' AND payment_status='paid' AND created_at>=? AND created_at<=? GROUP BY m ORDER BY total DESC");
$cafeDrawer->execute([$from,$to]);
$cafeDrawer=$cafeDrawer->fetchAll();
$cafeGrand=array_sum(array_map(fn($r)=>(float)$r['total'],$cafeDrawer));

// Recent shifts (admin sees all staff; server sees own shifts)
if($me['role']==='admin'){
  $recentShifts=$d->query('SELECT s.*, u.name staff_name FROM shifts s JOIN users u ON u.id=s.user_id ORDER BY s.id DESC LIMIT 15')->fetchAll();
} else {
  $rs=$d->prepare('SELECT s.*, u.name staff_name FROM shifts s JOIN users u ON u.id=s.user_id WHERE s.user_id=? ORDER BY s.id DESC LIMIT 15');
  $rs->execute([$me['id']]);
  $recentShifts=$rs->fetchAll();
}

head('My Shift & Drawer'); ?>
<style>@media print{.no-print{display:none!important}}</style>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Attendance & cash drawer</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5"><?=e($me['name'])?>’s shift</h1>
    <p class="text-sm text-mute mt-1">Summary for <?=date('F j, Y',strtotime($day))?></p>
  </div>
  <div class="no-print flex flex-wrap items-center gap-2">
    <form method="get" class="flex items-center gap-2">
      <input type="date" name="date" value="<?=e($day)?>" class="<?=INP?> !py-1.5 text-sm w-auto">
      <button class="<?=BTN?> !py-1.5 !px-4 text-sm">View</button>
    </form>
    <button type="button" onclick="window.print()" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-1.5 text-sm hover:bg-soft"><?=icon('printer','w-4 h-4 text-[#C978A1]')?> Print Z-Report</button>
  </div>
</div>

<!-- Clock-In / Cash Drawer Open-Close Panel -->
<div class="no-print mb-5">
  <?php if(!$activeShift): ?>
  <form method="post" class="<?=card('p-5 bg-gradient-to-r from-soft/70 via-white to-white flex flex-wrap items-end justify-between gap-4')?>">
    <?=csrf()?>
    <input type="hidden" name="act" value="clock_in">
    <div>
      <span class="rounded-full bg-amber-100 text-amber-900 px-2.5 py-0.5 text-xs font-semibold">Not clocked in</span>
      <h2 class="font-display text-xl font-semibold mt-1.5">Start your shift & open cash drawer</h2>
      <p class="text-xs text-mute mt-0.5">Record your starting petty cash so we can reconcile your drawer at clock-out.</p>
    </div>
    <div class="flex flex-wrap items-end gap-2.5">
      <label class="text-xs font-medium">Opening petty cash (<?=e(currency_symbol())?>)
        <input name="opening_cash" type="number" step="0.01" min="0" value="2000" class="<?=INP?> !py-2 mt-1 text-sm w-40">
      </label>
      <button class="<?=BTN?> !py-2.5 text-sm"><?=icon('play','w-4 h-4')?> Clock In &amp; Open Drawer</button>
    </div>
  </form>
  <?php else:
    $minsOn=max(0,(int)floor((time()-strtotime($activeShift['clock_in']))/60));
    $hrsLabel=floor($minsOn/60).'h '.($minsOn%60).'m';
  ?>
  <form method="post" class="<?=card('p-5 border-2 border-green-300 bg-green-50/30 space-y-4')?>">
    <?=csrf()?>
    <input type="hidden" name="act" value="clock_out">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-green-100 text-green-800 px-3 py-0.5 text-xs font-semibold"><span class="live-dot"></span> On duty · <?=$hrsLabel?></span>
        <h2 class="font-display text-xl font-semibold mt-1">Active shift (X-Reading)</h2>
        <p class="text-xs text-mute">Clocked in at <?=date('M j, g:i A',strtotime($activeShift['clock_in']))?></p>
      </div>
      <div class="flex flex-wrap gap-3 text-sm">
        <div class="rounded-2xl bg-white border border-line px-3.5 py-2"><div class="text-[11px] text-mute">Opening cash</div><b><?=money($activeShift['opening_cash'])?></b></div>
        <div class="rounded-2xl bg-white border border-line px-3.5 py-2"><div class="text-[11px] text-mute">Cash sales</div><b><?=money($liveCashSales)?></b></div>
        <div class="rounded-2xl bg-white border border-green-300 px-3.5 py-2"><div class="text-[11px] text-green-800">Expected drawer</div><b class="text-green-700"><?=money($liveExpected)?></b></div>
      </div>
    </div>
    <div class="grid sm:grid-cols-[12rem_1fr_auto] gap-2.5 items-end pt-3 border-t border-line">
      <label class="text-xs font-medium">Counted closing cash
        <input name="closing_cash" type="number" step="0.01" min="0" value="<?=number_format($liveExpected,2,'.','')?>" required class="<?=INP?> !py-2 mt-1 text-sm">
      </label>
      <label class="text-xs font-medium">Shift notes <span class="text-mute">(optional)</span>
        <input name="notes" placeholder="Cash drops, petty cash receipts, handoff notes…" class="<?=INP?> !py-2 mt-1 text-sm">
      </label>
      <button onclick="return confirm('Close drawer and clock out now?')" class="inline-flex items-center justify-center gap-2 rounded-xl bg-red-600 text-white px-5 py-2.5 text-sm font-semibold hover:bg-red-700 transition"><?=icon('square','w-3.5 h-3.5')?> Clock Out &amp; Close Drawer</button>
    </div>
  </form>
  <?php endif ?>
</div>

<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
  <div data-reveal class="<?=card('p-4 border-t-4 border-t-brand/80')?>"><div class="text-xs text-mute">Orders handled</div><b class="text-2xl"><?=count($myOrders)?></b></div>
  <div data-reveal data-delay="60" class="<?=card('p-4 border-t-4 border-t-green-400')?>"><div class="text-xs text-mute">Completed</div><b class="text-2xl text-green-700"><?=$myCompleted?></b></div>
  <div data-reveal data-delay="120" class="<?=card('p-4 border-t-4 border-t-red-300')?>"><div class="text-xs text-mute">Cancelled</div><b class="text-2xl text-red-700"><?=$myCancelled?></b></div>
  <div data-reveal data-delay="180" class="<?=card('p-4 border-t-4 border-t-[#C978A1]')?>"><div class="text-xs text-mute">Your paid total</div><b class="text-2xl text-[#C978A1]"><?=money($myPaidTotal)?></b></div>
</div>

<div class="grid lg:grid-cols-2 gap-4 mb-5">
  <div class="<?=card('p-5')?>">
    <h2 class="font-semibold mb-3">Your payment breakdown</h2>
    <?php if(!$myByMethod): ?><p class="text-sm text-mute">No paid orders handled on this date.</p><?php else: ?>
    <div class="space-y-2 text-sm">
      <?php foreach($myByMethod as $m=>$amt): ?><div class="flex justify-between"><span><?=e($m)?></span><b><?=money($amt)?></b></div><?php endforeach ?>
      <div class="flex justify-between pt-2 border-t border-line font-bold"><span>Total</span><span class="text-[#C978A1]"><?=money($myPaidTotal)?></span></div>
    </div>
    <?php endif ?>
  </div>
  <div class="<?=card('p-5')?>">
    <h2 class="font-semibold mb-3">Whole café cash/payment drawer</h2>
    <?php if(!$cafeDrawer): ?><p class="text-sm text-mute">No paid café orders on this date.</p><?php else: ?>
    <div class="space-y-2 text-sm">
      <?php foreach($cafeDrawer as $r): ?><div class="flex justify-between"><span><?=e($r['m'])?> <span class="text-xs text-mute">(<?=$r['cnt']?>)</span></span><b><?=money($r['total'])?></b></div><?php endforeach ?>
      <div class="flex justify-between pt-2 border-t border-line font-bold"><span>Café total</span><span class="text-[#C978A1]"><?=money($cafeGrand)?></span></div>
    </div>
    <?php endif ?>
  </div>
</div>

<?php if($recentShifts): ?>
<div class="<?=card('overflow-x-auto mb-5')?>">
  <h2 class="p-4 font-semibold">Recent shifts & cash drawer log</h2>
  <table class="w-full min-w-[48rem] text-sm">
    <thead><tr class="border-t border-line text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Staff</th><th>Clock In</th><th>Clock Out</th><th>Opening</th><th>Expected</th><th>Closing</th><th class="p-3 text-right">Variance</th></tr></thead>
    <tbody>
      <?php foreach($recentShifts as $sh):
        $v=$sh['variance'];
        $vClass=$v===null ? 'text-mute' : ((float)$v==0.0 ? 'text-green-700 font-semibold' : ((float)$v>0 ? 'text-sky-700 font-semibold' : 'text-red-700 font-semibold'));
      ?>
      <tr class="border-t border-line">
        <td class="p-3 font-medium"><?=e($sh['staff_name'])?></td>
        <td><?=date('M j, g:i A',strtotime($sh['clock_in']))?></td>
        <td><?=$sh['clock_out'] ? date('M j, g:i A',strtotime($sh['clock_out'])) : '<span class="rounded-full bg-green-100 text-green-800 px-2 py-0.5 text-xs font-semibold">Active</span>'?></td>
        <td><?=money($sh['opening_cash'])?></td>
        <td><?=money($sh['expected_cash'])?></td>
        <td><?=$sh['closing_cash']!==null ? money($sh['closing_cash']) : '—'?></td>
        <td class="p-3 text-right <?=$vClass?>"><?=$v===null ? '—' : ((float)$v>=0 ? '+' : '−').money(abs((float)$v))?></td>
      </tr>
      <?php endforeach ?>
    </tbody>
  </table>
</div>
<?php endif ?>

<div class="<?=card('overflow-x-auto')?>">
  <h2 class="p-4 font-semibold">Orders you handled on <?=date('M j, Y',strtotime($day))?></h2>
  <table class="w-full min-w-[44rem] text-sm">
    <thead><tr class="border-t border-line text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Order</th><th>Customer</th><th>Type</th><th>Time</th><th>Status</th><th>Payment</th><th class="p-3 text-right">Total</th></tr></thead>
    <tbody>
      <?php foreach($myOrders as $o): ?>
      <tr class="border-t border-line">
        <td class="p-3 font-semibold"><a class="text-[#C978A1] hover:underline" href="<?=BASE?>/receipt.php?order=<?=rawurlencode($o['order_no'])?>"><?=e($o['order_no'])?></a></td>
        <td><?=e(order_display_name($o))?></td>
        <td><?=e($o['order_type'])?><?=$o['table_no']?' · '.e($o['table_no']):''?></td>
        <td><?=date('g:i A',strtotime($o['created_at']))?></td>
        <td><span class="rounded-full bg-soft px-2 py-0.5 text-xs"><?=ucfirst(e($o['status']))?></span></td>
        <td><?=e($o['payment_method'])?> · <?=ucfirst(e($o['payment_status']))?></td>
        <td class="p-3 text-right font-medium"><?=money($o['total'])?></td>
      </tr>
      <?php endforeach ?>
      <?php if(!$myOrders): ?><tr><td class="p-8 text-center text-mute" colspan="7">No orders handled on this date.</td></tr><?php endif ?>
    </tbody>
  </table>
</div>
<?php foot();
