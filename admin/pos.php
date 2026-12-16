<?php require '../includes/layout.php'; require_role(['server','admin']); $d=db();
$methods=array_values(array_filter(array_map('trim',explode(',',setting('payment_methods','Cash,GCash,Card')))));
if(!$methods) $methods=['Cash'];
$svcRate=(float)setting('service_rate',0);
$taxRate=(float)setting('tax_rate',0);
$baseDeliveryFee=max(0.0,(float)setting('delivery_fee',50));
$optCatalog=drink_option_catalog();
$defaultOptionTemp=array_key_first($optCatalog['temp']);
$defaultOptionSize=array_key_first($optCatalog['size']);
$defaultOptionSugar=array_key_first($optCatalog['sugar']);
$cafeTables=cafe_tables();

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  if(!consume_submit_token('pos', (string)($_POST['submit_token']??''))){
    flash('Duplicate submission ignored. Check the Order Board if the order was already created.');
    go('admin/pos.php');
  }
  $rawItems=json_decode((string)($_POST['items_json']??'[]'), true);
  if(!is_array($rawItems) || !$rawItems){
    flash('Add at least one item to the order.','err');
    go('admin/pos.php');
  }
  $nickname=substr(trim((string)($_POST['nickname']??'Walk-in')) ?: 'Walk-in', 0, 80);
  $type=in_array($_POST['type']??'',['dine-in','takeaway','delivery'],true)?$_POST['type']:'dine-in';
  $tableNo=$type==='dine-in' ? substr(trim((string)($_POST['table_no']??'')),0,20) : '';
  $deliveryAddr=$type==='delivery' ? substr(trim((string)($_POST['delivery_address']??'')),0,255) : '';
  if($type==='delivery' && !$deliveryAddr){
    flash('Please enter a delivery address for delivery orders.','err');
    go('admin/pos.php');
  }
  $deliveryFee=$type==='delivery' ? $baseDeliveryFee : 0.0;
  $pm=in_array($_POST['pay']??'',$methods,true)?$_POST['pay']:$methods[0];
  $payRef=substr(trim((string)($_POST['payment_ref']??'')),0,80);
  $promoCode=strtoupper(trim((string)($_POST['promo_code']??'')));
  $notes=substr(trim((string)($_POST['notes']??'')),0,300);
  $markPaid=isset($_POST['mark_paid']);
  $cashTenderedRaw=trim((string)($_POST['cash_tendered']??''));
  $cashTendered=(strtolower($pm)==='cash' && $cashTenderedRaw!=='') ? max(0.0,(float)$cashTenderedRaw) : null;

  $parsedLines=[];
  $qtyById=[];
  foreach($rawItems as $r){
    $pid=(int)($r['id']??0);
    $qty=min(50,max(0,(int)($r['qty']??0)));
    if($pid<=0 || $qty<=0) continue;
    $opt=['text'=>'','extra'=>0.0];
    if(!empty($r['opts']) && is_array($r['opts'])){
      $opt=parse_drink_options($r['opts']);
    }
    $parsedLines[]=['id'=>$pid,'qty'=>$qty,'options'=>$opt['text'],'extra'=>$opt['extra'],'options_data'=>$opt['data']];
    $qtyById[$pid]=($qtyById[$pid]??0)+$qty;
  }
  if(!$parsedLines){
    flash('Add at least one valid item.','err');
    go('admin/pos.php');
  }

  $d->beginTransaction();
  try{
    $lock=$d->prepare('SELECT id,name,price,cost_price,available,stock_qty,has_options FROM products WHERE id=? FOR UPDATE');
    $dec=$d->prepare('UPDATE products SET stock_qty=stock_qty-?, available=IF(stock_qty-?<=0,0,available) WHERE id=?');
    $prodMap=[];
    ksort($qtyById, SORT_NUMERIC); // Lock products in deterministic ID order to prevent deadlocks
    foreach($qtyById as $pid=>$needQty){
      $lock->execute([$pid]);
      $p=$lock->fetch();
      if(!$p || !$p['available'] || ($p['stock_qty']!==null && (int)$p['stock_qty']<$needQty)){
        throw new RuntimeException('Not enough stock for '.($p['name']??"item #$pid").'.');
      }
      if($p['stock_qty']!==null) $dec->execute([$needQty,$needQty,$pid]);
      $prodMap[$pid]=$p;
    }
    $lines=[]; $sub=0.0;
    foreach($parsedLines as $pl){
      $p=$prodMap[$pl['id']];
      $extra=!empty($p['has_options']) ? $pl['extra'] : 0.0;
      $optText=!empty($p['has_options']) ? $pl['options'] : '';
      $unitPrice=round((float)$p['price']+$extra,2);
      $sub+=round($unitPrice*$pl['qty'],2);
      $lines[]=['id'=>$pl['id'],'name'=>$p['name'],'options'=>$optText,'options_data'=>$pl['options_data'],'price'=>$unitPrice,'unit_cost'=>(float)($p['cost_price']??0),'qty'=>$pl['qty']];
    }
    $ingredientUsages=deduct_order_ingredients($d,$qtyById,$lines);
    $sub=round($sub,2);
    $promoRes=find_valid_promo($promoCode,$sub);
    if($promoCode!=='' && $promoRes['error']) throw new RuntimeException($promoRes['error']);
    $discount=$promoRes['discount'];
    $promoApplied=$promoRes['promo'] ? $promoRes['promo']['code'] : null;

    if($promoApplied){
      $lockPromo=$d->prepare('SELECT id,max_uses,uses_count FROM promos WHERE code=? FOR UPDATE');
      $lockPromo->execute([$promoApplied]);
      $prRow=$lockPromo->fetch();
      if($prRow){
        if($prRow['max_uses']!==null && (int)$prRow['uses_count']>=(int)$prRow['max_uses']){
          throw new RuntimeException('This promo code has reached its usage limit.');
        }
        $d->prepare('UPDATE promos SET uses_count = uses_count + 1 WHERE id=?')->execute([$prRow['id']]);
      }
    }

    $afterDisc=max(0.0,round($sub-$discount,2));
    $svc=round($afterDisc*$svcRate/100,2);
    $tax=round(($afterDisc+$svc)*$taxRate/100,2);
    $total=round($afterDisc+$svc+$tax+$deliveryFee,2);

    $prefix=strtoupper(substr(preg_replace('/[^A-Za-z0-9]/','',$nickname),0,8)) ?: 'POS';
    do{
      $no=$prefix.'-'.random_int(1000,9999);
      $ex=$d->prepare('SELECT 1 FROM orders WHERE order_no=?'); $ex->execute([$no]);
    }while($ex->fetchColumn());
    $token=bin2hex(random_bytes(16));
    if($markPaid && strtolower($pm)==='cash' && $cashTendered!==null && $cashTendered < $total){
      throw new RuntimeException('Cash tendered ('.money($cashTendered).') is less than the order total ('.money($total).').');
    }
    $changeDue=($cashTendered!==null && $cashTendered>=$total) ? round($cashTendered-$total,2) : null;

    $d->prepare("INSERT INTO orders(order_no,lookup_token,customer_id,guest_name,server_id,order_type,table_no,delivery_address,delivery_fee,subtotal,promo_code,discount,service_charge,tax,total,payment_method,payment_ref,cash_tendered,change_due,payment_status,status,notes) VALUES(?,?,NULL,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'unpaid','confirmed',?)")
      ->execute([$no,$token,$nickname,user()['id'],$type,$tableNo?:null,$deliveryAddr?:null,$deliveryFee,$sub,$promoApplied,$discount,$svc,$tax,$total,$pm,$payRef?:null,$cashTendered,$changeDue,$notes]);
    $oid=(int)$d->lastInsertId();

    $ins=$d->prepare('INSERT INTO order_items(order_id,product_id,product_name,options_text,options_json,ingredient_usage_json,price,unit_cost,qty) VALUES(?,?,?,?,?,?,?,?,?)');
    foreach($lines as $idx=>$l){
      $optionsJson=$l['options_data']?json_encode($l['options_data'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;
      $usageJson=!empty($ingredientUsages[$idx])?json_encode($ingredientUsages[$idx]):null;
      $ins->execute([$oid,$l['id'],$l['name'],$l['options']?:null,$optionsJson,$usageJson,$l['price'],$l['unit_cost'],$l['qty']]);
    }

    if($markPaid) record_order_paid($d,$oid,$payRef?:null);

    $d->commit();
    log_act("POS order $no created".($markPaid?' (paid)':''));
    flash("Order $no sent to kitchen!".($changeDue!==null?' Change due: '.money($changeDue):''));
    go('receipt.php?order='.rawurlencode($no));
  }catch(RuntimeException $rx){
    $d->rollBack();
    flash($rx->getMessage(),'err');
  }catch(PDOException $x){
    $d->rollBack();
    flash('Could not place order.','err');
  }
  go('admin/pos.php');
}

$cats=$d->query('SELECT * FROM categories ORDER BY sort_order')->fetchAll();
$prods=$d->query('SELECT p.id,p.category_id,p.name,p.price,p.image,p.available,p.has_options,p.stock_qty,c.name cat FROM products p JOIN categories c ON c.id=p.category_id WHERE p.available=1 AND (p.stock_qty IS NULL OR p.stock_qty>0) ORDER BY c.sort_order,p.featured DESC,p.name')->fetchAll();
$promos=$d->query('SELECT code,label,type,value,min_subtotal FROM promos WHERE active=1 AND customer_id IS NULL AND (expires_at IS NULL OR expires_at>=CURDATE()) AND (max_uses IS NULL OR uses_count < max_uses) ORDER BY code')->fetchAll();
$prefillTable=trim((string)($_GET['table']??''));

head('Take Order (POS)'); ?>
<style>
.pos-pill{transition:all .18s ease}
.pos-pill.is-on{background:#EFA1C4;border-color:#C978A1;color:#352B32;font-weight:700;box-shadow:0 4px 12px rgba(201,120,161,.2)}
.pos-item-card{transition:transform .16s ease,border-color .16s ease,box-shadow .16s ease}
.pos-item-card:hover{transform:translateY(-2px);border-color:#EFA1C4;box-shadow:0 10px 22px rgba(110,62,87,.1)}
.pos-item-card:active{transform:scale(.97)}
.pos-item-card.has-qty{border-color:#C978A1;box-shadow:0 0 0 2px rgba(201,120,161,.25)}
</style>

<!-- Compact Top Bar -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
  <div>
    <h1 class="font-display text-2xl sm:text-3xl font-semibold">Take Order</h1>
    <p class="text-xs text-mute">Tap any item to add · tap the sliders icon on drinks to customize</p>
  </div>
  <div class="flex items-center gap-2 text-xs font-semibold">
    <a href="<?=BASE?>/server/tables.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3.5 py-2 hover:bg-soft"><?=icon('utensils','w-3.5 h-3.5 text-[#C978A1]')?> Tables</a>
    <a href="<?=BASE?>/server/board.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3.5 py-2 hover:bg-soft"><?=icon('clipboard-list','w-3.5 h-3.5 text-[#C978A1]')?> Order Board</a>
  </div>
</div>

<div class="grid lg:grid-cols-[1fr_26rem] gap-5 items-start">
  <!-- LEFT: Menu Picker -->
  <div class="space-y-3">
    <div class="<?=card('p-3 space-y-2.5')?>">
      <div class="relative">
        <input id="pos-search" data-clearable class="<?=INP?> !py-2.5 !pl-10 text-sm" placeholder="Search drinks, pastries, meals…">
        <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-mute"><?=icon('search','w-4 h-4')?></span>
      </div>
      <div class="flex gap-1.5 overflow-x-auto pb-0.5">
        <button type="button" data-pos-cat="0" class="pos-cat-btn pos-pill is-on rounded-full border border-line px-4 py-1.5 text-xs whitespace-nowrap">All</button>
        <?php foreach($cats as $c): ?>
        <button type="button" data-pos-cat="<?=$c['id']?>" class="pos-cat-btn pos-pill rounded-full border border-line bg-white px-4 py-1.5 text-xs hover:bg-soft whitespace-nowrap"><?=e($c['name'])?></button>
        <?php endforeach ?>
      </div>
    </div>

    <div id="pos-grid" class="grid grid-cols-2 sm:grid-cols-3 gap-3">
      <?php foreach($prods as $p): ?>
      <div data-pos-card data-id="<?=$p['id']?>" data-cat="<?=$p['category_id']?>" data-name="<?=e($p['name'])?>" data-price="<?=(float)$p['price']?>" data-stock="<?=$p['stock_qty']===null?999:(int)$p['stock_qty']?>" data-has-opt="<?=!empty($p['has_options'])?1:0?>" class="pos-item-card relative rounded-3xl bg-white border border-line overflow-hidden flex flex-col cursor-pointer select-none">
        <div class="relative h-28 w-full overflow-hidden">
          <?=img($p,'h-full w-full object-cover')?>
          <span data-pos-badge="<?=$p['id']?>" class="hidden absolute left-2 top-2 min-w-7 h-7 px-2 rounded-full bg-[#C978A1] text-white text-xs font-bold shadow flex items-center justify-center">0</span>
          <?php if(!empty($p['has_options'])): ?>
          <button type="button" data-pos-opt="<?=$p['id']?>" title="Customize drink" class="absolute right-2 top-2 h-8 w-8 rounded-full bg-white/95 border border-line shadow text-ink hover:bg-brand flex items-center justify-center"><?=icon('sliders-horizontal','w-3.5 h-3.5')?></button>
          <?php endif ?>
        </div>
        <div class="p-3 flex-1 flex flex-col">
          <div class="font-semibold text-sm leading-snug line-clamp-2"><?=e($p['name'])?></div>
          <div class="mt-auto pt-2 flex items-center justify-between text-xs">
            <b class="text-sm text-[#C978A1]"><?=money($p['price'])?></b>
            <?php if($p['stock_qty']!==null): ?><span class="text-[11px] text-mute"><?=(int)$p['stock_qty']?> left</span><?php else: ?><span class="text-[11px] text-mute">+ Tap</span><?php endif ?>
          </div>
        </div>
      </div>
      <?php endforeach ?>
    </div>
  </div>

  <!-- RIGHT: Clean, Touch-Friendly Order Ticket -->
  <form method="post" id="pos-form" data-overlay-title="Sending order!" data-overlay-sub="Printing receipt & notifying kitchen…" data-overlay-mood="signup" data-overlay-delay="500" class="<?=card('p-4 sm:p-5 space-y-4 lg:sticky lg:top-20 shadow-md')?>">
    <?=csrf()?>
    <input type="hidden" name="submit_token" value="<?=e(issue_submit_token('pos'))?>">
    <input type="hidden" name="items_json" id="pos-items-json" value="[]">
    <input type="hidden" name="type" id="pos-type-val" value="dine-in">
    <input type="hidden" name="pay" id="pos-pay-val" value="<?=e($methods[0])?>">

    <!-- Step 1: Order Type & Table -->
    <div class="space-y-2.5">
      <div class="flex items-center justify-between">
        <span class="text-xs font-bold uppercase tracking-wider text-mute">1. Order Details</span>
        <button type="button" id="pos-clear" class="text-xs font-semibold text-red-700 hover:underline">Clear all</button>
      </div>
      <div class="grid grid-cols-3 gap-1.5">
        <button type="button" data-type-btn="dine-in" class="pos-pill is-on inline-flex items-center justify-center gap-1.5 rounded-xl border border-line py-2 text-xs"><?=icon('utensils','w-3.5 h-3.5')?> Dine-in</button>
        <button type="button" data-type-btn="takeaway" class="pos-pill inline-flex items-center justify-center gap-1.5 rounded-xl border border-line bg-white py-2 text-xs hover:bg-soft"><?=icon('shopping-bag','w-3.5 h-3.5')?> Takeaway</button>
        <button type="button" data-type-btn="delivery" class="pos-pill inline-flex items-center justify-center gap-1.5 rounded-xl border border-line bg-white py-2 text-xs hover:bg-soft"><?=icon('bike','w-3.5 h-3.5')?> Delivery</button>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <input name="nickname" value="Walk-in" placeholder="Customer name" class="<?=INP?> !py-2 text-sm" required>
        <div id="pos-table-wrap">
          <input id="pos-table-input" name="table_no" value="<?=e($prefillTable)?>" list="pos-table-list" placeholder="Table # (e.g. Table 2)" class="<?=INP?> !py-2 text-sm">
          <datalist id="pos-table-list"><?php foreach($cafeTables as $tn): ?><option value="<?=e($tn)?>"><?php endforeach ?></datalist>
        </div>
      </div>
      <div id="pos-addr-wrap" class="hidden">
        <input id="pos-addr-input" name="delivery_address" maxlength="255" placeholder="Delivery address (House #, Street, Barangay)" class="<?=INP?> !py-2 text-xs">
      </div>
    </div>

    <!-- Step 2: Ticket Items -->
    <div class="border-t border-line pt-3">
      <div class="flex items-center justify-between mb-2">
        <span class="text-xs font-bold uppercase tracking-wider text-mute">2. Items (<span id="pos-item-count">0</span>)</span>
      </div>
      <div id="pos-lines" class="space-y-2 max-h-60 overflow-y-auto pr-0.5">
        <div class="rounded-2xl bg-light border border-dashed border-line py-7 text-center text-xs text-mute">
          Tap items on the left to build the order
        </div>
      </div>
    </div>

    <!-- Optional Promo & Notes (Collapsible to avoid clutter) -->
    <details class="rounded-2xl bg-light border border-line/80 px-3 py-2 text-xs">
      <summary class="cursor-pointer font-semibold text-mute hover:text-ink list-none flex items-center justify-between">
        <span>+ Promo code or order note</span>
        <span id="pos-promo-badge" class="hidden rounded-full bg-green-100 text-green-800 px-2 py-0.5 text-[10px] font-bold"></span>
      </summary>
      <div class="mt-2.5 space-y-2">
        <div class="flex gap-1.5">
          <select id="pos-promo-select" name="promo_code" class="<?=INP?> !py-1.5 text-xs">
            <option value="">No promo</option>
            <?php foreach($promos as $pr): ?>
            <option value="<?=e($pr['code'])?>" data-type="<?=e($pr['type'])?>" data-val="<?=(float)$pr['value']?>" data-min="<?=(float)$pr['min_subtotal']?>"><?=e($pr['code'])?> — <?=e($pr['label'])?></option>
            <?php endforeach ?>
          </select>
        </div>
        <input name="notes" placeholder="Kitchen / barista note (e.g. allergic to nuts)…" class="<?=INP?> !py-1.5 text-xs">
      </div>
    </details>

    <!-- Step 3: Payment -->
    <div class="border-t border-line pt-3 space-y-2.5">
      <span class="text-xs font-bold uppercase tracking-wider text-mute block">3. Payment</span>
      <div class="grid grid-cols-3 gap-1.5">
        <?php foreach($methods as $idx=>$m):
          $iconName=strtolower($m)==='cash'?'banknote':(stripos($m,'gcash')!==false?'smartphone':'credit-card');
        ?>
        <button type="button" data-pay-btn="<?=e($m)?>" class="pos-pill <?=$idx===0?'is-on':'bg-white hover:bg-soft'?> inline-flex items-center justify-center gap-1.5 rounded-xl border border-line py-2 text-xs"><?=icon($iconName,'w-3.5 h-3.5')?> <?=e($m)?></button>
        <?php endforeach ?>
      </div>

      <!-- Cash Change Box -->
      <div id="pos-cash-box" class="rounded-2xl bg-soft/60 border border-line p-3 space-y-2">
        <div class="flex items-center justify-between gap-1">
          <span class="text-xs font-semibold">Cash received</span>
          <div class="flex gap-1">
            <button type="button" data-tender="exact" class="rounded-full bg-white border border-line px-2 py-0.5 text-[11px] font-semibold hover:bg-brand/40">Exact</button>
            <button type="button" data-tender="200" class="rounded-full bg-white border border-line px-2 py-0.5 text-[11px] hover:bg-brand/40">200</button>
            <button type="button" data-tender="500" class="rounded-full bg-white border border-line px-2 py-0.5 text-[11px] hover:bg-brand/40">500</button>
            <button type="button" data-tender="1000" class="rounded-full bg-white border border-line px-2 py-0.5 text-[11px] hover:bg-brand/40">1000</button>
          </div>
        </div>
        <div class="flex items-center justify-between gap-2">
          <input id="pos-tendered" name="cash_tendered" type="number" step="0.01" min="0" placeholder="0.00" class="<?=INP?> !py-2 text-sm w-36 font-semibold">
          <div class="text-right">
            <div class="text-[11px] text-mute">Change due</div>
            <b id="pos-change" class="text-lg text-mute"><?=money(0)?></b>
          </div>
        </div>
      </div>

      <!-- E-wallet / Card Ref Box -->
      <div id="pos-ref-box" class="hidden">
        <input name="payment_ref" placeholder="GCash / Card reference # (optional)" class="<?=INP?> !py-2 text-xs">
      </div>

      <label class="flex items-center gap-2 text-xs font-medium text-ink pt-0.5 cursor-pointer">
        <input type="checkbox" name="mark_paid" checked class="h-4 w-4 accent-[#C978A1]"> Mark as paid immediately
      </label>
    </div>

    <!-- Totals & Big Submit CTA -->
    <div class="border-t border-line pt-3 space-y-1 text-sm">
      <div class="flex justify-between text-xs text-mute"><span>Subtotal</span><span id="pos-sub"><?=money(0)?></span></div>
      <div id="pos-disc-row" class="hidden flex justify-between text-xs text-green-700 font-medium"><span>Promo discount</span><span id="pos-disc">−<?=money(0)?></span></div>
      <?php if($svcRate>0): ?><div class="flex justify-between text-xs text-mute"><span>Service (<?=$svcRate?>%)</span><span id="pos-svc"><?=money(0)?></span></div><?php endif ?>
      <?php if($taxRate>0): ?><div class="flex justify-between text-xs text-mute"><span>Tax (<?=$taxRate?>%)</span><span id="pos-tax"><?=money(0)?></span></div><?php endif ?>
      <div id="pos-del-row" class="hidden flex justify-between text-xs text-mute"><span>Delivery fee</span><span><?=money($baseDeliveryFee)?></span></div>
      <div class="flex justify-between items-baseline font-bold text-lg pt-1.5">
        <span>Total</span>
        <span id="pos-total" class="text-2xl text-[#C978A1]"><?=money(0)?></span>
      </div>
    </div>

    <button id="pos-submit" class="<?=BTN?> w-full !py-3.5 text-base" disabled>Place Order & Print Receipt</button>
  </form>
</div>

<!-- Quick Drink Customization Modal for POS -->
<div id="pos-opt-modal" class="modal-backdrop fixed inset-0 z-50 hidden items-center justify-center bg-[#271E24]/50 backdrop-blur-sm p-4">
  <div class="modal-panel w-full max-w-sm rounded-3xl bg-white border border-line p-5 shadow-2xl space-y-4">
    <div class="flex items-start justify-between">
      <div>
        <p class="text-[11px] font-semibold uppercase tracking-widest text-mute">Customize drink</p>
        <h3 id="pm-name" class="font-display text-xl font-semibold"></h3>
        <p id="pm-price" class="text-sm font-bold text-[#C978A1]"></p>
      </div>
      <button type="button" id="pm-close" class="rounded-lg p-1.5 text-mute hover:bg-soft" aria-label="Close"><?=icon('x','w-4 h-4')?></button>
    </div>
    <div class="space-y-3 text-sm">
      <div class="grid grid-cols-2 gap-2">
        <?php foreach($optCatalog['temp'] as $l=>$ex): ?>
        <label class="opt-chip flex items-center gap-2 rounded-2xl border border-line px-3 py-2 cursor-pointer"><input type="radio" name="pm_temp" value="<?=e($l)?>" <?=$l===$defaultOptionTemp?'checked':''?>> <?=e($l)?></label>
        <?php endforeach ?>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <?php foreach($optCatalog['size'] as $l=>$ex): ?>
        <label class="opt-chip flex items-center justify-between rounded-2xl border border-line px-3 py-2 cursor-pointer"><span><input type="radio" name="pm_size" value="<?=e($l)?>" data-ex="<?=$ex?>" <?=$l===$defaultOptionSize?'checked':''?>> <?=e($l)?></span><?php if($ex>0): ?><span class="text-xs text-mute">+<?=money($ex)?></span><?php endif ?></label>
        <?php endforeach ?>
      </div>
      <select id="pm-sugar" class="<?=INP?> !py-2 text-sm">
        <?php foreach($optCatalog['sugar'] as $l=>$ex): ?><option value="<?=e($l)?>" <?=$l===$defaultOptionSugar?'selected':''?>><?=e($l)?> sugar</option><?php endforeach ?>
      </select>
      <div class="space-y-1.5">
        <?php foreach($optCatalog['addons'] as $l=>$ex): ?>
        <label class="opt-chip flex items-center justify-between rounded-2xl border border-line px-3 py-1.5 text-xs cursor-pointer"><span><input type="checkbox" name="pm_addons" value="<?=e($l)?>" data-ex="<?=$ex?>"> <?=e($l)?></span><span class="text-mute">+<?=money($ex)?></span></label>
        <?php endforeach ?>
      </div>
    </div>
    <button type="button" id="pm-add" class="<?=BTN?> w-full">Add to ticket</button>
  </div>
</div>

<script>
(function(){
  var sym=<?=json_encode(currency_symbol())?>;
  var svcRate=<?=json_encode($svcRate)?>;
  var taxRate=<?=json_encode($taxRate)?>;
  var baseDeliveryFee=<?=json_encode($baseDeliveryFee)?>;
  var lines=[]; // [{key, id, name, basePrice, extra, optionsText, opts, qty, max}]
  var grandTotal=0;

  var linesEl=document.getElementById('pos-lines');
  var jsonEl=document.getElementById('pos-items-json');
  var submitBtn=document.getElementById('pos-submit');
  var countEl=document.getElementById('pos-item-count');
  var promoSel=document.getElementById('pos-promo-select');
  var promoBadge=document.getElementById('pos-promo-badge');
  var tenderEl=document.getElementById('pos-tendered');
  var changeEl=document.getElementById('pos-change');

  function fmt(n){ return sym+Number(n).toFixed(2); }
  function escHtml(s){
    return String(s==null?'':s).replace(/[&<>"']/g,function(ch){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
    });
  }
  function totalQtyForProduct(pid){
    return lines.reduce(function(s,l){ return s+(l.id===pid?l.qty:0); },0);
  }

  function addItem(card, optsObj, optionsText, extra){
    var pid=parseInt(card.dataset.id,10), max=parseInt(card.dataset.stock||'999',10);
    if(totalQtyForProduct(pid)>=max){
      if(window.showCafeToast) window.showCafeToast('Stock limit reached for '+card.dataset.name, true);
      return;
    }
    var key=pid+'|'+(optionsText||'');
    var found=lines.find(function(l){ return l.key===key; });
    if(found) found.qty++;
    else lines.push({key:key, id:pid, name:card.dataset.name, basePrice:parseFloat(card.dataset.price), extra:extra||0, optionsText:optionsText||'', opts:optsObj||null, qty:1, max:max});
    if(window.burstCafeParticles) window.burstCafeParticles(card);
    render();
  }

  function render(){
    // Update product grid badges
    document.querySelectorAll('[data-pos-card]').forEach(function(card){
      var pid=parseInt(card.dataset.id,10), q=totalQtyForProduct(pid);
      var b=card.querySelector('[data-pos-badge]');
      if(b){ b.textContent='×'+q; b.classList.toggle('hidden',q<=0); }
      card.classList.toggle('has-qty', q>0);
    });

    var totalItems=lines.reduce(function(s,l){ return s+l.qty; },0);
    countEl.textContent=totalItems;

    if(!lines.length){
      linesEl.innerHTML='<div class="rounded-2xl bg-light border border-dashed border-line py-7 text-center text-xs text-mute">Tap items on the left to build the order</div>';
      jsonEl.value='[]';
      submitBtn.disabled=true;
      submitBtn.textContent='Place Order & Print Receipt';
    } else {
      var html='', payload=[];
      lines.forEach(function(l, idx){
        var unit=l.basePrice+l.extra;
        payload.push({id:l.id, qty:l.qty, opts:l.opts});
        html+='<div class="rounded-2xl bg-light border border-line/70 px-3 py-2.5 flex items-center justify-between gap-2">'
          +'<div class="min-w-0 flex-1">'
          +'<div class="font-semibold text-sm truncate">'+escHtml(l.name)+'</div>'
          +(l.optionsText ? '<div class="text-[11px] text-[#C978A1] truncate">'+escHtml(l.optionsText)+'</div>' : '')
          +'<div class="text-xs text-mute">'+fmt(unit)+' × '+l.qty+' = <b class="text-ink">'+fmt(unit*l.qty)+'</b></div>'
          +'</div>'
          +'<div class="flex items-center gap-1 shrink-0">'
          +'<button type="button" data-dec="'+idx+'" class="h-8 w-8 rounded-full bg-white border border-line text-base leading-none hover:bg-soft">−</button>'
          +'<span class="w-6 text-center text-sm font-bold">'+l.qty+'</span>'
          +'<button type="button" data-inc="'+idx+'" class="h-8 w-8 rounded-full bg-white border border-line text-base leading-none hover:bg-soft">+</button>'
          +'<button type="button" data-del="'+idx+'" class="h-8 w-7 rounded-full text-mute hover:text-red-600 text-base leading-none" title="Remove">×</button>'
          +'</div></div>';
      });
      linesEl.innerHTML=html;
      jsonEl.value=JSON.stringify(payload);
      submitBtn.disabled=false;
    }

    var sub=lines.reduce(function(s,l){ return s+(l.basePrice+l.extra)*l.qty; },0);
    var disc=0;
    var opt=promoSel && promoSel.options[promoSel.selectedIndex];
    if(opt && opt.value){
      var minSub=parseFloat(opt.dataset.min||'0'), val=parseFloat(opt.dataset.val||'0');
      if(sub>=minSub){
        disc = opt.dataset.type==='percent' ? Math.round(sub*val)/100 : val;
        disc = Math.min(sub, disc);
        promoBadge.textContent=opt.value+' (−'+fmt(disc)+')';
        promoBadge.classList.remove('hidden');
      } else {
        promoBadge.textContent='Min '+fmt(minSub);
        promoBadge.classList.remove('hidden');
      }
    } else {
      promoBadge.classList.add('hidden');
    }

    var after=Math.max(0, sub-disc);
    var svc=Math.round(after*svcRate)/100;
    var tax=Math.round((after+svc)*taxRate)/100;
    var typeValEl=document.getElementById('pos-type-val');
    var delFee=(typeValEl && typeValEl.value==='delivery') ? baseDeliveryFee : 0;
    grandTotal=after+svc+tax+delFee;

    document.getElementById('pos-sub').textContent=fmt(sub);
    var discRow=document.getElementById('pos-disc-row');
    discRow.classList.toggle('hidden', disc<=0);
    document.getElementById('pos-disc').textContent='−'+fmt(disc);
    var svcEl=document.getElementById('pos-svc'); if(svcEl) svcEl.textContent=fmt(svc);
    var taxEl=document.getElementById('pos-tax'); if(taxEl) taxEl.textContent=fmt(tax);
    var delRow=document.getElementById('pos-del-row'); if(delRow) delRow.classList.toggle('hidden', delFee<=0);
    document.getElementById('pos-total').textContent=fmt(grandTotal);
    if(lines.length) submitBtn.textContent='Place Order · '+fmt(grandTotal);
    updateChange();
  }

  var markPaidCb=document.querySelector('#pos-form input[name="mark_paid"]');
  function updateChange(){
    var isCash=(payVal && payVal.value.toLowerCase()==='cash');
    var tendRaw=(tenderEl&&tenderEl.value||'').trim();
    var tend=parseFloat(tendRaw||'0')||0;
    var isShort=false;
    if(!tendRaw || tend<=0){ changeEl.textContent=fmt(0); changeEl.className='text-lg text-mute'; }
    else {
      var diff=tend-grandTotal;
      if(diff<0){ changeEl.textContent='Short '+fmt(Math.abs(diff)); changeEl.className='text-sm text-red-700'; isShort=true; }
      else { changeEl.textContent=fmt(diff); changeEl.className='text-lg text-green-700'; }
    }
    if(lines.length){
      submitBtn.disabled=(isCash && markPaidCb && markPaidCb.checked && isShort);
    }
  }
  if(markPaidCb) markPaidCb.addEventListener('change',updateChange);

  // Grid item clicks & customize button
  var modal=document.getElementById('pos-opt-modal'), activeCard=null;
  if(modal && modal.parentElement !== document.body) document.body.appendChild(modal);
  function updateModalPrice(){
    if(!activeCard) return;
    var ex=0;
    modal.querySelectorAll('input[data-ex]:checked').forEach(function(i){ ex+=parseFloat(i.dataset.ex||'0'); });
    document.getElementById('pm-price').textContent=fmt(parseFloat(activeCard.dataset.price)+ex);
  }
  document.querySelectorAll('[data-pos-card]').forEach(function(card){
    card.addEventListener('click',function(e){
      if(e.target.closest('[data-pos-opt]')){
        e.stopPropagation();
        activeCard=card;
        document.getElementById('pm-name').textContent=card.dataset.name;
        modal.querySelectorAll('input[name="pm_addons"]').forEach(function(c){ c.checked=false; });
        var dt=modal.querySelector('input[name="pm_temp"]'); if(dt) dt.checked=true;
        var ds=modal.querySelector('input[name="pm_size"]'); if(ds) ds.checked=true;
        document.getElementById('pm-sugar').selectedIndex=0;
        updateModalPrice();
        modal.classList.remove('hidden'); modal.classList.add('flex');
        return;
      }
      addItem(card, null, '', 0);
    });
  });
  modal.addEventListener('change',updateModalPrice);
  document.getElementById('pm-close').addEventListener('click',function(){ modal.classList.add('hidden'); modal.classList.remove('flex'); });
  modal.addEventListener('click',function(e){ if(e.target===modal){ modal.classList.add('hidden'); modal.classList.remove('flex'); } });
  document.getElementById('pm-add').addEventListener('click',function(){
    if(!activeCard) return;
    var temp=(modal.querySelector('input[name="pm_temp"]:checked')||{}).value||'Iced';
    var sizeEl=modal.querySelector('input[name="pm_size"]:checked');
    var size=sizeEl?sizeEl.value:'Regular';
    var sugar=document.getElementById('pm-sugar').value||'100%';
    var addons=[], extra=sizeEl?parseFloat(sizeEl.dataset.ex||'0'):0;
    modal.querySelectorAll('input[name="pm_addons"]:checked').forEach(function(c){ addons.push(c.value); extra+=parseFloat(c.dataset.ex||'0'); });
    var parts=[temp, size, sugar+' sugar'].concat(addons.map(function(a){ return '+'+a; }));
    addItem(activeCard, {opt_temp:temp, opt_size:size, opt_sugar:sugar, opt_addons:addons}, parts.join(' · '), extra);
    modal.classList.add('hidden'); modal.classList.remove('flex');
  });

  // Ticket qty / remove buttons
  linesEl.addEventListener('click',function(e){
    var dec=e.target.closest('[data-dec]'), inc=e.target.closest('[data-inc]'), del=e.target.closest('[data-del]');
    if(dec){ var i=parseInt(dec.dataset.dec,10); if(lines[i]){ lines[i].qty--; if(lines[i].qty<=0) lines.splice(i,1); render(); } }
    if(inc){ var j=parseInt(inc.dataset.inc,10); if(lines[j] && totalQtyForProduct(lines[j].id)<lines[j].max){ lines[j].qty++; render(); } }
    if(del){ var k=parseInt(del.dataset.del,10); lines.splice(k,1); render(); }
  });
  document.getElementById('pos-clear').addEventListener('click',function(){ lines=[]; render(); });
  if(promoSel) promoSel.addEventListener('change',render);

  // Order Type Pill Toggles
  var typeVal=document.getElementById('pos-type-val'), tableWrap=document.getElementById('pos-table-wrap');
  var addrWrap=document.getElementById('pos-addr-wrap'), addrInput=document.getElementById('pos-addr-input');
  document.querySelectorAll('[data-type-btn]').forEach(function(b){
    b.addEventListener('click',function(){
      typeVal.value=b.dataset.typeBtn;
      document.querySelectorAll('[data-type-btn]').forEach(function(x){ x.classList.remove('is-on'); x.classList.add('bg-white'); });
      b.classList.add('is-on'); b.classList.remove('bg-white');
      tableWrap.classList.toggle('hidden', typeVal.value!=='dine-in');
      var isDel=typeVal.value==='delivery';
      if(addrWrap) addrWrap.classList.toggle('hidden', !isDel);
      if(addrInput) addrInput.required=isDel;
      render();
    });
  });

  // Payment Method Pill Toggles
  var payVal=document.getElementById('pos-pay-val'), cashBox=document.getElementById('pos-cash-box'), refBox=document.getElementById('pos-ref-box');
  document.querySelectorAll('[data-pay-btn]').forEach(function(b){
    b.addEventListener('click',function(){
      payVal.value=b.dataset.payBtn;
      document.querySelectorAll('[data-pay-btn]').forEach(function(x){ x.classList.remove('is-on'); x.classList.add('bg-white'); });
      b.classList.add('is-on'); b.classList.remove('bg-white');
      var isCash=payVal.value.toLowerCase()==='cash';
      cashBox.classList.toggle('hidden',!isCash);
      refBox.classList.toggle('hidden',isCash);
      updateChange();
    });
  });

  // Cash Tendered & Presets
  if(tenderEl) tenderEl.addEventListener('input',updateChange);
  document.querySelectorAll('[data-tender]').forEach(function(b){
    b.addEventListener('click',function(){
      tenderEl.value = b.dataset.tender==='exact' ? grandTotal.toFixed(2) : b.dataset.tender;
      updateChange();
    });
  });

  // Category & Search Filtering
  var activeCat='0', searchEl=document.getElementById('pos-search');
  function filterGrid(){
    var q=(searchEl.value||'').trim().toLowerCase();
    document.querySelectorAll('[data-pos-card]').forEach(function(card){
      var okCat=(activeCat==='0'||card.dataset.cat===activeCat);
      var okQ=(!q||card.dataset.name.toLowerCase().indexOf(q)!==-1);
      card.classList.toggle('hidden',!(okCat&&okQ));
    });
  }
  searchEl.addEventListener('input',filterGrid);
  document.querySelectorAll('.pos-cat-btn').forEach(function(b){
    b.addEventListener('click',function(){
      activeCat=b.dataset.posCat;
      document.querySelectorAll('.pos-cat-btn').forEach(function(x){ x.classList.remove('is-on'); x.classList.add('bg-white'); });
      b.classList.add('is-on'); b.classList.remove('bg-white');
      filterGrid();
    });
  });
})();
</script>
<?php foot();
