<?php require 'includes/layout.php';
$u=user();
$d=db();

// Handle customer actions: cancel pending order, one-click reorder, or submit star feedback
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=(string)($_POST['act']??'');
  $oid=(int)($_POST['order_id']??0);
  $tok=trim((string)($_POST['token']??''));

  if($act==='reorder'){
    $s=$d->prepare('SELECT * FROM orders WHERE id=? LIMIT 1'); $s->execute([$oid]); $ord=$s->fetch();
    $allowed=$ord && (
      ($u && (in_array($u['role'],['admin','server'],true) || (int)$ord['customer_id']===(int)$u['id'])) ||
      ($tok && $ord['lookup_token'] && hash_equals($ord['lookup_token'],$tok)) ||
      (!empty($_SESSION['guest_orders'][$ord['order_no']]) && $ord['lookup_token'] && hash_equals($ord['lookup_token'],$_SESSION['guest_orders'][$ord['order_no']]))
    );
    if(!$allowed){ flash('Could not reorder that ticket.','err'); go('orders.php'); }
    $its=$d->prepare('SELECT oi.*, p.available, p.stock_qty, p.price current_price FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?');
    $its->execute([$oid]);
    cart_raw();
    $added=0; $skipped=0;
    foreach($its->fetchAll() as $it){
      if(!$it['available'] || ($it['stock_qty']!==null && (int)$it['stock_qty']<=0)){ $skipped++; continue; }
      $optText=(string)($it['options_text']??'');
      $optData=json_decode((string)($it['options_json']??''),true);
      if(!is_array($optData)) $optData=[];
      $extra=max(0.0, round((float)$it['price'] - (float)$it['current_price'], 2));
      $key=cart_line_key((int)$it['product_id'], $optText);
      $addQty=min(20, max(1,(int)$it['qty']));
      if(isset($_SESSION['cart'][$key])) $_SESSION['cart'][$key]['qty']=min(20,$_SESSION['cart'][$key]['qty']+$addQty);
      else $_SESSION['cart'][$key]=['product_id'=>(int)$it['product_id'],'qty'=>$addQty,'options'=>$optText,'extra'=>$extra,'options_data'=>$optData];
      $added++;
    }
    if($added){
      flash("Added $added item(s) from {$ord['order_no']} to your cart!".($skipped?" ($skipped sold-out item(s) skipped)":''));
      go('cart.php');
    }
    flash('None of the items from that order are currently available.','err');
    go('orders.php');
  }

  if($act==='feedback'){
    $rating=max(1,min(5,(int)($_POST['rating']??5)));
    $comment=substr(trim((string)($_POST['comment']??'')),0,300);
    $s=$d->prepare('SELECT * FROM orders WHERE id=? LIMIT 1'); $s->execute([$oid]); $ord=$s->fetch();
    $allowed=$ord && $ord['status']==='completed' && (
      ($u && (int)$ord['customer_id']===(int)$u['id']) ||
      ($tok && $ord['lookup_token'] && hash_equals($ord['lookup_token'],$tok)) ||
      (!empty($_SESSION['guest_orders'][$ord['order_no']]) && $ord['lookup_token'] && hash_equals($ord['lookup_token'],$_SESSION['guest_orders'][$ord['order_no']]))
    );
    if($allowed){
      $d->prepare('INSERT INTO order_feedback(order_id,user_id,rating,comment) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment)')
        ->execute([$oid, $u['id']??null, $rating, $comment?:null]);
      flash('Thank you for rating your order! ★');
    } else {
      flash('Could not save feedback for that order.','err');
    }
    $redir='orders.php';
    if(!empty($_POST['return_order'])) $redir.='?order='.rawurlencode($_POST['return_order']).($tok?'&token='.rawurlencode($tok):'');
    go($redir);
  }

  if($act==='cancel'){
    $pdo=$d;
    $pdo->beginTransaction();
    try{
      $s=$pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');
      $s->execute([$oid]);
      $ord=$s->fetch();
      $allowed=false;
      if($ord){
        if($u && (in_array($u['role'],['admin','server'],true) || (int)$ord['customer_id']===(int)$u['id'])) $allowed=true;
        elseif($tok && $ord['lookup_token'] && hash_equals($ord['lookup_token'],$tok)) $allowed=true;
        elseif(!empty($_SESSION['guest_orders'][$ord['order_no']]) && $ord['lookup_token'] && hash_equals($ord['lookup_token'],$_SESSION['guest_orders'][$ord['order_no']])) $allowed=true;
      }
      if(!$ord || !$allowed){
        $pdo->rollBack();
        flash('You are not authorized to cancel that order.','err');
      } elseif($ord['status']!=='pending'){
        $pdo->rollBack();
        flash('Only pending orders can be cancelled. Please ask our counter staff for help.','err');
      } else {
        $reasonChoice=substr(trim((string)($_POST['reason']??'')),0,170);
        $rejectReason=$reasonChoice!=='' ? 'Cancelled by customer: '.$reasonChoice : 'Cancelled by customer';
        $pdo->prepare("UPDATE orders SET status='cancelled', reject_reason=? WHERE id=?")->execute([$rejectReason,$oid]);
        restore_order_stock($pdo,$oid);
        $pdo->commit();
        log_act("order {$ord['order_no']}: $rejectReason");
        flash("Order {$ord['order_no']} has been cancelled.");
      }
    }catch(PDOException $x){
      $pdo->rollBack();
      flash('Could not cancel order.','err');
    }
    $redir='orders.php';
    if(!empty($_POST['return_order'])){
      $redir.='?order='.rawurlencode($_POST['return_order']).($tok?'&token='.rawurlencode($tok):'');
    }
    go($redir);
  }
}

