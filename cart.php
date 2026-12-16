<?php require 'includes/layout.php';
$raw=cart_raw();
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=$_POST['act']??'';
  $id=(int)($_POST['id']??0);
  $lineKey=trim((string)($_POST['key']??''));
  $return=in_array($_POST['return']??'', ['index.php','menu.php'], true)?$_POST['return']:'cart.php';
  $ajax=($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='XMLHttpRequest';

  $respond=function(bool $ok=true,?string $error=null)use($ajax,$id){
    if($ajax){
      header('Content-Type: application/json');
      if(!$ok) http_response_code(422);
      echo json_encode(['ok'=>$ok,'error'=>$error,'id'=>$id,'qty'=>$id?cart_product_qty($id):0,'count'=>cart_count()]);
      exit;
    }
  };

  if($act==='note'){
    $_SESSION['note']=substr(trim((string)($_POST['note']??'')),0,300);
    flash('Note saved.');
    go('cart.php');
  }

  if($act==='del'){
    $k=$lineKey!==''?$lineKey:(string)$id;
    unset($_SESSION['cart'][$k]);
    go('cart.php');
  }

  if($act==='dec'){
    $k=$lineKey;
    if($k===''){
      // Decrement default line first, or last customized line for this product
      if(isset($_SESSION['cart'][(string)$id])) $k=(string)$id;
      else {
        foreach(array_reverse(array_keys($_SESSION['cart'])) as $ck){
          if((int)($_SESSION['cart'][$ck]['product_id']??0)===$id){ $k=$ck; break; }
        }
      }
    }
    if($k!=='' && isset($_SESSION['cart'][$k])){
      $_SESSION['cart'][$k]['qty']--;
      if($_SESSION['cart'][$k]['qty']<=0) unset($_SESSION['cart'][$k]);
    }
    $respond(true);
    go($return);
  }

  if($act==='add' || $act==='inc'){
    // Resolve product ID from lineKey if incrementing an existing customized line
    if($lineKey!=='' && isset($_SESSION['cart'][$lineKey])){
      $id=(int)$_SESSION['cart'][$lineKey]['product_id'];
    }
    $s=db()->prepare('SELECT id,name,available,has_options,stock_qty FROM products WHERE id=? LIMIT 1');
    $s->execute([$id]);
    $prod=$s->fetch();
    if(!$prod || !$prod['available'] || ($prod['stock_qty']!==null && (int)$prod['stock_qty']<=0)){
      $msg='Sorry, that item is currently unavailable.';
      $respond(false,$msg);
      flash($msg,'err');
      go($return);
    }
    $currentTotal=cart_product_qty($id);
    $maxAllowed=$prod['stock_qty']!==null ? min(20,(int)$prod['stock_qty']) : 20;
    if($currentTotal >= $maxAllowed){
      $msg=$prod['stock_qty']!==null ? "Only {$prod['stock_qty']} in stock for {$prod['name']}." : 'Maximum quantity of 20 reached.';
      $respond(false,$msg);
      flash($msg,'err');
      go($return);
    }

    if($lineKey!=='' && isset($_SESSION['cart'][$lineKey])){
      $_SESSION['cart'][$lineKey]['qty']++;
    } else {
      $opt=['text'=>'','extra'=>0.0,'data'=>[]];
      if(!empty($prod['has_options']) && (isset($_POST['opt_temp'])||isset($_POST['opt_size'])||isset($_POST['opt_sugar'])||isset($_POST['opt_addons']))){
        $opt=parse_drink_options($_POST);
      }
      $k=cart_line_key($id,$opt['text']);
      if(isset($_SESSION['cart'][$k])){
        $_SESSION['cart'][$k]['qty']++;
      } else {
        $_SESSION['cart'][$k]=['product_id'=>$id,'qty'=>1,'options'=>$opt['text'],'extra'=>$opt['extra'],'options_data'=>$opt['data']];
      }
    }
    $respond(true);
    if($act==='add') flash('Added to cart.');
    go($return);
  }

  go('cart.php');
}

$loaded=cart_load_items(false);
$items=$loaded['items'];
$sub=$loaded['subtotal'];
$hasUnavailable=false;
foreach($items as $it){
  if(!$it['available'] || ($it['stock_qty']!==null && (int)$it['stock_qty']<=0)) $hasUnavailable=true;
}
head('Cart',true); ?>
<div class="mx-auto max-w-4xl">
<div class="mb-6 flex flex-wrap items-end justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">Your selections</p><h1 class="mt-1 text-3xl font-semibold">Your cart</h1><p class="mt-1 text-sm text-mute"><?=cart_count()?> item<?=cart_count()!==1?'s':''?> ready for your café moment.</p></div><?php if($items): ?><a href="<?=BASE?>/menu.php" class="text-sm font-semibold text-[#C978A1] hover:text-[#352B32]">+ Add more items</a><?php endif ?></div>
<?php if($hasUnavailable): ?><div class="mb-4 rounded-2xl bg-amber-100 text-amber-900 px-4 py-3 text-sm">Some items in your cart are currently sold out and will be excluded at checkout.</div><?php endif ?>
<?php if(!$items): ?>
<div class="<?=card('overflow-hidden')?>"><div class="bg-gradient-to-br from-soft to-white p-8 text-center sm:p-14"><div class="mx-auto mb-2"><?=cafe_mascot_svg('sleepy',116)?></div><h2 class="font-display mt-2 text-2xl sm:text-3xl font-semibold">Your cart is waiting</h2><p class="mx-auto mt-2 max-w-sm text-sm leading-6 text-mute">Wake up your cup! Add a drink, pastry, or favorite meal and it will appear here.</p><a href="<?=BASE?>/menu.php" class="<?=BTN?> mt-6 inline-block">Browse the menu</a></div></div>
<?php else: ?>
<div class="grid gap-5 lg:grid-cols-[1fr_21rem] lg:items-start">
<div class="space-y-3">
<?php foreach($items as $p):
  $soldOut=!$p['available'] || ($p['stock_qty']!==null && (int)$p['stock_qty']<=0);
