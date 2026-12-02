<?php require '../includes/layout.php'; require_role(['server','admin']);
$d=db();
$me=user();
$day=$_GET['date']??date('Y-m-d');
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$day)) $day=date('Y-m-d');
$from=$day.' 00:00:00';
$to=$day.' 23:59:59';

// Orders handled by this staff member on selected day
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

// Whole café drawer totals for reference
$cafeDrawer=$d->prepare("SELECT COALESCE(NULLIF(payment_method,''),'Other') m, COUNT(*) cnt, COALESCE(SUM(total),0) total FROM orders WHERE status<>'cancelled' AND payment_status='paid' AND created_at>=? AND created_at<=? GROUP BY m ORDER BY total DESC");
$cafeDrawer->execute([$from,$to]);
$cafeDrawer=$cafeDrawer->fetchAll();
$cafeGrand=array_sum(array_map(fn($r)=>(float)$r['total'],$cafeDrawer));

head('My Shift'); ?>
<style>@media print{.no-print{display:none!important}}</style>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Shift reconciliation</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5"><?=e($me['name'])?>’s shift</h1>
    <p class="text-sm text-mute mt-1">Summary for <?=date('F j, Y',strtotime($day))?></p>
  </div>
  <div class="no-print flex flex-wrap items-center gap-2">
    <form method="get" class="flex items-center gap-2">
      <input type="date" name="date" value="<?=e($day)?>" class="<?=INP?> !py-1.5 text-sm w-auto">
      <button class="<?=BTN?> !py-1.5 !px-4 text-sm">View</button>
    </form>
    <button type="button" onclick="window.print()" class="nav-action rounded-full border border-line bg-white px-4 py-1.5 text-sm hover:bg-soft">🖨 Print</button>
  </div>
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
