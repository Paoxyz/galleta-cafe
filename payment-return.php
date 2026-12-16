<?php require 'includes/layout.php';
$orderNo=trim((string)($_GET['order']??''));
if($orderNo===''){http_response_code(400);exit('Order ID is required.');}
$s=db()->prepare('SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_no=? LIMIT 1');
$s->execute([$orderNo]);
$order=$s->fetch();
if(!$order){http_response_code(404);exit('Order not found.');}
$current=user();
$token=(string)($_SESSION['guest_orders'][$orderNo]??'');
$allowed=($current&&in_array($current['role'],['admin','server'],true))
  ||($current&&(int)$order['customer_id']===(int)$current['id'])
  ||($token!==''&&!empty($order['lookup_token'])&&hash_equals((string)$order['lookup_token'],$token));
if(!$allowed){http_response_code(403);exit('Valid order tracking link or account login required.');}
$trackingUrl=BASE.'/orders.php?order='.rawurlencode($orderNo).($token!==''?'&token='.rawurlencode($token):'');
$ticketUrl=BASE.'/ticket.php?order='.rawurlencode($orderNo).($token!==''?'&token='.rawurlencode($token):'');
head('Payment status'); ?>
<section class="<?=card('mx-auto max-w-xl p-6 sm:p-8 text-center')?>">
  <?php if($order['payment_status']==='paid'): ?>
    <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-green-50 border border-green-200 text-green-700"><?=icon('check','w-6 h-6')?></div>
    <h1 class="font-display text-2xl font-semibold">Payment confirmed</h1>
    <p class="mt-2 text-sm text-mute">Your payment for order <b><?=e($orderNo)?></b> has been confirmed.</p>
  <?php else: ?>
    <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-50 border border-amber-200 text-amber-700"><?=icon('clock','w-6 h-6')?></div>
    <h1 class="font-display text-2xl font-semibold"><?=isset($_GET['cancel'])?'Payment not completed':'Confirming your payment'?></h1>
    <p class="mt-2 text-sm leading-6 text-mute"><?=isset($_GET['cancel'])?'You left checkout before completing payment. Your order remains unpaid.':'PayMongo is confirming your payment. The order status will update automatically when the signed payment notification arrives.'?></p>
    <p class="mt-3 text-xs text-mute">Order <b><?=e($orderNo)?></b> · <?=money($order['total'])?></p>
  <?php endif ?>
  <div class="mt-6 flex flex-wrap justify-center gap-2">
    <a class="<?=BTN?>" href="<?=e($trackingUrl)?>">Track order</a>
    <a class="rounded-full border border-line bg-white px-5 py-2.5 text-sm font-medium hover:bg-soft" href="<?=e($ticketUrl)?>">Download ticket</a>
  </div>
</section>
<?php foot();