?><article class="<?=card('p-3 sm:p-4 '.($soldOut?'opacity-60':''))?>"><div class="flex gap-3 sm:gap-4"><div class="h-24 w-24 shrink-0 overflow-hidden rounded-2xl sm:h-28 sm:w-28"><?=img($p,'h-full w-full object-cover')?></div><div class="min-w-0 flex-1"><div class="flex items-start justify-between gap-2"><div><h2 class="font-semibold leading-tight"><?=e($p['name'])?><?php if($soldOut): ?> <span class="text-xs font-normal text-red-700">(Sold out)</span><?php endif ?></h2><?php if($p['options']): ?><p class="mt-1 text-xs text-[#C978A1] font-medium"><?=e($p['options'])?></p><?php endif ?><p class="mt-1 text-sm text-mute"><?=money($p['unit_price'])?> each</p></div><form method="post" data-no-ajax="1"><?=csrf()?><input type="hidden" name="key" value="<?=e($p['key'])?>"><button name="act" value="del" aria-label="Remove <?=e($p['name'])?>" class="rounded-full px-2 py-1 text-lg leading-none text-mute hover:bg-soft hover:text-red-600">×</button></form></div><div class="mt-4 flex items-center justify-between gap-3"><div class="inline-flex items-center rounded-full border border-line bg-light p-1"><form method="post" data-no-ajax="1"><?=csrf()?><input type="hidden" name="key" value="<?=e($p['key'])?>"><button name="act" value="dec" class="h-8 w-8 rounded-full text-lg hover:bg-white" aria-label="Decrease quantity">−</button></form><span class="w-8 text-center text-sm font-semibold"><?=$p['qty']?></span><form method="post" data-no-ajax="1"><?=csrf()?><input type="hidden" name="key" value="<?=e($p['key'])?>"><button name="act" value="inc" class="h-8 w-8 rounded-full text-lg hover:bg-white" aria-label="Increase quantity" <?=$soldOut?'disabled':''?>>+</button></form></div><b class="text-lg text-[#C978A1]"><?=money($p['line_total'])?></b></div></div></div></article><?php endforeach ?>
<form method="post" data-no-ajax="1" class="<?=card('p-4')?>"><?=csrf()?><input type="hidden" name="act" value="note"><label class="text-sm font-semibold" for="order-note">Special instructions <span class="font-normal text-mute">(optional)</span></label><textarea id="order-note" class="<?=INP?> mt-2 min-h-20 resize-y" name="note" maxlength="300" placeholder="Allergies, utensils, or anything our team should know…"><?=e($_SESSION['note']??'')?></textarea><button class="<?=BTN?> mt-3 !px-4 !py-2 text-sm">Save note</button></form>
</div>
<?php
  $cartPromoCode=strtoupper(trim((string)($_SESSION['promo_code']??'')));
  $cartPromoRes=$cartPromoCode!=='' ? find_valid_promo($cartPromoCode,$sub) : ['promo'=>null,'discount'=>0.0,'error'=>null];
  $cartPromoDisc=(float)$cartPromoRes['discount'];
  $cartPromoObj=$cartPromoRes['promo'];
  $cartPromoBadge='';
  if($cartPromoObj){
    $vClean=rtrim(rtrim((string)$cartPromoObj['value'],'0'),'.');
    $cartPromoBadge=$cartPromoObj['type']==='percent' ? '-'.$vClean.'%' : '-'.money($cartPromoObj['value']);
  }
  $cartEstTot=max(0.0, round($sub - $cartPromoDisc, 2));
?>
<aside class="<?=card('p-5 sm:p-6')?> lg:sticky lg:top-24">
  <p class="eyebrow">Order Summary</p>
  <div class="mt-4 space-y-2 text-sm">
    <div class="flex justify-between text-mute"><span>Subtotal</span><span><?=money($sub)?></span></div>
    <?php if($cartPromoDisc > 0): ?>
    <div class="flex justify-between items-center text-green-700 font-medium">
      <span class="inline-flex items-center gap-1.5">Coupon (<?=e($cartPromoCode)?>) <span class="rounded bg-green-100 text-green-800 px-1.5 py-0.5 text-[10px] font-bold"><?=e($cartPromoBadge)?></span></span>
      <span>−<?=money($cartPromoDisc)?></span>
    </div>
    <?php elseif($cartPromoCode !== '' && !empty($cartPromoRes['error'])): ?>
    <div class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-900"><?=e($cartPromoRes['error'])?></div>
    <?php endif ?>
  </div>
  <div class="my-4 border-t border-line"></div>
  <div class="flex items-end justify-between gap-3">
    <span class="font-semibold">Estimated Total</span>
    <div class="text-right">
      <?php if($cartPromoDisc > 0): ?><div class="text-xs text-mute line-through"><?=money($sub)?></div><?php endif ?>
      <b class="text-2xl text-[#C978A1]"><?=money($cartEstTot)?></b>
    </div>
  </div>
  <p class="mt-2 text-xs leading-5 text-mute">Taxes, delivery fee, and loyalty points are finalized at checkout.</p>
  <a href="<?=BASE?>/checkout.php" class="<?=BTN?> mt-5 block w-full text-center">Continue to checkout</a>
</aside>
</div>
<?php endif; ?></div><?php foot();