$lookup=trim((string)($_GET['order']??''));
$token=trim((string)($_GET['token']??''));
$nickCheck=trim((string)($_GET['nickname']??''));
$found=null;
$items=[];
$lookupError=null;

if($lookup){
  // Rate-limit public order lookup attempts (10 per 5 minutes per session)
  $now=time();
  $_SESSION['lookup_hits']=array_values(array_filter($_SESSION['lookup_hits']??[], fn($t)=>$now-$t<300));
  $hasSessionToken=!empty($_SESSION['guest_orders'][$lookup]);
  if(!$u && !$token && !$hasSessionToken && count($_SESSION['lookup_hits'])>=10){
    $lookupError='Too many lookup attempts. Please wait a few minutes and try again.';
  } else {
    $s=$d->prepare('SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_no=? LIMIT 1');
    $s->execute([$lookup]);
    $cand=$s->fetch();
    if($cand){
      $ok=false;
      if($u && (in_array($u['role'],['admin','server'],true) || (int)$cand['customer_id']===(int)$u['id'])) $ok=true;
      elseif($token && $cand['lookup_token'] && hash_equals($cand['lookup_token'],$token)) $ok=true;
      elseif($hasSessionToken && $cand['lookup_token'] && hash_equals($cand['lookup_token'],$_SESSION['guest_orders'][$lookup])) $ok=true;
      elseif($nickCheck!=='' && strcasecmp($nickCheck, order_display_name($cand))===0) $ok=true;

      if($ok){
        $found=$cand;
        if($found['lookup_token']) $_SESSION['guest_orders'][$found['order_no']]=$found['lookup_token'];
        $i=$d->prepare('SELECT oi.*,p.image FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?');
        $i->execute([$found['id']]);
        $items=$i->fetchAll();
      } else {
        $_SESSION['lookup_hits'][]=$now;
        $lookupError='Enter the nickname used for this order (or open the tracking link from your order confirmation) to view it.';
      }
    } else {
      $_SESSION['lookup_hits'][]=$now;
      $lookupError='We could not find that order ID. Please check your ticket and try again.';
    }
  }
}

$os=[];
if($u && !$lookup){
  $s=$d->prepare('SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.customer_id=? ORDER BY o.id DESC');
  $s->execute([$u['id']]);
  $os=$s->fetchAll();
} elseif(!$u && !$lookup && !empty($_SESSION['guest_orders'])){
  $gNos=array_keys($_SESSION['guest_orders']);
  $in=implode(',',array_fill(0,count($gNos),'?'));
  $s=$d->prepare("SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_no IN ($in) ORDER BY o.id DESC");
  $s->execute($gNos);
  foreach($s->fetchAll() as $cand){
    $tok=(string)($_SESSION['guest_orders'][$cand['order_no']]??'');
    if($tok!=='' && !empty($cand['lookup_token']) && hash_equals((string)$cand['lookup_token'],$tok)){
      $os[]=$cand;
    }
  }
}

