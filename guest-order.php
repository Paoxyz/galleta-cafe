<?php require 'includes/layout.php';
$no=trim((string)($_GET['order'] ?? $_SESSION['guest_order_no'] ?? ''));
$token=trim((string)($_GET['token'] ?? $_SESSION['guest_order_token'] ?? ($_SESSION['guest_orders'][$no] ?? '')));
$nickname=(string)($_SESSION['guest_nickname'] ?? '');
$summary=$_SESSION['guest_order_summary'] ?? null;

if(!$no) go('menu.php');

// Load from DB so refreshing the tab on mobile never loses the order confirmation
$s=db()->prepare('SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_no=? LIMIT 1');
$s->execute([$no]);
$ord=$s->fetch();
$validToken=$ord && !empty($ord['lookup_token']) && (
  ($token!=='' && hash_equals((string)$ord['lookup_token'], $token)) ||
  (!empty($_SESSION['guest_orders'][$no]) && hash_equals((string)$ord['lookup_token'], (string)$_SESSION['guest_orders'][$no]))
);
if(!$ord || !$validToken) go('menu.php');

$token=(string)$ord['lookup_token'];
$_SESSION['guest_orders'][$no]=$token;
if($nickname==='') $nickname=order_display_name($ord);
if(!is_array($summary)){
  $summary=[
    'type'=>$ord['order_type'],
    'table'=>$ord['table_no'],
    'address'=>$ord['delivery_address'],
    'pickup'=>$ord['pickup_time'],
    'pay'=>$ord['payment_method'],
    'total'=>$ord['total'],
  ];
}

$q='order='.rawurlencode($no).'&token='.rawurlencode($token);
head('Order Confirmed'); ?>
<div id="order-celebrate" class="<?=card('max-w-xl mx-auto p-8 sm:p-10 text-center relative overflow-hidden')?>">
  <div class="float-slow absolute -right-10 -top-10 h-32 w-32 rounded-full bg-soft/80"></div>
  <div class="float-delayed absolute -left-10 -bottom-10 h-28 w-28 rounded-full bg-brand/20"></div>
  <div class="relative">
    <div class="check-pop mb-2"><?=cafe_mascot_svg('signup',124)?></div>
    <h1 class="font-display text-3xl font-semibold">Order received, <?=e($nickname)?>!</h1>
    <p class="text-mute mt-2">When your order is ready, our team will call the nickname you provided.</p>
    <div class="mt-5 inline-block rounded-2xl bg-soft/80 border border-line px-6 py-3">
      <p class="text-xs uppercase tracking-widest text-mute">Order Number</p>
      <p class="text-2xl font-bold tracking-wide text-[#C978A1] mt-0.5"><?=e($no)?></p>
    </div>
    <?php if(is_array($summary)): ?>
    <div class="mt-4 mx-auto max-w-sm rounded-2xl bg-light border border-line/80 p-3 text-xs text-mute space-y-1">
      <div class="flex justify-between"><span>Order type</span><b class="text-ink capitalize"><?=e($summary['type']??'')?><?=!empty($summary['table'])?' · '.e($summary['table']):''?></b></div>
      <?php if(!empty($summary['address'])): ?><div class="flex justify-between gap-3"><span>Delivery to</span><b class="text-ink text-right"><?=e($summary['address'])?></b></div><?php endif ?>
      <?php if(!empty($summary['pickup'])): ?><div class="flex justify-between"><span>Requested time</span><b class="text-ink"><?=e($summary['pickup'])?></b></div><?php endif ?>
      <div class="flex justify-between"><span>Payment</span><b class="text-ink"><?=e($summary['pay']??'')?> · <?=money($summary['total']??0)?></b></div>
    </div>
    <?php endif ?>
    <div class="flex flex-wrap justify-center gap-3 mt-7">
      <a href="<?=BASE?>/orders.php?<?=$q?>" class="<?=BTN?>">Track my order</a>
      <a href="<?=BASE?>/ticket.php?<?=$q?>" class="nav-action px-5 py-2.5 rounded-full border border-line bg-white font-medium hover:bg-soft">Download ticket</a>
      <a href="<?=BASE?>/menu.php" class="nav-action px-5 py-2.5 rounded-full border border-line bg-white font-medium hover:bg-soft">Browse menu again</a>
    </div>
  </div>
</div>
<script>
(function(){
  if(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var box=document.getElementById('order-celebrate');
  if(!box) return;
  var colors=['#EFA1C4','#C978A1','#F59E0B','#34D399','#F472B6','#FBBF24'];
  for(var i=0;i<22;i++){
    var c=document.createElement('span');
    c.className='confetti-piece';
    c.style.left=(6+Math.random()*88)+'%';
    c.style.top=(Math.random()*20)+'%';
    c.style.background=colors[i%colors.length];
    c.style.animationDelay=(Math.random()*0.6)+'s';
    c.style.borderRadius=(i%2===0?'999px':'3px');
    box.appendChild(c);
  }
})();
</script>
<?php foot();
