<?php
require 'includes/layout.php';

$u=user();
$cafeName=setting('cafe_name','Galleta Café');
$featured=db()->query("SELECT p.*,c.name cat FROM products p JOIN categories c ON c.id=p.category_id WHERE p.available=1 AND (p.stock_qty IS NULL OR p.stock_qty>0) ORDER BY CASE p.name WHEN 'Spanish Latte' THEN 1 WHEN 'Caramel Macchiato' THEN 2 WHEN 'Iced Americano' THEN 3 WHEN 'Matcha Latte' THEN 4 WHEN 'Strawberry Frappe' THEN 5 WHEN 'Chocolate Croissant' THEN 6 ELSE 99 END,p.featured DESC,p.best_seller DESC,p.name LIMIT 6")->fetchAll();
$heroPhoto=BASE.'/assets/images/hero/hero-coffee.jpg';
$promoPhoto=BASE.'/assets/images/promotions/iced-coffee.jpg';
$aboutPhoto=BASE.'/assets/images/about/cafe-interior.jpg';
function home_image($p,$fallback,$class,$alt,$loading='lazy'){
 $src=($p['image']??'') && is_file(__DIR__.'/assets/uploads/'.$p['image'])?BASE.'/assets/uploads/'.e($p['image']):$fallback;
 return '<img src="'.e($src).'" onerror="this.onerror=null;this.src=\''.e(BASE.'/assets/images/hero/hero-coffee.jpg').'\';" class="'.e($class).'" alt="'.e($alt).'" loading="'.$loading.'">';
}
head('Home'); ?>
<style>
.editorial-display{font-family:Georgia,'Times New Roman',serif;letter-spacing:-.04em}
.editorial-shadow{box-shadow:0 24px 70px rgba(110,62,87,.14)}
</style>

<section class="relative isolate min-h-[34rem] sm:min-h-[40rem] lg:min-h-[36rem] flex items-center overflow-hidden rounded-[2rem] bg-gradient-to-br from-[#FFF4F9] via-[#FFF8FB] to-white border border-line/70 shadow-sm px-5 py-10 sm:px-10 lg:px-16">
<div class="float-slow absolute -left-20 -top-24 -z-10 h-72 w-72 rounded-[48%_52%_65%_35%] bg-soft/85"></div>
<div class="float-delayed absolute right-8 top-10 -z-10 h-16 w-16 rounded-full border border-brand/60"></div>
<div class="grid w-full items-center gap-10 lg:grid-cols-[.9fr_1.1fr]">
<div class="relative z-10 max-w-xl" data-reveal>
<p class="mb-5 text-xs font-semibold uppercase tracking-[.28em] text-mute"><?=e($cafeName)?> · Since 2024</p>
<h1 class="editorial-display text-5xl leading-[.94] text-[#352B32] sm:text-7xl lg:text-[6.5rem]">Brewed to<br><span class="text-[#C978A1]">Perfection.</span></h1>
<p class="mt-7 max-w-md text-base leading-7 text-[#82747D] sm:text-lg"><?=e(setting('tagline','Fresh coffee, sweet bites, cozy moments.'))?> Discover handcrafted drinks, fresh treats, and a cozy corner made for lingering.</p>
<div class="mt-8 flex flex-wrap items-center gap-3"><a href="<?=BASE?>/menu.php" class="<?=BTN?> !px-7">Order now</a><a href="#about" class="nav-action rounded-full border border-[#F2D5E3] bg-white px-6 py-2.5 font-medium text-[#352B32] transition hover:bg-soft">Discover more <span aria-hidden="true">↗</span></a></div>
</div>
<div class="relative flex min-h-[20rem] items-center justify-center lg:min-h-[34rem]" data-reveal data-delay="120">
<div class="float-delayed absolute right-0 top-1/2 h-[19rem] w-[15rem] -translate-y-1/2 rounded-[48%_52%_45%_55%] bg-soft sm:h-[28rem] sm:w-[23rem] lg:h-[34rem] lg:w-[27rem]"></div>
<div class="doodle-float hidden sm:flex absolute -left-2 bottom-10 z-20 items-center gap-2 rounded-2xl bg-white/95 border border-line px-3.5 py-2 shadow-lg">
  <span class="text-xl">☕</span>
  <div class="text-left leading-tight"><div class="text-xs font-bold text-ink">Freshly Brewed</div><div class="text-[11px] text-mute">Made to order</div></div>
