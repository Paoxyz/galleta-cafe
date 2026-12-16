<?php require 'includes/layout.php';
$u=user();
if($u && $u['role']!=='customer') go($u['role']==='admin'?'admin/dashboard.php':'server/board.php');
$d=db();

// Handle favorite heart toggle for signed-in customers
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['act']??'')==='toggle_fav'){
  check_csrf();
  if(!$u){ flash('Sign in to save your favorite drinks & treats.','err'); go('login.php'); }
  $pid=(int)($_POST['id']??0);
  if($pid>0){
    $ex=$d->prepare('SELECT 1 FROM favorites WHERE user_id=? AND product_id=?');
    $ex->execute([$u['id'],$pid]);
    if($ex->fetchColumn()){
      $d->prepare('DELETE FROM favorites WHERE user_id=? AND product_id=?')->execute([$u['id'],$pid]);
      flash('Removed from favorites.');
    } else {
      $d->prepare('INSERT IGNORE INTO favorites(user_id,product_id) VALUES(?,?)')->execute([$u['id'],$pid]);
      flash('Saved to your favorites! ♥');
    }
  }
  go('menu.php'.(!empty($_GET['fav'])?'?fav=1':''));
}

// Handle one-click coupon apply / clear directly from the Menu Hub
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['act']??'')==='apply_coupon'){
  check_csrf();
  $code=strtoupper(trim((string)($_POST['code']??'')));
  if($code==='' || (($_SESSION['promo_code']??'')===$code)){
    unset($_SESSION['promo_code']);
    flash('Coupon removed.');
  } else {
    $chk=$d->prepare('SELECT code,label,customer_id,max_uses,uses_count FROM promos WHERE code=? AND active=1 AND (expires_at IS NULL OR expires_at>=CURDATE()) LIMIT 1');
    $chk->execute([$code]);
    $pr=$chk->fetch();
    if($pr){
      if(!empty($pr['customer_id']) && (!$u || (int)$u['id']!==(int)$pr['customer_id'])){
        flash('That coupon is assigned to another customer account.','err');
      } elseif($pr['max_uses']!==null && (int)$pr['uses_count']>=(int)$pr['max_uses']){
        flash('That coupon has already been redeemed.','err');
      } else {
        $_SESSION['promo_code']=$pr['code'];
        flash("Coupon {$pr['code']} ({$pr['label']}) saved for checkout!");
      }
    } else {
      flash('That coupon is no longer available.','err');
    }
  }
  go('menu.php');
}

$q=trim($_GET['q']??''); $c=(int)($_GET['c']??0); $favOnly=!empty($_GET['fav']) && $u;
$favIds=[];
if($u){
  $fs=$d->prepare('SELECT product_id FROM favorites WHERE user_id=?');
  $fs->execute([$u['id']]);
  $favIds=array_map('intval',$fs->fetchAll(PDO::FETCH_COLUMN));
}
$cats=$d->query('SELECT * FROM categories ORDER BY sort_order')->fetchAll();
$sql='SELECT p.*,c.name cat FROM products p JOIN categories c ON c.id=p.category_id'.($favOnly?' JOIN favorites f ON f.product_id=p.id AND f.user_id=?':'').' WHERE 1';
$a=$favOnly ? [(int)$u['id']] : [];
if($q){$sql.=' AND (p.name LIKE ? OR p.description LIKE ?)';$a[]="%$q%";$a[]="%$q%";}
if($c){$sql.=' AND p.category_id=?';$a[]=$c;}
$s=$d->prepare($sql.' ORDER BY c.sort_order,p.featured DESC,p.name'); $s->execute($a); $prods=$s->fetchAll();
$grouped=[]; foreach($prods as $p) $grouped[$p['cat']][]=$p;
$optCatalog=drink_option_catalog();
$defaultOptionTemp=array_key_first($optCatalog['temp']);
$defaultOptionSize=array_key_first($optCatalog['size']);
$defaultOptionSugar=array_key_first($optCatalog['sugar']);

// Customer Hub Data: points, active coupons, cart summary, active/recent orders
$points=$u ? user_points((int)$u['id']) : 0;
$tier=$points>=200 ? 'Café VIP' : ($points>=75 ? 'Latte Regular' : 'Cookie Lover');
$tierNext=$points>=200 ? 500 : ($points>=75 ? 200 : 75);
$tierPct=min(100, (int)round(($points / max(1,$tierNext)) * 100));

$promoSql='SELECT * FROM promos WHERE active=1 AND (expires_at IS NULL OR expires_at>=CURDATE()) AND (max_uses IS NULL OR uses_count < max_uses) AND (customer_id IS NULL'.($u?' OR customer_id=?':'').') ORDER BY (customer_id IS NOT NULL) DESC, id DESC';
$promoStmt=$d->prepare($promoSql);
$promoStmt->execute($u ? [(int)$u['id']] : []);
$promos=$promoStmt->fetchAll();
$appliedCoupon=$_SESSION['promo_code']??'';
$cartLoaded=cart_load_items(false);
$cartCnt=cart_count();
$cartSub=$cartLoaded['subtotal'];

