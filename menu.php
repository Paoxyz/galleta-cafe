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
    $chk=$d->prepare('SELECT code,label FROM promos WHERE code=? AND active=1 AND (expires_at IS NULL OR expires_at>=CURDATE()) LIMIT 1');
    $chk->execute([$code]);
    $pr=$chk->fetch();
    if($pr){
      $_SESSION['promo_code']=$pr['code'];
      flash("Coupon {$pr['code']} ({$pr['label']}) saved for checkout!");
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

$promos=$d->query('SELECT * FROM promos WHERE active=1 AND (expires_at IS NULL OR expires_at>=CURDATE()) ORDER BY id ASC')->fetchAll();
$appliedCoupon=$_SESSION['promo_code']??'';
$cartLoaded=cart_load_items(false);
$cartCnt=cart_count();
$cartSub=$cartLoaded['subtotal'];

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

<!-- Customer Hub: Greeting, Points, Coupons, Cart & Active Orders -->
<section class="rounded-[2rem] bg-gradient-to-br from-soft via-[#FFF4F9] to-white border border-line/80 p-5 sm:p-6 mb-6 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-4 mb-5">
    <div class="flex items-center gap-3.5">
      <div class="hidden sm:block -my-2"><?=cafe_mascot_svg($u?'happy':'wave',72)?></div>
      <div>
        <div class="flex flex-wrap items-center gap-2">
          <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute"><?=$u ? 'Welcome back' : 'Fresh from the café'?></p>
          <?php if(!empty($_SESSION['table_no'])): ?><span class="rounded-full bg-white border border-line px-2.5 py-0.5 text-[11px] font-semibold text-[#C978A1]">📍 <?=e($_SESSION['table_no'])?></span><?php endif ?>
        </div>
        <h1 class="font-display text-2xl sm:text-3xl font-semibold mt-0.5"><?=$u ? 'Hi, '.e($u['name']).'! Ready for a treat?' : 'Choose something you’ll love'?></h1>
      </div>
    </div>
    <div class="flex flex-wrap gap-2 text-xs font-semibold">
      <a href="#coupons-strip" class="nav-action rounded-full border border-line bg-white px-3.5 py-2 hover:bg-soft">🎟 <?=count($promos)?> Coupons</a>
      <a href="<?=BASE?>/orders.php" class="nav-action rounded-full border border-line bg-white px-3.5 py-2 hover:bg-soft">📦 My Orders</a>
      <a href="<?=BASE?>/cart.php" class="<?=BTN?> !px-4 !py-2 text-xs">🛒 Cart (<span data-cart-count><?=$cartCnt?></span>)</a>
    </div>
  </div>

  <!-- 4-Card Customer Perks & Quick Status Grid -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
    <!-- Loyalty Points -->
    <div data-reveal class="<?=card('cafe-card-hover p-4 flex flex-col justify-between')?>">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Loyalty points</p>
          <?php if($u): ?>
          <div class="text-2xl font-bold text-[#C978A1] mt-0.5"><?=$points?> <span class="text-sm font-semibold text-ink">pts</span></div>
          <?php else: ?>
          <div class="text-base font-semibold mt-1">Earn rewards</div>
          <?php endif ?>
        </div>
        <span class="rounded-full bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-[#C978A1]"><?=$u ? $tier : 'Guest'?></span>
      </div>
      <?php if($u): ?>
      <div class="mt-3">
        <div class="h-1.5 w-full rounded-full bg-soft overflow-hidden"><div class="h-full rounded-full bg-gradient-to-r from-brand to-[#C978A1]" style="width:<?=$tierPct?>%"></div></div>
        <p class="text-[11px] text-mute mt-1.5">Worth <b><?=money($points)?></b> off · <?=$points?>/<?=$tierNext?> pts to next tier</p>
      </div>
      <?php else: ?>
      <p class="text-xs text-mute mt-2">Earn 1 pt per <?=money(20)?> spent. <a class="font-semibold text-[#C978A1] underline" href="<?=BASE?>/login.php">Sign in</a> or <a class="font-semibold text-[#C978A1] underline" href="<?=BASE?>/register.php">Sign up</a>.</p>
      <?php endif ?>
    </div>

    <!-- Applied / Available Coupons -->
    <div data-reveal data-delay="60" class="<?=card('cafe-card-hover p-4 flex flex-col justify-between')?>">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Coupons & deals</p>
          <div class="text-lg font-bold mt-0.5"><?=$appliedCoupon ? e($appliedCoupon) : count($promos).' available'?></div>
        </div>
        <span class="text-xl">🎟️</span>
      </div>
      <div class="mt-2.5 flex items-center justify-between text-xs">
        <span class="<?=$appliedCoupon?'text-green-700 font-medium':'text-mute'?>"><?=$appliedCoupon ? 'Applied for checkout ✓' : 'Tap any coupon below'?></span>
        <a href="#coupons-strip" class="font-semibold text-[#C978A1] hover:underline">View →</a>
      </div>
    </div>

    <!-- Live Cart Summary -->
    <div data-reveal data-delay="120" class="<?=card('cafe-card-hover p-4 flex flex-col justify-between')?>">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Your cart</p>
          <div class="text-lg font-bold mt-0.5"><span data-cart-count><?=$cartCnt?></span> item<?=$cartCnt===1?'':'s'?> · <span class="text-[#C978A1]"><?=money($cartSub)?></span></div>
        </div>
        <span class="text-xl">🛍️</span>
      </div>
      <div class="mt-2.5 flex items-center justify-between text-xs">
        <a href="<?=BASE?>/cart.php" class="text-mute hover:text-ink underline">View cart</a>
        <a href="<?=BASE?>/checkout.php" class="font-semibold text-[#C978A1] hover:underline">Checkout →</a>
      </div>
    </div>

    <!-- Active / Recent Orders -->
    <div data-reveal data-delay="180" class="<?=card('cafe-card-hover p-4 flex flex-col justify-between')?>">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Orders</p>
          <?php if($activeOrder): ?>
          <div class="text-sm font-bold mt-1 flex items-center gap-1.5"><span class="live-dot"></span><?=e($activeOrder['order_no'])?></div>
          <?php else: ?>
          <div class="text-lg font-bold mt-0.5"><?=$totalOrders?> order<?=$totalOrders===1?'':'s'?></div>
          <?php endif ?>
        </div>
        <span class="text-xl">☕</span>
      </div>
      <div class="mt-2.5 flex items-center justify-between text-xs">
        <span class="text-mute capitalize"><?=$activeOrder ? e($activeOrder['status']).' · '.money($activeOrder['total']) : ($u ? 'No active orders' : 'Track by Order ID')?></span>
        <a href="<?=BASE?>/orders.php<?=$activeOrder && !empty($activeOrder['lookup_token']) ? '?order='.rawurlencode($activeOrder['order_no']).'&token='.rawurlencode($activeOrder['lookup_token']) : ''?>" class="font-semibold text-[#C978A1] hover:underline">Track →</a>
      </div>
    </div>
  </div>

  <?php if($promos): ?>
  <!-- Horizontal Click-to-Apply Coupons Strip -->
  <div id="coupons-strip" class="mt-4 pt-4 border-t border-line/70">
    <div class="flex items-center justify-between mb-2.5">
      <h2 class="text-xs font-semibold uppercase tracking-[.18em] text-mute">Available coupons & discounts</h2>
      <span class="text-[11px] text-mute">Click to apply at checkout</span>
    </div>
    <div class="flex gap-2.5 overflow-x-auto pb-1">
      <?php foreach($promos as $pr):
        $isApplied=($appliedCoupon===$pr['code']);
        $badge=$pr['type']==='percent' ? rtrim(rtrim((string)$pr['value'],'0'),'.').'% OFF' : money($pr['value']).' OFF';
      ?>
      <form method="post" class="coupon-ticket shrink-0 w-60 rounded-2xl border-2 <?=$isApplied?'border-[#C978A1] bg-soft/70':'border-line bg-white'?> p-3 flex items-center justify-between gap-2.5 transition hover:border-brand">
        <?=csrf()?>
        <input type="hidden" name="act" value="apply_coupon">
        <input type="hidden" name="code" value="<?=e($pr['code'])?>">
        <div class="min-w-0">
          <div class="flex items-center gap-1.5">
            <span class="rounded-full bg-brand/35 px-2 py-0.5 text-[10px] font-bold text-ink"><?=$badge?></span>
            <b class="text-xs tracking-wide truncate"><?=e($pr['code'])?></b>
          </div>
          <p class="text-[11px] text-mute mt-1 truncate"><?=e($pr['label'])?></p>
          <?php if((float)$pr['min_subtotal']>0): ?><p class="text-[10px] text-mute">Min. <?=money($pr['min_subtotal'])?></p><?php endif ?>
        </div>
        <button class="shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold transition <?=$isApplied?'bg-[#C978A1] text-white':'bg-soft text-ink hover:bg-brand'?>"><?=$isApplied?'Applied ✓':'Apply'?></button>
      </form>
      <?php endforeach ?>
    </div>
  </div>
  <?php endif ?>
</section>

<form class="flex flex-col sm:flex-row gap-2 mb-4"><input class="menu-search <?=INP?>" name="q" value="<?=e($q)?>" placeholder="Search drinks, meals, desserts…"><?php if($c): ?><input type="hidden" name="c" value="<?=$c?>"><?php endif ?><button class="<?=BTN?> hover:-translate-y-0.5 transition-transform">Search</button></form>
<div class="flex gap-2 overflow-x-auto pb-3 mb-6 text-sm"><a href="menu.php" class="menu-filter px-4 py-2 rounded-full whitespace-nowrap <?=!$c&&!$favOnly?'bg-brand font-semibold':'bg-white border border-line'?>">All</a><?php if($u): ?><a href="?fav=1" class="menu-filter px-4 py-2 rounded-full whitespace-nowrap <?=$favOnly?'bg-brand font-semibold':'bg-white border border-line'?>">♥ Favorites (<?=count($favIds)?>)</a><?php endif ?><?php foreach($cats as $k): ?><a href="?c=<?=$k['id']?>" class="menu-filter px-4 py-2 rounded-full whitespace-nowrap <?=$c==$k['id']?'bg-brand font-semibold':'bg-white border border-line'?>"><?=e($k['name'])?></a><?php endforeach ?></div>
<div id="menu-items" class="scroll-mt-24 pb-20"><?php if(!$prods): ?><p class="text-center text-mute py-16"><?=$favOnly?'No favorites yet—tap the ♥ icon on any drink or pastry to save it here.':'No items match your search.'?></p><?php endif ?>
<?php foreach($grouped as $name=>$items): ?><section class="mb-10"><div class="flex items-end justify-between mb-3" data-reveal><h2 class="font-display text-2xl sm:text-3xl font-semibold"><?=e($name)?></h2><span class="text-sm text-mute"><?=count($items)?> item<?=count($items)!==1?'s':''?></span></div>
<div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3.5 sm:gap-4"><?php $ci=0; foreach($items as $p):
  $qty=cart_product_qty((int)$p['id']);
  $inStock=$p['available'] && ($p['stock_qty']===null || (int)$p['stock_qty']>0);
  $lowStock=$inStock && $p['stock_qty']!==null && (int)$p['stock_qty']<=(int)$p['low_stock_threshold'];
  $isFav=in_array((int)$p['id'],$favIds,true);
  $delay=($ci++%4)*60;
?><div data-reveal data-delay="<?=$delay?>" data-product-id="<?=$p['id']?>" class="<?=card('menu-card cafe-card-hover group overflow-hidden flex flex-col')?>"><div class="relative overflow-hidden h-44"><?=img($p,'w-full h-full object-cover transition duration-500 group-hover:scale-105')?><?php if($u): ?><form method="post" class="absolute right-2.5 top-2.5"><?=csrf()?><input type="hidden" name="act" value="toggle_fav"><input type="hidden" name="id" value="<?=$p['id']?>"><button aria-label="Toggle favorite <?=e($p['name'])?>" class="h-8 w-8 rounded-full bg-white/90 backdrop-blur border border-line/80 shadow-sm flex items-center justify-center text-sm transition hover:scale-110 <?=$isFav?'text-[#C978A1]':'text-mute hover:text-[#C978A1]'?>"><?=$isFav?'♥':'♡'?></button></form><?php endif ?></div><div class="p-3.5 flex flex-col flex-1"><div class="flex gap-1 flex-wrap text-[10px] mb-1.5"><?php if($p['featured']): ?><span class="bg-soft text-[#C978A1] font-semibold px-2 py-0.5 rounded-full">★ Featured</span><?php endif; if($p['best_seller']): ?><span class="bg-soft text-ink font-medium px-2 py-0.5 rounded-full">Best seller</span><?php endif; if($lowStock): ?><span class="bg-amber-100 text-amber-800 font-medium px-2 py-0.5 rounded-full">Only <?=(int)$p['stock_qty']?> left</span><?php endif ?></div><h3 class="font-semibold leading-tight"><?=e($p['name'])?></h3><p class="text-xs text-mute flex-1 mt-1 leading-5"><?=e($p['description'])?></p><div class="flex items-center justify-between gap-2 mt-3.5 pt-2.5 border-t border-line/60"><b class="text-[#C978A1]"><?=money($p['price'])?></b><?php if($inStock): ?><div class="flex items-center gap-1.5"><div class="inline-flex items-center rounded-full border border-line bg-light p-0.5"><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="return" value="menu.php"><input type="hidden" name="act" value="dec"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="h-8 w-8 rounded-full text-lg leading-none hover:bg-white transition disabled:cursor-not-allowed disabled:opacity-40" aria-label="Decrease <?=e($p['name'])?> quantity" <?=$qty?'':'disabled'?>>−</button></form><span data-cart-qty="<?=$p['id']?>" class="w-6 text-center text-sm font-semibold"><?=$qty?></span><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="return" value="menu.php"><input type="hidden" name="act" value="inc"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="h-8 w-8 rounded-full text-lg leading-none hover:bg-white transition" aria-label="Increase <?=e($p['name'])?> quantity">+</button></form></div><?php if(!empty($p['has_options'])): ?><button type="button" data-customize data-id="<?=$p['id']?>" data-name="<?=e($p['name'])?>" data-price="<?=(float)$p['price']?>" class="<?=BTN?> !px-3 !py-1.5 text-xs">Customize</button><?php else: ?><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="act" value="add"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="<?=BTN?> !px-3 !py-1.5 text-sm">Add</button></form><?php endif ?></div><?php else: ?><span class="text-xs font-medium text-red-700 bg-red-50 px-2.5 py-1 rounded-full">Sold out</span><?php endif ?></div></div></div><?php endforeach ?></div></section><?php endforeach ?></div>

<!-- Floating Bottom Cart Bar -->
<div id="floating-cart-bar" class="fixed bottom-4 left-1/2 -translate-x-1/2 z-30 w-[92%] max-w-lg rounded-full bg-[#352B32] text-white px-4 py-2.5 shadow-2xl flex items-center justify-between gap-3 transition-all <?=$cartCnt?'':'hidden'?>">
  <div class="flex items-center gap-2.5 text-sm pl-1">
    <span class="inline-flex h-7 min-w-7 items-center justify-center rounded-full bg-brand text-ink font-bold text-xs px-1.5" data-cart-count><?=$cartCnt?></span>
    <span class="font-medium">items in your cart</span>
  </div>
  <div class="flex items-center gap-2">
    <a href="<?=BASE?>/cart.php" class="rounded-full border border-white/25 px-3.5 py-1.5 text-xs font-semibold hover:bg-white/10 transition">View cart</a>
    <a href="<?=BASE?>/checkout.php" class="rounded-full bg-brand text-ink px-4 py-1.5 text-xs font-bold hover:bg-[#E58EB7] transition">Checkout →</a>
  </div>
</div>

<!-- Drink Customization Modal -->
<div id="customize-modal" class="modal-backdrop fixed inset-0 z-50 hidden items-center justify-center bg-[#352B32]/45 backdrop-blur-xs p-4">
  <div class="modal-panel w-full max-w-md rounded-3xl bg-white border border-line p-5 shadow-2xl max-h-[90vh] overflow-y-auto">
    <div class="flex items-start justify-between gap-3 mb-4">
      <div>
        <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Customize drink</p>
        <h2 id="cm-title" class="font-display text-2xl font-semibold mt-0.5">Drink</h2>
        <p id="cm-price" class="text-sm text-[#C978A1] font-semibold mt-0.5"></p>
      </div>
      <button type="button" onclick="window.closeCustomizeModal()" class="rounded-full p-2 text-mute hover:bg-soft transition" aria-label="Close">✕</button>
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
  window.closeCustomizeModal=function(){ modal.classList.add('hidden'); modal.classList.remove('flex'); };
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
      modal.classList.remove('hidden'); modal.classList.add('flex');
    });
  });
  modal.addEventListener('change',updateModalPrice);
  modal.addEventListener('click',function(e){ if(e.target===modal) window.closeCustomizeModal(); });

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
})();
</script>
<?php foot();