</div>
<div class="doodle-float-alt hidden sm:flex absolute right-2 top-8 z-20 items-center gap-1.5 rounded-full bg-white/95 border border-line px-3 py-1.5 shadow-md text-xs font-semibold text-[#C978A1]">✨ Sweet treats</div>
<div class="hero-frame relative h-[22rem] w-[17rem] rotate-3 overflow-hidden rounded-[48%_52%_45%_55%] border-[10px] border-white editorial-shadow sm:h-[30rem] sm:w-[24rem] lg:h-[37rem] lg:w-[29rem]">
<?=home_image(['image'=>''],$heroPhoto,'h-full w-full object-cover','Latte art and coffee at '.$cafeName,'eager')?>
</div>
</div>
</div>
</section>

<section class="grid items-center gap-8 py-16 sm:py-24 lg:grid-cols-[.9fr_1.1fr] lg:gap-16">
<div class="relative mx-auto w-full max-w-md lg:mx-0" data-reveal>
<div class="float-slow absolute -bottom-5 -left-5 h-24 w-24 rounded-full bg-soft"></div>
<div class="relative h-[22rem] overflow-hidden rounded-[52%_48%_38%_62%] border-8 border-white editorial-shadow sm:h-[28rem]">
<?=home_image(['image'=>''],$promoPhoto,'h-full w-full object-cover transition duration-700 hover:scale-105','Handcrafted iced coffee','lazy')?>
</div>
</div>
<div class="max-w-xl" data-reveal data-delay="100">
<p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">A little sweetness</p>
<h2 class="editorial-display mt-3 text-4xl leading-tight text-[#352B32] sm:text-6xl">Something special,<br><span class="text-[#C978A1]">just for you.</span></h2>
<p class="mt-5 leading-7 text-[#82747D]">Refresh your day with handcrafted beverages and freshly prepared treats. Every recipe is made to bring a little happiness to every moment, whether you are catching up with friends or taking a quiet break.</p>
<a href="<?=BASE?>/menu.php" class="group mt-7 inline-flex items-center gap-2 font-semibold text-[#C978A1] hover:text-[#352B32] transition-colors">Explore our menu <span class="transition-transform duration-300 group-hover:translate-x-1" aria-hidden="true">→</span></a>
</div>
</section>