$trackedList=$found ? [$found] : $os;
$pollState=array_map(fn($o)=>['id'=>(int)$o['id'],'status'=>$o['status'],'pay'=>$o['payment_status'],'rider'=>$o['rider_name']??''],$trackedList);
$pollHash=md5(json_encode($pollState));
if(isset($_GET['poll'])){
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['hash'=>$pollHash,'count'=>count($trackedList)]);
  exit;
}

$flowBase=['pending'=>'Pending','confirmed'=>'Accepted','preparing'=>'Preparing','ready'=>'Ready','completed'=>'Completed'];

function show_order(array $o, array $items, array $flowBase, array $unusedKeys=[], bool $isLookup=false){
  $flow=$o['order_type']==='delivery'
    ? ['pending'=>'Pending','confirmed'=>'Accepted','preparing'=>'Preparing','ready'=>'Ready','out_for_delivery'=>'Out for Delivery','completed'=>'Delivered']
    : $flowBase;
  $flowKeys=array_keys($flow);
  $step=array_search($o['status'],$flowKeys,true);
  $label=$flow[$o['status']]??ucwords(str_replace('_',' ',$o['status']));
  $tok=$o['lookup_token']??'';
  $ticketUrl=BASE.'/ticket.php?order='.rawurlencode($o['order_no']).($tok?'&token='.rawurlencode($tok):'');
  $isLive=in_array($o['status'],['pending','confirmed','preparing','ready','out_for_delivery'],true);
  ?>
<div data-reveal class="<?=card('p-4 sm:p-5 mb-4')?>">
  <div class="flex items-start justify-between flex-wrap gap-2">
    <div class="min-w-0">
      <b class="text-lg break-all"><?=e($o['order_no'])?></b>
      <div class="text-sm text-mute truncate">For <?=e(order_display_name($o))?><?php if(!empty($o['table_no'])): ?> · <?=e($o['table_no'])?><?php endif ?></div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <a href="<?=$ticketUrl?>" class="text-xs font-semibold text-[#C978A1] hover:underline">Download ticket</a>
      <span class="inline-flex items-center gap-1.5 text-sm px-3 py-1 rounded-full whitespace-nowrap font-medium <?=$o['status']==='cancelled'?'bg-red-100 text-red-700':'bg-soft'?>"><?php if($isLive): ?><span class="live-dot"></span><?php endif ?><?=$label?></span>
    </div>
  </div>
  <div class="text-xs text-mute mt-2">
    <?=date('M j, g:i A',strtotime($o['created_at']))?> · <?=e($o['order_type'])?> · <?=e($o['payment_method'])?> (<?=e($o['payment_status'])?>)
    <?php if(!empty($o['pickup_time'])): ?> · <span class="inline-flex items-center gap-1"><?=icon('clock','w-3.5 h-3.5 text-[#C978A1]')?> <?=e($o['pickup_time'])?></span><?php endif ?>
    <?php if(!empty($o['payment_ref'])): ?> · Ref: <?=e($o['payment_ref'])?><?php endif ?>
  </div>
  <?php if(!empty($o['delivery_address'])): ?>
  <div class="text-xs bg-sky-50 border border-sky-200 text-sky-900 rounded-xl px-3 py-2 mt-2 flex items-center gap-2">
    <?=icon('bike','w-4 h-4 text-sky-700')?> <span><b>Delivery:</b> <?=e($o['delivery_address'])?><?php if(!empty($o['rider_name'])): ?> · Rider: <b><?=e($o['rider_name'])?></b><?php endif ?></span>
  </div>
  <?php endif ?>
  <?php if($step!==false): ?>
  <div class="flex gap-1.5 my-3.5"><?php foreach($flowKeys as $k=>$f): ?><div class="flex-1 h-2 rounded-full transition-all duration-500 <?=$k<=$step?'bg-gradient-to-r from-brand to-[#C978A1]':'bg-soft'?>"></div><?php endforeach ?></div>
  <?php endif ?>
  <div class="mt-4 space-y-2">
    <?php foreach($items as $x): ?>
    <div class="flex items-center gap-3 rounded-2xl bg-light p-2">
      <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl"><?=img($x,'h-full w-full object-cover')?></div>
      <div class="min-w-0 flex-1">
        <div class="truncate text-sm font-medium"><?=e($x['product_name'])?></div>
        <?php if(!empty($x['options_text'])): ?><div class="text-xs text-[#C978A1]"><?=e($x['options_text'])?></div><?php endif ?>
        <div class="text-xs text-mute"><?=$x['qty']?> × <?=money($x['price'])?></div>
      </div>
      <b class="text-sm"><?=money($x['qty']*$x['price'])?></b>
    </div>
    <?php endforeach ?>
  </div>
  <?php if((float)($o['delivery_fee']??0)>0): ?>
  <div class="text-xs text-mute mt-2 text-right">Delivery fee: <?=money($o['delivery_fee'])?></div>
  <?php endif ?>
  <?php if(!empty($o['promo_code']) || (float)$o['discount']>0 || (int)($o['points_redeemed']??0)>0): ?>
  <div class="text-xs text-green-700 mt-1 text-right">Discount<?=!empty($o['promo_code'])?' ('.e($o['promo_code']).')':''?><?=!empty($o['points_redeemed'])?' · '.(int)$o['points_redeemed'].' pts':''?>: −<?=money($o['discount'])?></div>
  <?php endif ?>
  <?php if($o['reject_reason']): ?><p class="text-sm text-red-700 mt-2">Reason: <?=e($o['reject_reason'])?></p><?php endif ?>
  <div class="flex flex-wrap items-center justify-between gap-3 mt-4 pt-3 border-t border-line">
    <div class="flex items-center gap-3">
      <form method="post">
        <?=csrf()?>
        <input type="hidden" name="act" value="reorder">
        <input type="hidden" name="order_id" value="<?=$o['id']?>">
        <input type="hidden" name="token" value="<?=e($tok)?>">
        <button class="inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-semibold hover:bg-soft transition"><?=icon('rotate-ccw','w-3.5 h-3.5 text-[#C978A1]')?> Order again</button>
      </form>
      <?php if($o['status']==='pending'): ?>
      <button type="button"
        data-open-cancel
        data-order-id="<?=$o['id']?>"
        data-order-no="<?=e($o['order_no'])?>"
        data-order-total="<?=e(money($o['total']))?>"
        data-order-token="<?=e($tok)?>"
        data-return-order="<?=$isLookup?e($o['order_no']):''?>"
        class="inline-flex items-center gap-1.5 rounded-xl border border-red-200 bg-red-50/70 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100 transition">
        <?=icon('x-circle','w-3.5 h-3.5')?> Cancel order
      </button>
      <?php endif ?>
    </div>
    <div class="font-semibold text-right"><?=money($o['total'])?></div>
  </div>
  <?php if($o['status']==='completed'):
    $fbStmt=db()->prepare('SELECT rating,comment FROM order_feedback WHERE order_id=? LIMIT 1');
    $fbStmt->execute([$o['id']]);
    $fb=$fbStmt->fetch();
  ?>
  <div class="mt-3 pt-3 border-t border-dashed border-line">
    <?php if($fb): ?>
    <div class="flex items-center justify-between gap-2 text-xs">
      <span class="font-semibold text-amber-500"><?=str_repeat('★',(int)$fb['rating']).str_repeat('☆',5-(int)$fb['rating'])?></span>
      <span class="text-mute"><?=!empty($fb['comment']) ? '“'.e($fb['comment']).'”' : 'Thanks for your rating!'?></span>
    </div>
    <?php else: ?>
    <form method="post" class="flex flex-wrap items-center gap-2 text-xs">
      <?=csrf()?>
      <input type="hidden" name="act" value="feedback">
      <input type="hidden" name="order_id" value="<?=$o['id']?>">
      <input type="hidden" name="token" value="<?=e($tok)?>">
      <?php if($isLookup): ?><input type="hidden" name="return_order" value="<?=e($o['order_no'])?>"><?php endif ?>
      <span class="font-medium text-mute">Rate your order:</span>
      <select name="rating" class="<?=INP?> !py-1 !px-2.5 text-xs w-auto">
        <option value="5">★★★★★ (5)</option>
        <option value="4">★★★★☆ (4)</option>
        <option value="3">★★★☆☆ (3)</option>
        <option value="2">★★☆☆☆ (2)</option>
        <option value="1">★☆☆☆☆ (1)</option>
      </select>
      <input name="comment" maxlength="300" placeholder="Quick feedback (optional)…" class="<?=INP?> !py-1 !px-3 text-xs flex-1 min-w-[10rem]">
      <button class="<?=BTN?> !py-1 !px-3.5 text-xs">Send</button>
    </form>
    <?php endif ?>
  </div>
  <?php endif ?>
</div>
<?php }

