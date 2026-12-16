<?php require 'includes/layout.php';
if (time() - (int)($_SESSION['last_expiry_run'] ?? 0) >= 60) {
  $_SESSION['last_expiry_run'] = time();
  expire_abandoned_online_orders(db(), 30);
}
$loaded=cart_load_items(true);
$items=$loaded['items'];
if(!$items){
  flash($loaded['removed'] ? 'All items in your cart are currently sold out.' : 'Your cart is empty.','err');
  go('cart.php');
}
$u=user();
$availablePoints=$u ? user_points((int)$u['id']) : 0;
$sub=$loaded['subtotal'];
$promoCode=strtoupper(trim((string)($_POST['promo_code']??$_SESSION['promo_code']??'')));
$promoResult=find_valid_promo($promoCode,$sub);
$promoDiscount=$promoResult['discount'];
$promoError=$promoResult['error'];
$promoApplied=$promoResult['promo'] ? $promoResult['promo']['code'] : null;

// Cap loyalty points at 20% of subtotal AND combined (coupon + points) at 30% of subtotal
$maxPointsOnly = (int)floor(round($sub * 0.20, 2));
$maxCombinedLeft = (int)floor(max(0.0, round($sub * 0.30, 2) - $promoDiscount));
$maxRedeemable = $u ? max(0, min($availablePoints, $maxPointsOnly, $maxCombinedLeft)) : 0;
$redeemPts=0;
if($u){
  if($_SERVER['REQUEST_METHOD']==='POST'){
    if(isset($_POST['redeem_points'])){
      $_SESSION['redeem_points']=max(0, min($maxRedeemable, (int)($_POST['points_to_use'] ?? $maxRedeemable)));
    } elseif(($_POST['act']??'')!=='apply_promo') {
      unset($_SESSION['redeem_points']);
    }
  }
  if(!empty($_SESSION['redeem_points'])){
    $redeemPts=max(0, min($maxRedeemable, (int)$_SESSION['redeem_points']));
  }
}
$discount=round($promoDiscount + $redeemPts, 2);

$afterDiscount=max(0.0,round($sub-$discount,2));
$svc=round($afterDiscount*(float)setting('service_rate',0)/100,2);
$tax=round(($afterDiscount+$svc)*(float)setting('tax_rate',0)/100,2);
$baseDeliveryFee=max(0.0,(float)setting('delivery_fee',50));
$selectedType=$_POST['type'] ?? (!empty($_SESSION['table_no']) ? 'dine-in' : 'dine-in');
$deliveryFee=$selectedType==='delivery' ? $baseDeliveryFee : 0.0;
$total=round($afterDiscount+$svc+$tax+$deliveryFee,2);
$pointsToEarn=$u ? (int)floor($total / 20) : 0;
$methods=array_values(array_filter(array_map('trim',explode(',',setting('payment_methods','Cash,GCash,Card')))));
if(!$methods) $methods=['Cash'];
$gcashDetails=setting('gcash_details','');
$paymongoConfigured=paymongo_is_configured();