<section class="rounded-[2rem] bg-white/95 border border-line/70 shadow-sm px-4 py-14 sm:px-8 sm:py-20" id="favorites">
<div class="mb-8 flex flex-col justify-between gap-3 sm:flex-row sm:items-end" data-reveal><div><p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">From our counter</p><h2 class="editorial-display mt-2 text-4xl text-[#352B32] sm:text-5xl">Our customer favorites</h2></div><p class="max-w-xs text-sm leading-6 text-[#82747D]">Discover the flavors everyone loves, made fresh for your next café moment.</p></div>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
<?php $idx=0; foreach($featured as $p): $qty=cart_product_qty((int)$p['id']); $delay=($idx++%3)*80; ?><article data-reveal data-delay="<?=$delay?>" data-product-id="<?=$p['id']?>" class="cafe-card cafe-card-hover group overflow-hidden rounded-3xl border border-[#F2D5E3] bg-[#FFF8FB]">
<div class="h-56 overflow-hidden"><?=img($p,'h-full w-full object-cover transition duration-500 group-hover:scale-105')?></div>
<div class="p-5"><div class="flex items-start justify-between gap-3"><div><h3 class="font-semibold text-[#352B32]"><?=e($p['name'])?></h3><p class="mt-1 text-sm leading-5 text-[#82747D]"><?=e($p['description'])?></p></div><b class="shrink-0 text-[#C978A1]"><?=money($p['price'])?></b></div>
<div class="mt-5 flex items-center justify-end gap-2"><div class="inline-flex items-center rounded-full border border-[#EFA6C8] bg-white p-1"><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="return" value="index.php"><input type="hidden" name="act" value="dec"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="h-9 w-9 rounded-full text-lg leading-none text-[#352B32] transition hover:bg-[#FFF0F7] disabled:cursor-not-allowed disabled:opacity-40" aria-label="Decrease <?=e($p['name'])?> quantity" <?=$qty?'':'disabled'?>>−</button></form><span data-cart-qty="<?=$p['id']?>" class="w-8 text-center text-sm font-semibold text-[#352B32]"><?=$qty?></span><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="return" value="index.php"><input type="hidden" name="act" value="inc"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="h-9 w-9 rounded-full text-lg leading-none text-[#352B32] hover:bg-[#FFF0F7] transition" aria-label="Increase <?=e($p['name'])?> quantity">+</button></form></div><form method="post" action="cart.php"><?=csrf()?><input type="hidden" name="act" value="add"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="nav-action rounded-full border border-[#EFA6C8] bg-white px-4 py-2 text-sm font-semibold text-[#352B32] hover:bg-brand">Add</button></form></div></div>
</article><?php endforeach ?>
</div>
<div class="mt-8 text-center" data-reveal><a href="<?=BASE?>/menu.php" class="group inline-flex items-center gap-1.5 font-semibold text-[#C978A1] hover:text-[#352B32] transition-colors">See the full menu <span class="transition-transform duration-300 group-hover:translate-x-1" aria-hidden="true">→</span></a></div>
</section>

<section id="about" class="grid items-center gap-10 py-16 sm:py-24 lg:grid-cols-[1.1fr_.9fr] lg:gap-20">
<div class="order-2 max-w-xl lg:order-1" data-reveal><p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">Our story</p><h2 class="editorial-display mt-3 text-4xl leading-tight text-[#352B32] sm:text-6xl">A little place,<br><span class="text-[#C978A1]">a lot of love.</span></h2><p class="mt-6 leading-7 text-[#82747D]"><?=e($cafeName)?> is a welcoming neighborhood café built around good coffee, honest food, and the people who make every visit special. We pour each cup with care and create a space where you can slow down, connect, and feel at home.</p><div class="mt-7 flex flex-wrap items-center gap-3"><a href="<?=BASE?>/menu.php" class="nav-action inline-flex rounded-full bg-[#352B32] px-6 py-3 font-medium text-white hover:bg-[#C978A1]">Visit us through the menu</a><a href="<?=BASE?>/about.php" class="nav-action inline-flex rounded-full border border-[#F2D5E3] bg-white px-6 py-3 font-medium text-[#352B32] hover:bg-soft">Meet the creators →</a></div></div>
<div class="relative order-1 lg:order-2" data-reveal data-delay="120"><div class="float-slow absolute -right-3 -top-5 h-20 w-20 rounded-full border border-brand"></div><div class="h-[24rem] overflow-hidden rounded-[38%_62%_55%_45%] border-8 border-white editorial-shadow sm:h-[32rem]"><?=home_image(['image'=>''],$aboutPhoto,'h-full w-full object-cover transition duration-700 hover:scale-105','The cozy interior of '.$cafeName,'lazy')?></div></div>
</section>

<section class="grid gap-4 border-y border-[#F2D5E3] py-12 sm:grid-cols-3 sm:gap-8">
<div data-reveal><div class="mb-3 inline-flex h-11 w-11 items-center justify-center rounded-full bg-soft text-[#C978A1]"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 8h10M6 12h12M8 16h8M5 5h14v14H5z"/></svg></div><h3 class="font-semibold text-[#352B32]">Freshly brewed</h3><p class="mt-2 text-sm leading-6 text-[#82747D]">Quality coffee and handcrafted drinks prepared for you.</p></div>
<div data-reveal data-delay="80"><div class="mb-3 inline-flex h-11 w-11 items-center justify-center rounded-full bg-soft text-[#C978A1]"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 20s-7-3.8-7-9a4 4 0 0 1 7-2.6A4 4 0 0 1 19 11c0 5.2-7 9-7 9z"/></svg></div><h3 class="font-semibold text-[#352B32]">Made with love</h3><p class="mt-2 text-sm leading-6 text-[#82747D]">Carefully prepared food and beverages in every order.</p></div>
<div data-reveal data-delay="160"><div class="mb-3 inline-flex h-11 w-11 items-center justify-center rounded-full bg-soft text-[#C978A1]"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 13h16M6 13a6 6 0 0 1 12 0M8 18h8"/></svg></div><h3 class="font-semibold text-[#352B32]">Cozy atmosphere</h3><p class="mt-2 text-sm leading-6 text-[#82747D]">A welcoming place to relax, connect, and stay awhile.</p></div>
</section>

<section data-reveal class="relative my-16 overflow-hidden rounded-[2rem] bg-gradient-to-br from-soft via-[#FCEAF2] to-[#FFF0F7] px-6 py-14 text-center sm:px-10 sm:py-20"><div class="float-slow absolute -right-12 -top-20 h-52 w-52 rounded-full bg-white/60"></div><div class="float-delayed absolute -bottom-24 -left-12 h-48 w-48 rounded-[45%] bg-brand/40"></div><div class="relative"><p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">Your next café moment</p><h2 class="editorial-display mt-3 text-4xl text-[#352B32] sm:text-6xl">Your next favorite cup<br>is waiting.</h2><p class="mx-auto mt-5 max-w-lg text-[#82747D]">Make your day a little sweeter. Explore our menu and order your favorites today.</p><a href="<?=BASE?>/menu.php" class="<?=BTN?> mt-7 inline-block">Order now</a></div></section>

<footer id="contact" class="border-t border-[#F2D5E3] pt-10 text-sm text-[#82747D]"><div class="grid gap-8 sm:grid-cols-2 lg:grid-cols-4"><div><div class="flex items-center gap-2 text-base font-semibold text-[#352B32]"><img src="<?=BASE?>/assets/images/logo/logo.jpg" class="h-9 w-9 rounded-full object-cover" alt=""><?=e($cafeName)?></div><p class="mt-3 max-w-xs leading-6"><?=e(setting('tagline','Fresh coffee, sweet bites, cozy moments.'))?></p></div><div><h3 class="font-semibold text-[#352B32]">Explore</h3><a class="mt-3 block hover:text-[#C978A1]" href="#favorites">Favorites</a><a class="mt-2 block hover:text-[#C978A1]" href="#about">About us</a><a class="mt-2 block hover:text-[#C978A1]" href="<?=BASE?>/menu.php">Menu</a></div><div><h3 class="font-semibold text-[#352B32]">Visit us</h3><p class="mt-3 leading-6"><?=e(setting('store_hours','Mon–Sun · 8:00 AM–9:00 PM'))?><br><?=e(setting('store_address',$cafeName.', Philippines'))?></p></div><div><h3 class="font-semibold text-[#352B32]">Say hello</h3><p class="mt-3 leading-6"><?=e(setting('contact_email','hello@galleta.cafe'))?><br>Follow along · Instagram · Facebook</p></div></div><div class="mt-10 border-t border-[#F2D5E3] py-5 text-xs">© <?=date('Y')?> <?=e($cafeName)?>. Made for good days.</div></footer>
<div class="pb-8 pt-6 text-center">
  <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute mb-3">Created by</p>
  <div class="flex flex-wrap items-center justify-center gap-3">
    <a href="<?=BASE?>/about.php" class="nav-action inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-5 py-2.5 text-sm font-medium text-ink hover:bg-soft">About & Creators</a>
    <a href="https://paologarciapersonalportfolio.vercel.app/" target="_blank" rel="noopener noreferrer" class="<?=BTN?> inline-flex items-center gap-1.5 text-sm">Paolo’s Portfolio ↗</a>
    <a href="https://kevinsportfolio21.netlify.app" target="_blank" rel="noopener noreferrer" class="<?=BTN?> inline-flex items-center gap-1.5 text-sm">Kevin’s Portfolio ↗</a>
  </div>
</div>
<?php foot();