head('My Orders',true); ?>
<div class="mx-auto max-w-4xl">
  <div class="mb-6"><p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">Order tracking</p><h1 class="mt-1 text-3xl font-semibold">My orders</h1><p class="mt-1 text-sm text-mute">Enter your order ID and nickname to check the latest status.</p></div>
  <form method="get" class="<?=card('p-4 mb-5')?> grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
    <input class="<?=INP?>" name="order" value="<?=e($lookup)?>" placeholder="Order ID, e.g. ALEX-4821" required>
    <input class="<?=INP?>" name="nickname" value="<?=e($nickCheck)?>" placeholder="Serving nickname (for guest lookup)">
    <button class="<?=BTN?>">Check order</button>
  </form>
  <?php if($lookupError): ?><div class="rounded-2xl bg-red-100 text-red-800 px-4 py-3 mb-4 text-sm"><?=e($lookupError)?></div><?php endif;
  if($found){ show_order($found,$items,$flowBase,[],true); }
  if(($u || $os) && !$lookup): ?>
    <h2 class="mb-3 font-medium"><?=$u ? 'Your recent orders' : 'Your orders on this device'?></h2>
    <?php if(!$os): ?><div class="<?=card('p-10 text-center text-mute')?>">No orders yet.</div><?php endif;
    foreach($os as $o){
      $i=$d->prepare('SELECT oi.*,p.image FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?');
      $i->execute([$o['id']]);
      show_order($o,$i->fetchAll(),$flowBase,[],false);
    }
  endif; ?>