$defaultNick=$_POST['nickname'] ?? ($u['name'] ?? '');
$defaultType=$selectedType;
$defaultTable=$_POST['table_no'] ?? ($_SESSION['table_no'] ?? '');
$defaultAddr=$_POST['delivery_address'] ?? '';
$defaultPay=$_POST['pay'] ?? $methods[0];
$defaultRef=$_POST['payment_ref'] ?? '';

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  if(($_POST['act']??'')==='apply_promo'){
    if($promoCode===''){ unset($_SESSION['promo_code']); flash('Promo code cleared.'); }
    elseif($promoError){ unset($_SESSION['promo_code']); flash($promoError,'err'); }
    else { $_SESSION['promo_code']=$promoApplied; flash("Promo $promoApplied applied! You save ".money($promoDiscount).'.'); }
    go('checkout.php');
  }

  $type=in_array($_POST['type']??'',['dine-in','takeaway','delivery'],true)?$_POST['type']:'dine-in';
  $tableNo=$type==='dine-in' ? substr(trim((string)($_POST['table_no']??'')),0,20) : '';
  $deliveryAddr=$type==='delivery' ? substr(trim((string)($_POST['delivery_address']??'')),0,255) : '';
  $deliveryFee=$type==='delivery' ? $baseDeliveryFee : 0.0;
  $total=round($afterDiscount+$svc+$tax+$deliveryFee,2);
  $pickupTime=substr(trim((string)($_POST['pickup_time']??'')),0,40);
  if($pickupTime==='ASAP') $pickupTime='';
  $pm=in_array($_POST['pay']??'',$methods,true)?$_POST['pay']:$methods[0];
  $payRef=substr(trim((string)($_POST['payment_ref']??'')),0,80);
  $nickname=substr(trim((string)($_POST['nickname']??'')),0,80);

  // Pending order spam guard: max 3 unpaid pending orders at once per customer or guest session
  $pendingCount = 0;
  if ($u) {
    $ps = db()->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status = 'pending' AND payment_status = 'unpaid'");
    $ps->execute([$u['id']]);
    $pendingCount = (int)$ps->fetchColumn();
  } elseif (!empty($_SESSION['guest_orders'])) {
    $gNos = array_keys($_SESSION['guest_orders']);
    $in = implode(',', array_fill(0, count($gNos), '?'));
    $ps = db()->prepare("SELECT COUNT(*) FROM orders WHERE order_no IN ($in) AND status = 'pending' AND payment_status = 'unpaid'");
    $ps->execute($gNos);
    $pendingCount = (int)$ps->fetchColumn();
  }

  if(!$nickname){
    flash('Please enter a nickname so our team knows who to serve.','err');
  } elseif($pendingCount >= 3){
    flash('You already have 3 pending unpaid orders waiting for confirmation. Please wait before placing more.','err');
  } elseif(!consume_submit_token('checkout', (string)($_POST['submit_token']??''))){
    flash('Your order was already submitted. Check your orders below.','ok');
    go($u ? 'orders.php' : 'menu.php');
  } elseif($type==='delivery' && !$deliveryAddr){
    flash('Please enter your delivery address.','err');
  } elseif($promoCode!=='' && $promoError){
    flash($promoError,'err');
  } else {
    $notes=trim((string)($_SESSION['note']??''));
    $pdo=db();
    $pdo->beginTransaction();
    try{
      // Verify and decrement stock atomically
      $lockProd=$pdo->prepare('SELECT id,name,available,stock_qty FROM products WHERE id=? FOR UPDATE');
      $decStock=$pdo->prepare('UPDATE products SET stock_qty=stock_qty-?, available=IF(stock_qty-?<=0,0,available) WHERE id=?');
      $neededByProd=[];
      foreach($items as $p) $neededByProd[$p['id']]=($neededByProd[$p['id']]??0)+$p['qty'];
      ksort($neededByProd, SORT_NUMERIC); // Lock products in deterministic ID order to prevent deadlocks
      foreach($neededByProd as $pid=>$needQty){
        $lockProd->execute([$pid]);
        $row=$lockProd->fetch();
        if(!$row || !$row['available'] || ($row['stock_qty']!==null && (int)$row['stock_qty']<$needQty)){
          throw new RuntimeException('Sorry, '.($row['name']??'an item').' does not have enough stock left.');
        }
        if($row['stock_qty']!==null){
          $decStock->execute([$needQty,$needQty,$pid]);
        }
      }
      $ingredientUsages=deduct_order_ingredients($pdo,$neededByProd,$items);

      $orderNick=strtoupper(substr(preg_replace('/[^A-Za-z0-9]/','',$nickname),0,10)) ?: 'GUEST';
      do{
        $no=$orderNick.'-'.random_int(1000,9999);
        $exists=$pdo->prepare('SELECT 1 FROM orders WHERE order_no=?');
        $exists->execute([$no]);
      }while($exists->fetchColumn());

      $token=bin2hex(random_bytes(16));
      $custId=$u ? (int)$u['id'] : null;
      $guestName=$u ? ($nickname!==$u['name'] ? $nickname : null) : $nickname;

      if($custId && $redeemPts>0){
        $lockUser=$pdo->prepare('SELECT loyalty_points FROM users WHERE id=? FOR UPDATE');
        $lockUser->execute([$custId]);
        $curPts=(int)$lockUser->fetchColumn();
        if($curPts < $redeemPts) throw new RuntimeException('Not enough loyalty points available.');
        $pdo->prepare('UPDATE users SET loyalty_points = loyalty_points - ? WHERE id = ?')->execute([$redeemPts,$custId]);
      }

      if($promoApplied){
        $lockPromo=$pdo->prepare('SELECT id,max_uses,uses_count FROM promos WHERE code=? FOR UPDATE');
        $lockPromo->execute([$promoApplied]);
        $prRow=$lockPromo->fetch();
        if($prRow){
          if($prRow['max_uses']!==null && (int)$prRow['uses_count']>=(int)$prRow['max_uses']){
            throw new RuntimeException('This coupon has already been redeemed.');
          }
          $pdo->prepare('UPDATE promos SET uses_count = uses_count + 1 WHERE id=?')->execute([$prRow['id']]);
        }
      }

      $pdo->prepare('INSERT INTO orders(order_no,lookup_token,customer_id,guest_name,order_type,table_no,delivery_address,delivery_fee,pickup_time,subtotal,promo_code,discount,points_redeemed,service_charge,tax,total,payment_method,payment_ref,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$no,$token,$custId,$guestName,$type,$tableNo?:null,$deliveryAddr?:null,$deliveryFee,$pickupTime?:null,$sub,$promoApplied,$discount,$redeemPts,$svc,$tax,$total,$pm,$payRef?:null,substr($notes,0,300)]);
      $oid=(int)$pdo->lastInsertId();

      $ins=$pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,options_text,options_json,ingredient_usage_json,price,unit_cost,qty) VALUES(?,?,?,?,?,?,?,?,?)');
      foreach($items as $idx=>$p){
        $optionsJson=$p['options_data']?json_encode($p['options_data'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;
        $usageJson=!empty($ingredientUsages[$idx])?json_encode($ingredientUsages[$idx]):null;
        $ins->execute([$oid,$p['id'],$p['name'],$p['options']?:null,$optionsJson,$usageJson,$p['unit_price'],$p['cost_price']??0,$p['qty']]);
      }

      $gatewayCheckout=null;
      if(paymongo_is_configured()&&paymongo_method_types($pm)){
        $gatewayCheckout=paymongo_create_checkout($pdo,$oid);
      }

      $pdo->commit();
      unset($_SESSION['cart'],$_SESSION['note'],$_SESSION['promo_code'],$_SESSION['redeem_points']);
      $_SESSION['guest_orders'] ??= [];
      $_SESSION['guest_orders'][$no]=$token;

      if($gatewayCheckout){header('Location: '.$gatewayCheckout['url']);exit;}
      if($u){
        flash("Order $no placed! Track it below.");
        go('orders.php');
      }
      $_SESSION['guest_order_no']=$no;
      $_SESSION['guest_order_token']=$token;
      $_SESSION['guest_nickname']=$nickname;
      $_SESSION['guest_order_summary']=[
        'type'=>$type,
        'table'=>$tableNo,
        'address'=>$deliveryAddr,
        'pickup'=>$pickupTime,
        'pay'=>$pm,
        'total'=>$total,
      ];
      go('guest-order.php?order='.rawurlencode($no).'&token='.rawurlencode($token));
    }catch(RuntimeException $rx){
      $pdo->rollBack();
      flash($rx->getMessage(),'err');
    }catch(PDOException $x){
      $pdo->rollBack();
      flash('Could not place order. Please try again.','err');
    }
  }
}

head('Checkout'); ?>
<div class="mb-6">
  <p class="eyebrow">Order Review</p>
  <h1 class="editorial-display text-3xl sm:text-4xl text-ink mt-1">Checkout</h1>
</div>
<?php if($loaded['removed']): ?><div class="mb-4 rounded-2xl bg-amber-100 text-amber-900 px-4 py-3 text-sm">Excluded sold-out item(s): <?=e(implode(', ',$loaded['removed']))?>.</div><?php endif ?>
<div class="grid md:grid-cols-2 gap-4">
  <div class="<?=card('p-4 space-y-3')?>">
    <h2 class="font-medium">Order summary</h2>
    <div class="space-y-2">
      <?php foreach($items as $p): ?>
      <div class="flex justify-between gap-3 text-sm">
        <div>
          <span><?=$p['qty']?> × <?=e($p['name'])?></span>
          <?php if($p['options']): ?><div class="text-xs text-[#C978A1]"><?=e($p['options'])?></div><?php endif ?>
        </div>
        <span class="shrink-0"><?=money($p['line_total'])?></span>
      </div>
      <?php endforeach ?>
    </div>
    <hr class="border-line">
    <form method="post" class="flex gap-2">
      <?=csrf()?>
      <input type="hidden" name="act" value="apply_promo">
      <input class="<?=INP?> !py-2 text-sm uppercase" name="promo_code" value="<?=e($promoCode)?>" placeholder="Promo code (e.g. WELCOME10)">
      <button class="px-4 py-2 rounded-full border border-line text-sm font-medium hover:bg-soft shrink-0">Apply</button>
    </form>
    <?php if($promoApplied): ?><p class="text-xs text-green-700">Applied <b><?=e($promoApplied)?></b> (−<?=money($promoDiscount)?>)</p><?php elseif($promoCode!=='' && $promoError): ?><p class="text-xs text-red-700"><?=e($promoError)?></p><?php endif ?>
    <div class="space-y-1 text-sm pt-1">
      <div class="flex justify-between"><span>Subtotal</span><span><?=money($sub)?></span></div>
      <?php if($promoDiscount>0): ?><div class="flex justify-between text-green-700"><span>Promo (<?=e($promoApplied)?>)</span><span>−<?=money($promoDiscount)?></span></div><?php endif ?>
      <div id="co-pts-row" class="<?=$redeemPts>0?'':'hidden'?> flex justify-between text-green-700"><span>Loyalty points (<span id="co-pts-used"><?=$redeemPts?></span> pts)</span><span id="co-pts-val">−<?=money($redeemPts)?></span></div>
      <div class="flex justify-between"><span>Service charge</span><span id="co-svc-val"><?=money($svc)?></span></div>
      <div class="flex justify-between"><span>Tax</span><span id="co-tax-val"><?=money($tax)?></span></div>
      <div id="co-del-row" class="<?=$defaultType==='delivery'?'':'hidden'?> flex justify-between"><span>Delivery fee</span><span><?=money($baseDeliveryFee)?></span></div>
      <div class="flex justify-between font-semibold text-base pt-2 border-t border-line"><span>Total</span><span id="co-total-val" class="text-[#C978A1]"><?=money($total)?></span></div>
      <?php if($u && $pointsToEarn>0): ?><p class="text-xs text-[#C978A1] pt-1 flex items-center gap-1.5"><?=icon('sparkles','w-3.5 h-3.5')?> You’ll earn <b id="co-earn-val">+<?=$pointsToEarn?> pts</b> when paid.</p><?php endif ?>
    </div>
  </div>

  <form method="post" data-overlay-title="Sending to the barista!" data-overlay-sub="Whipping up your order right now…" data-overlay-mood="signup" data-overlay-delay="750" class="<?=card('p-4 space-y-3')?>">
    <?=csrf()?>
    <input type="hidden" name="submit_token" value="<?=e(issue_submit_token('checkout'))?>">
    <input type="hidden" name="promo_code" value="<?=e($promoApplied??'')?>">
    <?php if($u && $maxRedeemable>0): ?>
    <div class="rounded-2xl bg-soft/80 border border-brand/40 p-3 text-sm">
      <label class="flex items-center justify-between gap-2 cursor-pointer">
        <span><input id="redeem-points-cb" type="checkbox" name="redeem_points" value="1" <?=$redeemPts>0?'checked':''?>> Use <b><?=$maxRedeemable?></b> loyalty points</span>
        <span class="text-xs font-semibold text-[#C978A1]">−<?=money($maxRedeemable)?></span>
      </label>
      <input type="hidden" name="points_to_use" value="<?=$maxRedeemable?>">
      <p class="text-xs text-mute mt-1">You have <?=$availablePoints?> pts (1 pt = <?=money(1)?> off · max 20% via points, 30% combined with coupons).</p>
    </div>
    <?php endif ?>
    <div class="rounded-2xl bg-soft p-3 text-sm"><b>How should we call you?</b><p class="text-mute mt-1">Use a nickname or first name. This is what our team will use when your order is ready.</p></div>
    <label class="block text-sm">Nickname <span class="text-mute">(required)</span>
      <input required maxlength="80" class="<?=INP?> mt-1" name="nickname" value="<?=e($defaultNick)?>" placeholder="e.g. Alex, Sam, Cookie">
    </label>
    <div class="grid sm:grid-cols-2 gap-3">
      <label class="block text-sm">Order type
        <select id="order-type" name="type" class="<?=INP?> mt-1">
          <option value="dine-in" <?=$defaultType==='dine-in'?'selected':''?>>Dine-in</option>
          <option value="takeaway" <?=$defaultType==='takeaway'?'selected':''?>>Takeaway</option>
          <option value="delivery" <?=$defaultType==='delivery'?'selected':''?>>Delivery (+<?=money($baseDeliveryFee)?>)</option>
        </select>
      </label>
      <label id="table-wrap" class="block text-sm">Table number <span class="text-mute">(optional)</span>
        <input maxlength="20" class="<?=INP?> mt-1" name="table_no" value="<?=e($defaultTable)?>" placeholder="e.g. Table 4">
      </label>
    </div>
    <label id="addr-wrap" class="<?=$defaultType==='delivery'?'':'hidden'?> block text-sm">Delivery address <span class="text-mute">(required for delivery)</span>
      <input id="delivery-address" maxlength="255" class="<?=INP?> mt-1" name="delivery_address" value="<?=e($defaultAddr)?>" placeholder="House #, Street, Barangay, Landmark">
    </label>
    <label class="block text-sm">When would you like it?
      <select name="pickup_time" class="<?=INP?> mt-1">
        <option value="ASAP">As soon as possible (Now)</option>
        <option value="In 15 mins">In 15 minutes</option>
        <option value="In 30 mins">In 30 minutes</option>
        <option value="In 45 mins">In 45 minutes</option>
        <option value="In 1 hour">In 1 hour</option>
      </select>
    </label>
    <label class="block text-sm">Payment method
      <select id="pay-method" name="pay" class="<?=INP?> mt-1">
        <?php foreach($methods as $m): ?><option value="<?=e($m)?>" data-online="<?=paymongo_method_types($m)?'1':'0'?>" <?=$defaultPay===$m?'selected':''?>><?=e($m)?></option><?php endforeach ?>
      </select>
    </label>
    <div id="gcash-box" data-paymongo="<?=$paymongoConfigured?'1':'0'?>" class="hidden rounded-2xl bg-soft p-3 text-xs leading-5 text-ink">
      <b id="payment-instructions-title">E-wallet / Card payment</b>
      <p id="paymongo-instructions" class="hidden mt-1 text-mute">You’ll continue to PayMongo’s secure hosted checkout after placing your order.</p>
      <?php if($gcashDetails): ?><p id="manual-payment-details" class="mt-1 text-mute"><?=e($gcashDetails)?></p><?php endif ?>
      <label id="payment-reference-label" class="block mt-2">Reference number <span class="text-mute">(optional)</span>
        <input maxlength="80" class="<?=INP?> !py-2 mt-1 text-sm" name="payment_ref" value="<?=e($defaultRef)?>" placeholder="e.g. GCash Ref #123456789">
      </label>
    </div>
    <button id="co-submit-btn" class="<?=BTN?> w-full">Confirm order · <?=money($total)?></button>
  </form>
</div>
<script>
(function(){
  var typeSel=document.getElementById('order-type'), tableWrap=document.getElementById('table-wrap');
  var addrWrap=document.getElementById('addr-wrap'), addrInp=document.getElementById('delivery-address');
  var delRow=document.getElementById('co-del-row'), totEl=document.getElementById('co-total-val'), btnEl=document.getElementById('co-submit-btn');
  var ptsCb=document.getElementById('redeem-points-cb'), ptsRow=document.getElementById('co-pts-row'), ptsUsedEl=document.getElementById('co-pts-used'), ptsValEl=document.getElementById('co-pts-val');
  var svcEl=document.getElementById('co-svc-val'), taxEl=document.getElementById('co-tax-val'), earnEl=document.getElementById('co-earn-val');
  var paySel=document.getElementById('pay-method'), gcashBox=document.getElementById('gcash-box');
  var sym=<?=json_encode(currency_symbol())?>, subVal=<?=json_encode($sub)?>, promoDisc=<?=json_encode($promoDiscount)?>, maxPts=<?=json_encode($maxRedeemable)?>;
  var svcRate=<?=json_encode((float)setting('service_rate',0))?>, taxRate=<?=json_encode((float)setting('tax_rate',0))?>, delFee=<?=json_encode($baseDeliveryFee)?>;
  function sync(){
    var t=typeSel.value;
    tableWrap.classList.toggle('hidden', t!=='dine-in');
    var isDel=(t==='delivery');
    if(addrWrap) addrWrap.classList.toggle('hidden', !isDel);
    if(addrInp) addrInp.required=isDel;
    if(delRow) delRow.classList.toggle('hidden', !isDel);
    var usePts=(ptsCb && ptsCb.checked) ? maxPts : 0;
    if(ptsRow) ptsRow.classList.toggle('hidden', usePts<=0);
    if(ptsUsedEl) ptsUsedEl.textContent=String(usePts);
    if(ptsValEl) ptsValEl.textContent='−'+sym+usePts.toFixed(2);
    var afterDisc=Math.max(0, Math.round((subVal - promoDisc - usePts)*100)/100);
    var svc=Math.round(afterDisc*svcRate)/100;
    var tax=Math.round((afterDisc+svc)*taxRate)/100;
    var grand=Math.round((afterDisc+svc+tax+(isDel?delFee:0))*100)/100;
    if(svcEl) svcEl.textContent=sym+svc.toFixed(2);
    if(taxEl) taxEl.textContent=sym+tax.toFixed(2);
    if(totEl) totEl.textContent=sym+grand.toFixed(2);
    if(earnEl) earnEl.textContent='+'+Math.floor(grand/20)+' pts';
    if(btnEl) btnEl.textContent='Confirm order · '+sym+grand.toFixed(2);
    var selected=paySel.options[paySel.selectedIndex];
    var online=!!selected&&selected.dataset.online==='1';
    var hosted=online&&gcashBox.dataset.paymongo==='1';
    gcashBox.classList.toggle('hidden', !online);
    document.getElementById('payment-instructions-title').textContent=hosted?'Secure online payment':'E-wallet / Card payment';
    document.getElementById('paymongo-instructions').classList.toggle('hidden',!hosted);
    document.getElementById('payment-reference-label').classList.toggle('hidden',hosted);
    var manualDetails=document.getElementById('manual-payment-details');
    if(manualDetails) manualDetails.classList.toggle('hidden',hosted);
  }
  typeSel.addEventListener('change',sync);
  paySel.addEventListener('change',sync);
  if(ptsCb) ptsCb.addEventListener('change',sync);
  sync();
})();
</script>
<?php foot();
