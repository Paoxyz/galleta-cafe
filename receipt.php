<?php
require 'includes/layout.php'; require_role(['server','admin']);
$no=trim((string)($_GET['order']??''));
if(!$no){ http_response_code(400); die('Order ID is required.'); }
$s=db()->prepare('SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_no=? LIMIT 1');
$s->execute([$no]);
$o=$s->fetch();
if(!$o){ http_response_code(404); die('Order not found.'); }
$i=db()->prepare('SELECT * FROM order_items WHERE order_id=?');
$i->execute([$o['id']]);
$items=$i->fetchAll();
$nickname=order_display_name($o);
$cleanNotes=order_clean_notes($o);
$cafeName=setting('cafe_name','Galleta Café');
head('Receipt'); ?>
<style>
@media print{body{background:#fff!important}.no-print{display:none!important}main{padding:0!important;max-width:none!important}.receipt{border:0!important;box-shadow:none!important;width:80mm!important;margin:0 auto!important}}
.receipt{max-width:23rem;margin:0 auto}
</style>
<div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3"><a href="<?=BASE?>/server/board.php" class="text-sm font-semibold text-[#C978A1]">← Back to order board</a><button type="button" onclick="window.print()" class="<?=BTN?>">Print receipt</button></div>
<article class="<?=card('receipt p-6')?>">
  <div class="text-center border-b border-dashed border-line pb-4">
    <img src="<?=BASE?>/assets/images/logo/logo.jpg" class="mx-auto h-16 w-16 rounded-full object-cover" alt="<?=e($cafeName)?>">
    <h1 class="mt-2 text-xl font-semibold"><?=e($cafeName)?></h1>
    <p class="text-xs text-mute"><?=e(setting('tagline','Fresh coffee, sweet bites, cozy moments.'))?></p>
  </div>
  <div class="border-b border-dashed border-line py-4 text-sm space-y-1">
    <div class="flex justify-between gap-3"><span>Order</span><b><?=e($o['order_no'])?></b></div>
    <div class="flex justify-between gap-3"><span>Nickname</span><b><?=e($nickname)?></b></div>
    <div class="flex justify-between gap-3"><span>Date</span><span><?=date('M j, Y g:i A',strtotime($o['created_at']))?></span></div>
    <div class="flex justify-between gap-3"><span>Type</span><span><?=e($o['order_type'])?><?php if(!empty($o['table_no'])): ?> · <?=e($o['table_no'])?><?php endif ?></span></div>
    <?php if(!empty($o['delivery_address'])): ?><div class="flex justify-between gap-3"><span>Address</span><span class="text-right"><?=e($o['delivery_address'])?></span></div><?php endif ?>
    <?php if(!empty($o['rider_name'])): ?><div class="flex justify-between gap-3"><span>Rider</span><span><?=e($o['rider_name'])?></span></div><?php endif ?>
    <?php if(!empty($o['pickup_time'])): ?><div class="flex justify-between gap-3"><span>Pickup</span><span><?=e($o['pickup_time'])?></span></div><?php endif ?>
  </div>
  <div class="border-b border-dashed border-line py-4">
    <?php foreach($items as $x): ?>
    <div class="py-1 text-sm">
      <div class="flex justify-between gap-3"><span><?=$x['qty']?> × <?=e($x['product_name'])?></span><span><?=money($x['price']*$x['qty'])?></span></div>
      <?php if(!empty($x['options_text'])): ?><div class="text-xs text-mute pl-3"><?=e($x['options_text'])?></div><?php endif ?>
    </div>
    <?php endforeach ?>
  </div>
  <div class="space-y-1 py-4 text-sm">
    <div class="flex justify-between"><span>Subtotal</span><span><?=money($o['subtotal'])?></span></div>
    <?php if((float)$o['discount']>0): ?><div class="flex justify-between"><span>Discount<?=!empty($o['promo_code'])?' ('.e($o['promo_code']).')':''?><?=!empty($o['points_redeemed'])?' · '.(int)$o['points_redeemed'].' pts':''?></span><span>−<?=money($o['discount'])?></span></div><?php endif ?>
    <div class="flex justify-between"><span>Service charge</span><span><?=money($o['service_charge'])?></span></div>
    <div class="flex justify-between"><span>Tax</span><span><?=money($o['tax'])?></span></div>
    <?php if((float)($o['delivery_fee']??0)>0): ?><div class="flex justify-between"><span>Delivery fee</span><span><?=money($o['delivery_fee'])?></span></div><?php endif ?>
    <div class="mt-2 flex justify-between border-t border-line pt-2 text-lg font-semibold"><span>Total</span><span><?=money($o['total'])?></span></div>
    <div class="flex justify-between pt-1 text-xs text-mute"><span>Payment</span><span><?=e($o['payment_method'])?> · <?=e($o['payment_status'])?></span></div>
    <?php if(!empty($o['cash_tendered'])): ?><div class="flex justify-between text-xs text-mute"><span>Cash tendered</span><span><?=money($o['cash_tendered'])?></span></div><?php endif ?>
    <?php if($o['change_due']!==null): ?><div class="flex justify-between text-xs font-semibold"><span>Change due</span><span><?=money($o['change_due'])?></span></div><?php endif ?>
    <?php if(!empty($o['payment_ref'])): ?><div class="flex justify-between text-xs text-mute"><span>Reference</span><span><?=e($o['payment_ref'])?></span></div><?php endif ?>
  </div>
  <?php if($cleanNotes!==''): ?><div class="border-t border-dashed border-line pt-3 text-xs"><b>Notes</b><p class="mt-1 whitespace-pre-line text-mute"><?=e($cleanNotes)?></p></div><?php endif ?>
  <p class="border-t border-dashed border-line pt-4 text-center text-xs text-mute">Thank you for visiting <?=e($cafeName)?>.</p>
</article>
<?php foot();