$activePromoObj=null;
foreach($promos as $prItem){
  if($appliedCoupon && $prItem['code']===$appliedCoupon){ $activePromoObj=$prItem; break; }
}
$couponBadgeShort='';
$couponPreviewDiscount=0.0;
$couponMinNeed=0.0;
$couponPreviewErr='';
if($activePromoObj){
  $valClean=rtrim(rtrim((string)$activePromoObj['value'],'0'),'.');
  $couponBadgeShort=$activePromoObj['type']==='percent' ? '-'.$valClean.'%' : '-'.money($activePromoObj['value']);
  if($cartSub > 0){
    $prEval=find_valid_promo($activePromoObj['code'], $cartSub);
    $couponPreviewDiscount=(float)$prEval['discount'];
    if($prEval['error']){
      $couponPreviewErr=(string)$prEval['error'];
      if((float)$activePromoObj['min_subtotal'] > $cartSub){
        $couponMinNeed=round((float)$activePromoObj['min_subtotal'] - $cartSub, 2);
      }
    }
  } elseif((float)$activePromoObj['min_subtotal'] > 0){
    $couponMinNeed=(float)$activePromoObj['min_subtotal'];
  }
}
$cartEstTotal=max(0.0, round($cartSub - $couponPreviewDiscount, 2));

$activeOrder=null;
$totalOrders=0;
if($u){
  $ao=$d->prepare("SELECT order_no,status,total,created_at FROM orders WHERE customer_id=? AND status IN('pending','confirmed','preparing','ready') ORDER BY id DESC LIMIT 1");
  $ao->execute([$u['id']]);
  $activeOrder=$ao->fetch() ?: null;
  $to=$d->prepare('SELECT COUNT(*) FROM orders WHERE customer_id=?');
  $to->execute([$u['id']]);
  $totalOrders=(int)$to->fetchColumn();
} elseif(!empty($_SESSION['guest_orders'])){
  $lastNo=array_key_last($_SESSION['guest_orders']);
  $ao=$d->prepare('SELECT order_no,status,total,lookup_token,created_at FROM orders WHERE order_no=? LIMIT 1');
  $ao->execute([$lastNo]);
  $cand=$ao->fetch();
  if($cand && in_array($cand['status'],['pending','confirmed','preparing','ready'],true)) $activeOrder=$cand;
  $totalOrders=count($_SESSION['guest_orders']);
}