</div>
<!-- Cancel Order Confirmation Modal -->
<div id="cancel-order-modal" class="modal-backdrop fixed inset-0 z-50 hidden items-center justify-center bg-[#271E24]/50 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="cancel-modal-title">
  <div class="modal-panel w-full max-w-md rounded-2xl bg-white border border-line p-6 editorial-shadow">
    <div class="flex items-start justify-between gap-3 pb-4 border-b border-line/70">
      <div class="flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 border border-red-200 text-red-600 shrink-0"><?=icon('alert-triangle','w-5 h-5')?></span>
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-red-600">Cancel Pending Order</p>
          <h2 id="cancel-modal-title" class="editorial-display text-2xl text-ink leading-tight mt-0.5">Cancel this order?</h2>
        </div>
      </div>
      <button type="button" id="cancel-modal-close" class="rounded-lg p-1.5 text-mute hover:bg-soft hover:text-ink transition" aria-label="Close"><?=icon('x','w-4 h-4')?></button>
    </div>

    <div class="py-4 space-y-4">
      <div class="rounded-xl bg-light border border-line/80 p-3.5 flex items-center justify-between text-sm">
        <div>
          <p class="text-[11px] uppercase tracking-wider text-mute">Order</p>
          <b id="cm-order-no" class="text-ink">—</b>
        </div>
        <div class="text-right">
          <p class="text-[11px] uppercase tracking-wider text-mute">Total</p>
          <b id="cm-order-total" class="text-[#C978A1]">—</b>
        </div>
      </div>

      <p class="text-xs leading-5 text-mute">This order hasn’t been started yet. Cancelling will immediately release your reserved drinks &amp; pastries back to the counter.</p>

      <div>
        <p class="text-xs font-semibold uppercase tracking-wider text-mute mb-2">Reason <span class="font-normal normal-case">(optional)</span></p>
        <div class="grid grid-cols-2 gap-2 text-xs">
          <?php foreach(['Changed my mind','Ordered wrong item','Wait time too long','Duplicate order'] as $rLabel): ?>
          <label class="opt-chip flex items-center gap-2 rounded-xl border border-line px-3 py-2 cursor-pointer hover:bg-soft transition">
            <input type="radio" name="cancel_reason_choice" value="<?=e($rLabel)?>" class="accent-[#C978A1]">
            <span><?=e($rLabel)?></span>
          </label>
          <?php endforeach ?>
        </div>
      </div>
    </div>

    <form id="cancel-order-form" method="post" data-overlay-title="Cancelling order…" data-overlay-sub="Restoring items to the counter." data-overlay-delay="380" class="flex items-center justify-end gap-2.5 pt-4 border-t border-line/70">
      <?=csrf()?>
      <input type="hidden" name="act" value="cancel">
      <input type="hidden" name="order_id" id="cm-order-id" value="">
      <input type="hidden" name="token" id="cm-order-token" value="">
      <input type="hidden" name="return_order" id="cm-return-order" value="">
      <input type="hidden" name="reason" id="cm-cancel-reason" value="">
      <button type="button" id="cancel-modal-keep" class="nav-action rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-medium text-ink hover:bg-soft">Keep Order</button>
      <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-red-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-red-700 transition shadow-sm"><?=icon('x-circle','w-4 h-4')?> Yes, Cancel Order</button>
    </form>
  </div>
</div>

<script>
(function(){
  var modal=document.getElementById('cancel-order-modal');
  if(modal && modal.parentElement !== document.body) document.body.appendChild(modal);
  var noEl=document.getElementById('cm-order-no');
  var totEl=document.getElementById('cm-order-total');
  var idEl=document.getElementById('cm-order-id');
  var tokEl=document.getElementById('cm-order-token');
  var retEl=document.getElementById('cm-return-order');
  var reasonEl=document.getElementById('cm-cancel-reason');

  function closeCancelModal(){
    if(!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow='';
  }

  document.querySelectorAll('[data-open-cancel]').forEach(function(btn){
    btn.addEventListener('click',function(){
      if(!modal) return;
      noEl.textContent=btn.dataset.orderNo||'—';
      totEl.textContent=btn.dataset.orderTotal||'—';
      idEl.value=btn.dataset.orderId||'';
      tokEl.value=btn.dataset.orderToken||'';
      retEl.value=btn.dataset.returnOrder||'';
      if(reasonEl) reasonEl.value='';
      modal.querySelectorAll('input[name="cancel_reason_choice"]').forEach(function(r){ r.checked=false; });
      modal.classList.remove('hidden');
      modal.classList.add('flex');
      document.body.style.overflow='hidden';
      if(window.refreshCafeIcons) window.refreshCafeIcons();
    });
  });

  if(modal && reasonEl){
    modal.querySelectorAll('input[name="cancel_reason_choice"]').forEach(function(r){
      r.addEventListener('change',function(){ if(r.checked) reasonEl.value=r.value; });
    });
  }

  var closeBtn=document.getElementById('cancel-modal-close');
  var keepBtn=document.getElementById('cancel-modal-keep');
  if(closeBtn) closeBtn.addEventListener('click', closeCancelModal);
  if(keepBtn) keepBtn.addEventListener('click', closeCancelModal);
  if(modal) modal.addEventListener('click',function(e){ if(e.target===modal) closeCancelModal(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape' && modal && !modal.classList.contains('hidden')) closeCancelModal(); });

  // Smart JSON polling every 15s: only refreshes when an order's status or payment actually changes
  var currentHash=<?=json_encode($pollHash)?>;
  var hasTracked=<?=count($trackedList)>0?'true':'false'?>;
  if(hasTracked){
    var pollUrl=window.location.pathname+(window.location.search?window.location.search+'&poll=1':'?poll=1');
    setInterval(function(){
      fetch(pollUrl,{cache:'no-store'})
        .then(function(r){ return r.ok ? r.json() : null; })
        .then(function(data){
          if(!data || data.hash===currentHash) return;
          var a=document.activeElement;
          if(a && (a.tagName==='INPUT'||a.tagName==='TEXTAREA'||a.tagName==='SELECT')) return;
          if(modal && !modal.classList.contains('hidden')) return;
          window.location.reload();
        })
        .catch(function(){});
    }, 15000);
  }
})();
</script>
<?php foot();