head('Menu'); ?>
<style>
.menu-filter{position:relative;transition:background-color .25s ease,color .25s ease,border-color .25s ease,transform .25s ease}
.menu-filter::after{content:"";position:absolute;left:1rem;right:1rem;bottom:.28rem;height:2px;border-radius:999px;background:#EFA1C4;transform:scaleX(0);transition:transform .28s ease}
.menu-filter:hover,.menu-filter:focus-visible{background:#FCEAF2;border-color:#EFA1C4;transform:translateY(-1px)}
.menu-filter:hover::after,.menu-filter:focus-visible::after{transform:scaleX(1)}
.menu-card{transition:transform .3s ease,box-shadow .3s ease,border-color .3s ease}
.menu-card:hover{transform:translateY(-3px);border-color:#EFA1C4;box-shadow:0 14px 28px rgba(110,62,87,.1)}
.menu-search{transition:border-color .25s ease,box-shadow .25s ease}
.menu-search:focus{border-color:#EFA1C4;box-shadow:0 0 0 4px rgba(239,161,196,.2)}
.coupon-ticket{border-style:dashed}
@media (prefers-reduced-motion:reduce){
  .menu-filter,.menu-filter::after,.menu-card,.menu-search{transition:none}
  .menu-card:hover,.menu-filter:hover{transform:none}
}
</style>

<!-- Customer Hub: Editorial Greeting, Perks, Coupons, Bag & Orders -->
<section class="rounded-2xl bg-white border border-line p-6 sm:p-7 mb-8">
  <div class="flex flex-wrap items-center justify-between gap-4 pb-6 border-b border-line/70">
    <div>
      <div class="flex flex-wrap items-center gap-2.5">
        <p class="eyebrow"><?=$u ? 'Welcome back' : 'From the Counter'?></p>
        <?php if(!empty($_SESSION['table_no'])): ?><span class="inline-flex items-center gap-1 rounded-lg bg-soft border border-line px-2.5 py-0.5 text-[11px] font-semibold text-[#C978A1]"><?=icon('map-pin','w-3 h-3')?> <?=e($_SESSION['table_no'])?></span><?php endif ?>
      </div>
      <h1 class="editorial-display text-3xl sm:text-4xl text-ink mt-1.5"><?=$u ? 'Welcome, '.e($u['name']) : 'Our Café Menu'?></h1>
    </div>
    <div class="flex flex-wrap gap-2 text-xs font-semibold">
      <a href="#coupons-strip" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-light px-3.5 py-2 text-ink hover:bg-soft"><?=icon('ticket','w-3.5 h-3.5 text-[#C978A1]')?> <?=count($promos)?> Coupons</a>
      <a href="<?=BASE?>/orders.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-light px-3.5 py-2 text-ink hover:bg-soft"><?=icon('receipt','w-3.5 h-3.5 text-[#C978A1]')?> My Orders</a>
      <a href="<?=BASE?>/cart.php" class="<?=BTN?> !px-4 !py-2 text-xs"><?=icon('shopping-bag','w-3.5 h-3.5')?> Bag (<span data-cart-count><?=$cartCnt?></span>)</a>
    </div>
  </div>

  <!-- 4-Column Customer Status Strip -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pt-6">
    <!-- Loyalty Points -->
    <div data-reveal class="rounded-xl bg-light/70 border border-line/80 p-4 flex flex-col justify-between">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Loyalty Points</p>
          <?php if($u): ?>
          <div class="font-display text-2xl text-[#C978A1] mt-1"><?=$points?> <span class="font-sans text-xs font-semibold text-ink">pts</span></div>
          <?php else: ?>
          <div class="font-display text-lg text-ink mt-1">Earn Rewards</div>
          <?php endif ?>
        </div>
        <span class="inline-flex items-center gap-1 rounded-lg bg-soft px-2.5 py-1 text-[11px] font-semibold text-[#C978A1]"><?=icon('award','w-3.5 h-3.5')?> <?=$u ? $tier : 'Guest'?></span>
      </div>
      <?php if($u): ?>
      <div class="mt-3">
        <div class="h-1.5 w-full rounded-full bg-soft overflow-hidden"><div class="h-full rounded-full bg-[#C978A1]" style="width:<?=$tierPct?>%"></div></div>
        <p class="text-[11px] text-mute mt-1.5">Worth <b><?=money($points)?></b> off · <?=$points?>/<?=$tierNext?> pts</p>
      </div>
      <?php else: ?>
      <p class="text-xs text-mute mt-2">Earn 1 pt per <?=money(20)?> spent. <a class="font-semibold text-[#C978A1] underline" href="<?=BASE?>/login.php">Sign in</a> or <a class="font-semibold text-[#C978A1] underline" href="<?=BASE?>/register.php">Join</a>.</p>
      <?php endif ?>
    </div>

    <!-- Applied / Available Coupons -->
    <div data-reveal data-delay="60" class="rounded-xl bg-light/70 border border-line/80 p-4 flex flex-col justify-between">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Coupons &amp; Deals</p>
          <div class="font-display text-xl text-ink mt-1 flex items-center gap-2 flex-wrap">
            <span><?=$appliedCoupon ? e($appliedCoupon) : count($promos).' available'?></span>
            <?php if($couponBadgeShort): ?><span class="font-sans rounded-md bg-green-100 text-green-800 px-2 py-0.5 text-[11px] font-bold"><?=e($couponBadgeShort)?></span><?php endif ?>
          </div>
        </div>
        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-soft text-[#C978A1]"><?=icon('ticket-percent','w-4 h-4')?></span>
      </div>
      <div class="mt-3 flex items-center justify-between text-xs">
        <span class="<?=$appliedCoupon?'text-green-700 font-medium inline-flex items-center gap-1':'text-mute'?>"><?=$appliedCoupon ? icon('check','w-3.5 h-3.5').($couponPreviewDiscount>0 ? ' Saving '.money($couponPreviewDiscount) : ' Active for checkout') : 'Select a coupon below'?></span>
        <a href="#coupons-strip" class="font-semibold text-[#C978A1] hover:underline">View</a>
      </div>
    </div>

    <!-- Live Bag Summary -->
    <div data-reveal data-delay="120" class="rounded-xl bg-light/70 border border-line/80 p-4 flex flex-col justify-between">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Your Bag</p>
          <div class="font-display text-xl text-ink mt-1 flex items-baseline gap-1.5 flex-wrap">
            <span><span data-cart-count><?=$cartCnt?></span> item<?=$cartCnt===1?'':'s'?> ·</span>
            <?php if($couponPreviewDiscount > 0): ?>
              <span class="font-sans text-xs text-mute line-through"><?=money($cartSub)?></span>
              <span class="text-[#C978A1]"><?=money($cartEstTotal)?></span>
              <span class="font-sans rounded-md bg-green-100 text-green-800 px-1.5 py-0.5 text-[10px] font-bold"><?=e($couponBadgeShort)?></span>
            <?php else: ?>
              <span class="text-[#C978A1]"><?=money($cartSub)?></span>
            <?php endif ?>
          </div>
          <?php if($activePromoObj && $couponPreviewErr !== ''): ?>
          <p class="text-[11px] text-amber-700 mt-1"><?=e($couponPreviewErr)?></p>
          <?php elseif($activePromoObj && $couponMinNeed > 0): ?>
          <p class="text-[11px] text-amber-700 mt-1">Add <b><?=money($couponMinNeed)?></b> more for <?=e($activePromoObj['code'])?> (<?=e($couponBadgeShort)?>)</p>
          <?php elseif($couponPreviewDiscount > 0): ?>
          <p class="text-[11px] text-green-700 mt-1">You save <b><?=money($couponPreviewDiscount)?></b> with <?=e($appliedCoupon)?></p>
          <?php endif ?>
        </div>
        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-soft text-[#C978A1]"><?=icon('shopping-bag','w-4 h-4')?></span>
      </div>
      <div class="mt-3 flex items-center justify-between text-xs">
        <a href="<?=BASE?>/cart.php" class="text-mute hover:text-ink underline">View bag</a>
        <a href="<?=BASE?>/checkout.php" class="inline-flex items-center gap-1 font-semibold text-[#C978A1] hover:underline">Checkout <?=icon('arrow-right','w-3.5 h-3.5')?></a>
      </div>
    </div>

    <!-- Active / Recent Orders -->
    <div data-reveal data-delay="180" class="rounded-xl bg-light/70 border border-line/80 p-4 flex flex-col justify-between">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Orders</p>
          <?php if($activeOrder): ?>
          <div class="text-sm font-bold mt-1.5 flex items-center gap-1.5 text-ink"><span class="live-dot"></span><?=e($activeOrder['order_no'])?></div>
          <?php else: ?>
          <div class="font-display text-xl text-ink mt-1"><?=$totalOrders?> order<?=$totalOrders===1?'':'s'?></div>
          <?php endif ?>
        </div>
        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-soft text-[#C978A1]"><?=icon('coffee','w-4 h-4')?></span>
      </div>
      <div class="mt-3 flex items-center justify-between text-xs">
        <span class="text-mute capitalize"><?=$activeOrder ? e($activeOrder['status']).' · '.money($activeOrder['total']) : ($u ? 'No active orders' : 'Track by Order ID')?></span>
        <a href="<?=BASE?>/orders.php<?=$activeOrder && !empty($activeOrder['lookup_token']) ? '?order='.rawurlencode($activeOrder['order_no']).'&token='.rawurlencode($activeOrder['lookup_token']) : ''?>" class="inline-flex items-center gap-1 font-semibold text-[#C978A1] hover:underline">Track <?=icon('arrow-right','w-3.5 h-3.5')?></a>
      </div>
    </div>
  </div>

  <?php if($promos): ?>
  <!-- Horizontal Click-to-Apply Coupons Strip -->
  <div id="coupons-strip" class="mt-5 pt-5 border-t border-line/70">
    <div class="flex items-center justify-between mb-3">
      <h2 class="text-xs font-semibold uppercase tracking-[0.18em] text-mute">Available Coupons &amp; Discounts</h2>
      <span class="text-[11px] text-mute">Apply directly for checkout</span>
    </div>
    <div class="flex gap-3 overflow-x-auto pb-1">
      <?php foreach($promos as $pr):
        $isApplied=($appliedCoupon===$pr['code']);
        $badge=$pr['type']==='percent' ? rtrim(rtrim((string)$pr['value'],'0'),'.').'% OFF' : money($pr['value']).' OFF';
      ?>
      <form method="post" class="coupon-ticket shrink-0 w-64 rounded-xl border <?=$isApplied?'border-[#C978A1] bg-soft/60':'border-line bg-light/50'?> p-3 flex items-center justify-between gap-2.5 transition hover:border-brand">
        <?=csrf()?>
        <input type="hidden" name="act" value="apply_coupon">
        <input type="hidden" name="code" value="<?=e($pr['code'])?>">
        <div class="min-w-0">
          <div class="flex items-center gap-1.5 flex-wrap">
            <?php if(!empty($pr['customer_id'])): ?><span class="inline-flex items-center gap-0.5 rounded-md bg-[#C978A1] px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white"><?=icon('gift','w-2.5 h-2.5')?> For You</span><?php endif ?>
            <span class="rounded-md bg-brand/35 px-2 py-0.5 text-[10px] font-bold text-ink"><?=$badge?></span>
            <b class="text-xs tracking-wide truncate"><?=e($pr['code'])?></b>
          </div>
          <p class="text-[11px] text-mute mt-1 truncate"><?=e($pr['label'])?></p>
          <?php if((float)$pr['min_subtotal']>0): ?><p class="text-[10px] text-mute">Min. <?=money($pr['min_subtotal'])?></p><?php endif ?>
        </div>
        <button class="shrink-0 inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition <?=$isApplied?'bg-[#C978A1] text-white':'bg-white border border-line text-ink hover:bg-brand hover:border-brand'?>"><?=$isApplied?icon('check','w-3 h-3').' Applied':'Apply'?></button>
      </form>
      <?php endforeach ?>
    </div>
  </div>
  <?php endif ?>
</section>

<div class="relative mb-5">
  <form id="menu-search-form" class="flex flex-col sm:flex-row gap-2.5" autocomplete="off">
    <div class="relative flex-1">
      <input id="menu-search-input" data-clearable class="menu-search <?=INP?>" name="q" value="<?=e($q)?>" placeholder="Search drinks, pastries, desserts… (e.g. spa for Spanish Latte)" aria-autocomplete="list" aria-controls="menu-search-suggestions">
    </div>
    <?php if($c): ?><input type="hidden" name="c" value="<?=$c?>"><?php endif ?>
    <button class="<?=BTN?> shrink-0"><?=icon('search','w-4 h-4')?> Search</button>
  </form>
  <div id="menu-search-suggestions" role="listbox" class="hidden absolute left-0 right-0 sm:right-28 top-[calc(100%+0.4rem)] z-40 rounded-2xl bg-white border border-line editorial-shadow overflow-hidden max-h-80 overflow-y-auto"></div>
</div>
<div id="menu-search-status" class="hidden mb-4 flex items-center justify-between gap-2 text-xs text-mute">
  <span id="menu-search-status-text"></span>
  <button type="button" id="menu-search-reset" class="font-semibold text-[#C978A1] hover:underline">Clear search</button>
</div>
<div class="flex gap-2 overflow-x-auto pb-3 mb-8 text-sm"><a href="menu.php" class="menu-filter px-4 py-2 rounded-xl whitespace-nowrap <?=!$c&&!$favOnly?'bg-brand font-semibold text-ink':'bg-white border border-line text-ink-soft'?>">All</a><?php if($u): ?><a href="?fav=1" class="menu-filter inline-flex items-center gap-1.5 px-4 py-2 rounded-xl whitespace-nowrap <?=$favOnly?'bg-brand font-semibold text-ink':'bg-white border border-line text-ink-soft'?>"><?=icon('heart','w-3.5 h-3.5 text-[#C978A1]')?> Favorites (<?=count($favIds)?>)</a><?php endif ?><?php foreach($cats as $k): ?><a href="?c=<?=$k['id']?>" class="menu-filter px-4 py-2 rounded-xl whitespace-nowrap <?=$c==$k['id']?'bg-brand font-semibold text-ink':'bg-white border border-line text-ink-soft'?>"><?=e($k['name'])?></a><?php endforeach ?></div>
<div id="menu-items" class="scroll-mt-24 pb-20"><?php if(!$prods): ?><p class="text-center text-mute py-16"><?=$favOnly?'No favorites yet — tap the heart icon on any drink or pastry to save it here.':'No items match your search.'?></p><?php endif ?>
<div id="menu-live-empty" class="hidden text-center py-16">
  <div class="mx-auto mb-3 inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-soft text-[#C978A1]"><?=icon('search-x','w-5 h-5')?></div>
  <p class="font-display text-2xl text-ink">No matching items</p>
  <p id="menu-live-empty-sub" class="text-sm text-mute mt-1">Try another keyword or browse all categories.</p>
  <button type="button" id="menu-live-empty-clear" class="mt-4 inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-soft transition">Show all items</button>
</div>
<?php foreach($grouped as $name=>$items): ?><section data-menu-section class="mb-12"><div class="flex items-end justify-between border-b border-line pb-3 mb-5" data-reveal><h2 class="editorial-display text-2xl sm:text-3xl text-ink"><?=e($name)?></h2><span data-section-count class="text-xs uppercase tracking-[0.18em] text-mute"><?=count($items)?> item<?=count($items)!==1?'s':''?></span></div>
<div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-5"><?php $ci=0; foreach($items as $p):
  $qty=cart_product_qty((int)$p['id']);
  $inStock=$p['available'] && ($p['stock_qty']===null || (int)$p['stock_qty']>0);
  $lowStock=$inStock && $p['stock_qty']!==null && (int)$p['stock_qty']<=(int)$p['low_stock_threshold'];
  $isFav=in_array((int)$p['id'],$favIds,true);
  $delay=($ci++%4)*55;
  $searchHay=strtolower(trim($p['name'].' '.($p['description']??'').' '.$name));
?><div data-reveal data-delay="<?=$delay?>" data-product-id="<?=$p['id']?>" data-menu-card data-search="<?=e($searchHay)?>" data-item-name="<?=e($p['name'])?>" data-item-cat="<?=e($name)?>" data-item-price="<?=e(money($p['price']))?>" class="<?=card('menu-card cafe-card-hover group overflow-hidden flex flex-col')?>"><div class="img-skeleton relative overflow-hidden h-48 bg-soft"><?=img($p,'w-full h-full object-cover editorial-img-zoom')?><?php if($activePromoObj): $photoDiscPrice=$activePromoObj['type']==='percent' ? max(0, round((float)$p['price'] * (1 - ((float)$activePromoObj['value']/100)), 2)) : max(0, round((float)$p['price'] - (float)$activePromoObj['value'], 2)); ?><span class="absolute left-2.5 top-2.5 z-10 inline-flex items-center gap-1 rounded-lg bg-[#C978A1] text-white px-2.5 py-1 text-[11px] font-bold shadow-md"><?=icon('tag','w-3 h-3')?> <?=e($couponBadgeShort)?></span><div class="absolute left-2.5 bottom-2.5 z-10 inline-flex items-baseline gap-1.5 rounded-xl bg-white/95 backdrop-blur-sm border border-line px-2.5 py-1 shadow-sm"><b class="text-xs font-bold text-[#C978A1]"><?=money($activePromoObj['type']==='percent'?$photoDiscPrice:(float)$p['price'])?></b><?php if($activePromoObj['type']==='percent'): ?><span class="text-[10px] text-mute line-through"><?=money($p['price'])?></span><?php else: ?><span class="text-[10px] font-semibold text-green-700"><?=e($couponBadgeShort)?> off</span><?php endif ?></div><?php endif ?><?php if($u): ?><form method="post" class="absolute right-2.5 top-2.5 z-10"><?=csrf()?><input type="hidden" name="act" value="toggle_fav"><input type="hidden" name="id" value="<?=$p['id']?>"><button aria-label="Toggle favorite <?=e($p['name'])?>" class="h-8 w-8 rounded-full bg-white/95 backdrop-blur border border-line/80 shadow-sm flex items-center justify-center transition hover:scale-105 <?=$isFav?'text-[#C978A1]':'text-mute hover:text-[#C978A1]'?>"><i data-lucide="heart" class="w-4 h-4 <?=$isFav?'fill-[#C978A1]':''?>" aria-hidden="true"></i></button></form><?php endif ?></div><div class="p-4 flex flex-col flex-1"><div class="flex gap-1.5 flex-wrap text-[10px] mb-1.5"><?php if($p['featured']): ?><span class="inline-flex items-center gap-1 bg-soft text-[#C978A1] font-semibold px-2 py-0.5 rounded-md"><?=icon('star','w-3 h-3')?> Featured</span><?php endif; if($p['best_seller']): ?><span class="bg-soft text-ink font-medium px-2 py-0.5 rounded-md">Best Seller</span><?php endif; if($lowStock): ?><span class="bg-amber-50 border border-amber-200 text-amber-800 font-medium px-2 py-0.5 rounded-md">Only <?=(int)$p['stock_qty']?> left</span><?php endif ?></div><h3 class="font-display text-lg text-ink leading-snug"><?=e($p['name'])?></h3><p class="text-xs text-mute flex-1 mt-1 leading-5"><?=e($p['description'])?></p><div class="flex items-center justify-between gap-2 mt-4 pt-3 border-t border-line/60"><?php if($activePromoObj && $activePromoObj['type']==='percent'): $discItemPrice=max(0, round((float)$p['price'] * (1 - ((float)$activePromoObj['value']/100)), 2)); ?><div class="flex flex-col leading-tight"><div class="flex items-center gap-1.5"><b class="text-[#C978A1] text-sm"><?=money($discItemPrice)?></b><span class="rounded bg-green-100 text-green-800 px-1.5 py-0.5 text-[10px] font-bold"><?=e($couponBadgeShort)?></span></div><span class="text-[11px] text-mute line-through"><?=money($p['price'])?></span></div><?php else: ?><b class="text-[#C978A1] text-sm"><?=money($p['price'])?></b><?php endif ?><?php if($inStock): ?><div class="flex items-center gap-1.5"><div class="inline-flex items-center rounded-xl border border-line bg-light p-0.5"><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="return" value="menu.php"><input type="hidden" name="act" value="dec"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="h-7 w-7 inline-flex items-center justify-center rounded-lg hover:bg-white transition disabled:cursor-not-allowed disabled:opacity-35" aria-label="Decrease <?=e($p['name'])?> quantity" <?=$qty?'':'disabled'?>><?=icon('minus','w-3.5 h-3.5')?></button></form><span data-cart-qty="<?=$p['id']?>" class="w-6 text-center text-xs font-semibold"><?=$qty?></span><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="return" value="menu.php"><input type="hidden" name="act" value="inc"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="h-7 w-7 inline-flex items-center justify-center rounded-lg hover:bg-white transition" aria-label="Increase <?=e($p['name'])?> quantity"><?=icon('plus','w-3.5 h-3.5')?></button></form></div><?php if(!empty($p['has_options'])): ?><button type="button" data-customize data-id="<?=$p['id']?>" data-name="<?=e($p['name'])?>" data-price="<?=(float)$p['price']?>" class="<?=BTN?> !px-3 !py-1.5 text-xs">Customize</button><?php else: ?><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="act" value="add"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="<?=BTN?> !px-3 !py-1.5 text-xs">Add</button></form><?php endif ?></div><?php else: ?><span class="text-xs font-medium text-red-700 bg-red-50 px-2.5 py-1 rounded-lg">Sold out</span><?php endif ?></div></div></div><?php endforeach ?></div></section><?php endforeach ?></div>

<!-- Floating Bottom Bag Bar -->
<div id="floating-cart-bar" class="fixed bottom-4 left-1/2 -translate-x-1/2 z-30 w-[92%] max-w-lg rounded-2xl bg-[#271E24] text-white px-4 py-3 shadow-2xl border border-white/10 flex items-center justify-between gap-3 transition-all <?=$cartCnt?'':'hidden'?>">
  <div class="flex items-center gap-2.5 text-sm pl-1 min-w-0">
    <span class="inline-flex h-7 min-w-7 items-center justify-center rounded-lg bg-brand text-ink font-bold text-xs px-1.5 shrink-0" data-cart-count><?=$cartCnt?></span>
    <span class="font-medium truncate">items in bag</span>
    <?php if($activePromoObj): ?><span class="hidden sm:inline-flex items-center gap-1 rounded-lg bg-green-500/20 border border-green-400/40 text-green-200 px-2 py-0.5 text-[11px] font-semibold shrink-0"><?=e($activePromoObj['code'])?> · <?=e($couponBadgeShort)?></span><?php endif ?>
  </div>
  <div class="flex items-center gap-2">
    <a href="<?=BASE?>/cart.php" class="rounded-xl border border-white/20 px-3.5 py-1.5 text-xs font-semibold hover:bg-white/10 transition">View Bag</a>
    <a href="<?=BASE?>/checkout.php" class="inline-flex items-center gap-1 rounded-xl bg-brand text-ink px-4 py-1.5 text-xs font-bold hover:bg-[#E58EB7] transition">Checkout <?=icon('arrow-right','w-3.5 h-3.5')?></a>
  </div>
</div>

<!-- Drink Customization Modal -->
<div id="customize-modal" class="modal-backdrop fixed inset-0 z-50 hidden items-center justify-center bg-[#271E24]/50 backdrop-blur-sm p-4">
  <div class="modal-panel w-full max-w-md rounded-2xl bg-white border border-line p-6 editorial-shadow max-h-[90vh] overflow-y-auto">
    <div class="flex items-start justify-between gap-3 mb-5 pb-4 border-b border-line/70">
      <div>
        <p class="eyebrow">Customize Drink</p>
        <h2 id="cm-title" class="editorial-display text-2xl text-ink mt-1">Drink</h2>
        <p id="cm-price" class="text-sm text-[#C978A1] font-semibold mt-0.5"></p>
      </div>
      <button type="button" onclick="window.closeCustomizeModal()" class="rounded-lg p-2 text-mute hover:bg-soft hover:text-ink transition" aria-label="Close"><?=icon('x','w-4 h-4')?></button>
    </div>
    <form method="post" action="cart.php" class="space-y-4">
      <?=csrf()?>
      <input type="hidden" name="act" value="add">
      <input type="hidden" name="return" value="menu.php">
      <input type="hidden" name="id" id="cm-id" value="">
      <div>
        <label class="block text-xs font-semibold uppercase tracking-wide text-mute mb-1.5">Temperature</label>
        <div class="grid grid-cols-2 gap-2">
          <?php foreach($optCatalog['temp'] as $label=>$extra): ?>
          <label class="opt-chip flex items-center gap-2 rounded-2xl border border-line px-3 py-2.5 text-sm cursor-pointer transition hover:bg-soft"><input type="radio" name="opt_temp" value="<?=e($label)?>" <?=$label===$defaultOptionTemp?'checked':''?>> <?=e($label)?></label>
          <?php endforeach ?>
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold uppercase tracking-wide text-mute mb-1.5">Size</label>
        <div class="grid grid-cols-2 gap-2">
          <?php foreach($optCatalog['size'] as $label=>$extra): ?>
          <label class="opt-chip flex items-center justify-between gap-2 rounded-2xl border border-line px-3 py-2.5 text-sm cursor-pointer transition hover:bg-soft"><span><input type="radio" name="opt_size" value="<?=e($label)?>" data-extra="<?=$extra?>" <?=$label===$defaultOptionSize?'checked':''?>> <?=e($label)?></span><?php if($extra>0): ?><span class="text-xs text-mute">+<?=money($extra)?></span><?php endif ?></label>
          <?php endforeach ?>
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold uppercase tracking-wide text-mute mb-1.5">Sweetness</label>
        <select name="opt_sugar" class="<?=INP?> !py-2.5 text-sm">
          <?php foreach($optCatalog['sugar'] as $label=>$extra): ?>
          <option value="<?=e($label)?>" <?=$label===$defaultOptionSugar?'selected':''?>><?=e($label)?> sugar</option>
          <?php endforeach ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold uppercase tracking-wide text-mute mb-1.5">Add-ons <span class="font-normal">(optional)</span></label>
        <div class="space-y-1.5">
          <?php foreach($optCatalog['addons'] as $label=>$extra): ?>
          <label class="opt-chip flex items-center justify-between gap-2 rounded-2xl border border-line px-3 py-2.5 text-sm cursor-pointer transition hover:bg-soft"><span><input type="checkbox" name="opt_addons[]" value="<?=e($label)?>" data-extra="<?=$extra?>"> <?=e($label)?></span><span class="text-xs text-mute">+<?=money($extra)?></span></label>
          <?php endforeach ?>
        </div>
      </div>
      <button class="<?=BTN?> w-full">Add to cart</button>
    </form>
  </div>
</div>

<script>
(function(){
  var modal=document.getElementById('customize-modal');
  if(modal && modal.parentElement !== document.body) document.body.appendChild(modal);
  var titleEl=document.getElementById('cm-title');
  var priceEl=document.getElementById('cm-price');
  var idEl=document.getElementById('cm-id');
  var sym=<?=json_encode(currency_symbol())?>;
  var basePrice=0;
  function updateModalPrice(){
    var extra=0;
    modal.querySelectorAll('input[data-extra]:checked').forEach(function(inp){ extra+=parseFloat(inp.dataset.extra||'0'); });
    priceEl.textContent=sym+(basePrice+extra).toFixed(2);
  }
  window.closeCustomizeModal=function(){
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow='';
  };
  document.querySelectorAll('[data-customize]').forEach(function(btn){
    btn.addEventListener('click',function(){
      idEl.value=btn.dataset.id;
      titleEl.textContent=btn.dataset.name;
      basePrice=parseFloat(btn.dataset.price||'0');
      modal.querySelectorAll('input[name="opt_addons[]"]').forEach(function(c){ c.checked=false; });
      var defTemp=modal.querySelector('input[name="opt_temp"]'); if(defTemp) defTemp.checked=true;
      var defSize=modal.querySelector('input[name="opt_size"]'); if(defSize) defSize.checked=true;
      var defSugar=modal.querySelector('select[name="opt_sugar"]'); if(defSugar) defSugar.selectedIndex=0;
      updateModalPrice();
      modal.classList.remove('hidden');
      modal.classList.add('flex');
      document.body.style.overflow='hidden';
      if(window.refreshCafeIcons) window.refreshCafeIcons();
    });
  });
  modal.addEventListener('change',updateModalPrice);
  modal.addEventListener('click',function(e){ if(e.target===modal) window.closeCustomizeModal(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape' && !modal.classList.contains('hidden')) window.closeCustomizeModal(); });

  // Keep floating bottom cart bar synced when AJAX cart updates fire
  var floatBar=document.getElementById('floating-cart-bar');
  if(floatBar){
    var obs=new MutationObserver(function(){
      var badge=floatBar.querySelector('[data-cart-count]');
      var cnt=parseInt((badge&&badge.textContent)||'0',10);
      floatBar.classList.toggle('hidden', cnt<=0);
    });
    var b=floatBar.querySelector('[data-cart-count]');
    if(b) obs.observe(b,{childList:true,characterData:true,subtree:true});
  }

  // Instant Live Search-as-You-Type + Autocomplete Suggestions
  var searchInput=document.getElementById('menu-search-input');
  var suggBox=document.getElementById('menu-search-suggestions');
  var statusBar=document.getElementById('menu-search-status');
  var statusText=document.getElementById('menu-search-status-text');
  var resetBtn=document.getElementById('menu-search-reset');
  var emptyBox=document.getElementById('menu-live-empty');
  var emptySub=document.getElementById('menu-live-empty-sub');
  var emptyClear=document.getElementById('menu-live-empty-clear');
  var sections=Array.prototype.slice.call(document.querySelectorAll('[data-menu-section]'));
  var cards=Array.prototype.slice.call(document.querySelectorAll('[data-menu-card]'));

  if(searchInput && cards.length){
    var activeIdx=-1;

    function escHtml(s){
      return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    function highlightMatch(text, tokens){
      var safe=escHtml(text);
      tokens.forEach(function(tok){
        if(!tok) return;
        var re=new RegExp('('+tok.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+')','ig');
        safe=safe.replace(re,'<mark class="bg-soft text-[#C978A1] font-semibold rounded px-0.5">$1</mark>');
      });
      return safe;
    }

    function closeSuggestions(){
      if(!suggBox) return;
      suggBox.classList.add('hidden');
      activeIdx=-1;
    }

    function runLiveSearch(showDropdown){
      var raw=searchInput.value.trim();
      var tokens=raw.toLowerCase().split(/\s+/).filter(Boolean);
      var matches=[];

      sections.forEach(function(sec){
        var secCards=sec.querySelectorAll('[data-menu-card]');
        var visibleInSec=0;
        secCards.forEach(function(card){
          var hay=card.dataset.search||'';
          var ok=!tokens.length || tokens.every(function(t){ return hay.indexOf(t)!==-1; });
          card.classList.toggle('hidden', !ok);
          if(ok){
            card.classList.add('is-visible');
            visibleInSec++;
            matches.push(card);
          }
        });
        sec.classList.toggle('hidden', visibleInSec===0);
        var hdr=sec.querySelector('[data-reveal]');
        if(hdr && visibleInSec>0) hdr.classList.add('is-visible');
        var cntEl=sec.querySelector('[data-section-count]');
        if(cntEl) cntEl.textContent=visibleInSec+' item'+(visibleInSec===1?'':'s');
      });

      if(statusBar && statusText){
        if(raw){
          statusBar.classList.remove('hidden');
          statusText.textContent='Showing '+matches.length+' matching item'+(matches.length===1?'':'s')+' for “'+raw+'”';
        } else {
          statusBar.classList.add('hidden');
        }
      }

      if(emptyBox){
        var none=raw.length>0 && matches.length===0;
        emptyBox.classList.toggle('hidden', !none);
        if(none && emptySub) emptySub.textContent='No drinks or pastries match “'+raw+'”.';
      }

      if(suggBox){
        if(!raw || !showDropdown){
          closeSuggestions();
          return;
        }
        if(!matches.length){
          suggBox.innerHTML='<div class="px-4 py-3 text-xs text-mute">No matches for “'+escHtml(raw)+'”</div>';
          suggBox.classList.remove('hidden');
          activeIdx=-1;
          return;
        }
        var top=matches.slice(0, 7);
        suggBox.innerHTML=top.map(function(card, i){
          var imgEl=card.querySelector('img');
          var thumb=imgEl ? imgEl.currentSrc || imgEl.src : '';
          var name=card.dataset.itemName||'';
          var cat=card.dataset.itemCat||'';
          var price=card.dataset.itemPrice||'';
          var pid=card.dataset.productId||'';
          return '<button type="button" role="option" data-sugg-idx="'+i+'" data-sugg-pid="'+escHtml(pid)+'" data-sugg-name="'+escHtml(name)+'" class="w-full px-3.5 py-2.5 flex items-center gap-3 text-left hover:bg-soft/75 focus:bg-soft/75 transition border-b border-line/50 last:border-b-0">'
            +(thumb ? '<img src="'+escHtml(thumb)+'" alt="" class="h-10 w-10 rounded-xl object-cover shrink-0 bg-soft border border-line/60">' : '')
            +'<div class="min-w-0 flex-1">'
            +'<div class="text-sm font-medium text-ink truncate">'+highlightMatch(name, tokens)+'</div>'
            +'<div class="text-[11px] text-mute truncate">'+escHtml(cat)+'</div>'
            +'</div>'
            +'<span class="text-xs font-semibold text-[#C978A1] shrink-0">'+escHtml(price)+'</span>'
            +'</button>';
        }).join('');
        suggBox.classList.remove('hidden');
        activeIdx=-1;
      }
    }

    function selectSuggestion(btn){
      if(!btn) return;
      var name=btn.dataset.suggName||'';
      var pid=btn.dataset.suggPid||'';
      searchInput.value=name;
      searchInput.dispatchEvent(new Event('input', {bubbles:true}));
      closeSuggestions();
      var target=document.querySelector('[data-menu-card][data-product-id="'+pid+'"]');
      if(target){
        target.scrollIntoView({behavior:'smooth', block:'center'});
        target.classList.add('ring-2','ring-[#C978A1]');
        setTimeout(function(){ target.classList.remove('ring-2','ring-[#C978A1]'); }, 1400);
      }
    }

    searchInput.addEventListener('input', function(){ runLiveSearch(true); });
    searchInput.addEventListener('focus', function(){ if(searchInput.value.trim()) runLiveSearch(true); });

    searchInput.addEventListener('keydown', function(e){
      if(!suggBox || suggBox.classList.contains('hidden')) return;
      var opts=suggBox.querySelectorAll('[data-sugg-idx]');
      if(!opts.length) return;
      if(e.key==='ArrowDown'){
        e.preventDefault();
        activeIdx=(activeIdx+1)%opts.length;
      } else if(e.key==='ArrowUp'){
        e.preventDefault();
        activeIdx=(activeIdx<=0?opts.length-1:activeIdx-1);
      } else if(e.key==='Enter' && activeIdx>=0){
        e.preventDefault();
        selectSuggestion(opts[activeIdx]);
        return;
      } else if(e.key==='Escape'){
        closeSuggestions();
        return;
      } else {
        return;
      }
      opts.forEach(function(o, i){ o.classList.toggle('bg-soft', i===activeIdx); });
    });

    if(suggBox){
      suggBox.addEventListener('click', function(e){
        var btn=e.target.closest('[data-sugg-idx]');
        if(btn) selectSuggestion(btn);
      });
    }
    document.addEventListener('click', function(e){
      if(!e.target.closest('#menu-search-form') && !e.target.closest('#menu-search-suggestions')){
        closeSuggestions();
      }
    });

    function clearLiveSearch(){
      searchInput.value='';
      searchInput.dispatchEvent(new Event('input', {bubbles:true}));
      closeSuggestions();
      searchInput.focus();
    }
    if(resetBtn) resetBtn.addEventListener('click', clearLiveSearch);
    if(emptyClear) emptyClear.addEventListener('click', clearLiveSearch);
  }
})();
</script>
<?php foot();
