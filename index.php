<?php
require 'includes/layout.php';

$u=user();
$cafeName=setting('cafe_name','Galleta Café');
$featured=db()->query("SELECT p.*,c.name cat FROM products p JOIN categories c ON c.id=p.category_id WHERE p.available=1 AND (p.stock_qty IS NULL OR p.stock_qty>0) ORDER BY CASE p.name WHEN 'Spanish Latte' THEN 1 WHEN 'Caramel Macchiato' THEN 2 WHEN 'Iced Americano' THEN 3 WHEN 'Matcha Latte' THEN 4 WHEN 'Strawberry Frappe' THEN 5 WHEN 'Chocolate Croissant' THEN 6 ELSE 99 END,p.featured DESC,p.best_seller DESC,p.name LIMIT 6")->fetchAll();
$heroPhoto=BASE.'/assets/images/hero/hero-coffee.jpg';
$promoPhoto=BASE.'/assets/images/promotions/iced-coffee.jpg';
$aboutPhoto=BASE.'/assets/images/about/cafe-interior.jpg';

$heroSlides = [
  ['src'=>$heroPhoto, 'alt'=>'Signature latte art at '.$cafeName, 'label'=>'Signature Pour', 'title'=>'Velvet Espresso & Latte Art'],
  ['src'=>$promoPhoto, 'alt'=>'Handcrafted iced coffee', 'label'=>'Cold Brew Bar', 'title'=>'Chilled Artisanal Iced Coffee'],
  ['src'=>$aboutPhoto, 'alt'=>'Warm minimalist interior of '.$cafeName, 'label'=>'The Space', 'title'=>'A Quiet Corner Made to Linger'],
  ['src'=>cafe_photo('Matcha Latte'), 'alt'=>'Ceremonial matcha latte', 'label'=>'Botanical Tea', 'title'=>'Ceremonial Grade Matcha'],
];
$craftSlides = [
  ['src'=>$promoPhoto, 'alt'=>'Iced coffee poured fresh', 'label'=>'Small-Batch Craft', 'title'=>'Chilled to Perfection'],
  ['src'=>cafe_photo('Caramel Macchiato'), 'alt'=>'Layered caramel macchiato', 'label'=>'House Favorite', 'title'=>'Layered Caramel Macchiato'],
  ['src'=>cafe_photo('Spanish Latte'), 'alt'=>'Creamy Spanish Latte', 'label'=>'Signature Blend', 'title'=>'Creamy Spanish Latte'],
];
$galleryPhotos = [
  ['src'=>$heroPhoto, 'caption'=>'Morning Latte Art'],
  ['src'=>$promoPhoto, 'caption'=>'Iced Signature Pour'],
  ['src'=>$aboutPhoto, 'caption'=>'Our Cozy Space'],
  ['src'=>cafe_photo('Matcha Latte'), 'caption'=>'Ceremonial Matcha'],
  ['src'=>cafe_photo('Caramel Macchiato'), 'caption'=>'Caramel Macchiato'],
  ['src'=>cafe_photo('Strawberry Milk'), 'caption'=>'Fresh Strawberry Milk'],
];

function home_image($p,$fallback,$class,$alt,$loading='lazy'){
 $src=($p['image']??'') && is_file(__DIR__.'/assets/uploads/'.$p['image'])?BASE.'/assets/uploads/'.e($p['image']):$fallback;
 return '<img src="'.e($src).'" onerror="this.onerror=null;this.src=\''.e(BASE.'/assets/images/hero/hero-coffee.jpg').'\';" class="'.e($class).'" alt="'.e($alt).'" loading="'.$loading.'">';
}
head('Home'); ?>

<!-- B. Dominant Editorial Hero Section -->
<section class="pt-4 pb-20 sm:pt-10 sm:pb-28">
  <div class="grid items-center gap-12 lg:grid-cols-[1.04fr_.96fr] lg:gap-16">
    <div class="max-w-xl">
      <p class="eyebrow mb-5 flex items-center gap-2.5" data-text-reveal>
        <span class="inline-block h-px w-8 bg-[#C978A1]"></span>
        <?=e($cafeName)?> · Artisan Café &amp; Roastery
      </p>

      <h1 class="editorial-display text-5xl leading-[1.02] text-ink sm:text-6xl lg:text-[4.75rem]" data-text-reveal data-delay="60">
        Brewed slowly,<br>
        <span class="text-swap-wrap italic text-[#C978A1]" data-text-swap data-swap-interval="3200">
          <span class="text-swap-item is-active">poured with grace.</span>
          <span class="text-swap-item">crafted with care.</span>
          <span class="text-swap-item">baked fresh daily.</span>
        </span>
      </h1>

      <p class="mt-6 max-w-md text-base leading-7 text-mute sm:text-[17px]" data-text-reveal data-delay="120">
        <?=e(setting('tagline','Fresh coffee, sweet bites, cozy moments.'))?> Small-batch espresso, warm pastries, and a calm pink-and-white sanctuary designed for unhurried mornings.
      </p>

      <div class="mt-9 flex flex-wrap items-center gap-3.5" data-reveal data-delay="180">
        <a href="<?=BASE?>/menu.php" class="btn-gooey text-sm">
          <?=gooey_btn_inner('Explore the Menu','arrow-right','sparkles')?>
        </a>
        <a href="#story" class="nav-action group inline-flex items-center gap-2 rounded-xl border border-line bg-white px-6 py-3 text-sm font-medium text-ink hover:bg-soft">
          <span>Our Story</span>
          <span class="icon-swap text-[#C978A1]">
            <span class="icon-swap-default"><?=icon('arrow-down-right','w-4 h-4')?></span>
            <span class="icon-swap-alt"><?=icon('arrow-right','w-4 h-4')?></span>
          </span>
        </a>
      </div>

      <div class="mt-14 grid grid-cols-3 gap-6 border-t border-line pt-7 max-w-md" data-reveal data-delay="220">
        <div>
          <p class="font-display text-2xl sm:text-3xl text-ink">100%</p>
          <p class="text-xs text-mute mt-1">Arabica Roast</p>
        </div>
        <div>
          <p class="font-display text-2xl sm:text-3xl text-ink">Daily</p>
          <p class="text-xs text-mute mt-1">Fresh Pastries</p>
        </div>
        <div>
          <p class="font-display text-2xl sm:text-3xl text-ink">Made</p>
          <p class="text-xs text-mute mt-1">To Your Order</p>
        </div>
      </div>
    </div>

    <!-- Hero Real-World Photograph: 3D Tilt + Skeleton Reveal + Exploding Image Showcase -->
    <div class="relative" data-reveal data-delay="100">
      <div data-tilt data-tilt-max="5.5" class="rounded-2xl">
        <div id="hero-explode-stage"
             data-explode-stage
             data-explode-images="<?=e(json_encode($heroSlides))?>"
             class="explode-stage img-skeleton relative aspect-[4/5] sm:aspect-[5/6] lg:aspect-[4/4.6] w-full rounded-2xl editorial-shadow cursor-pointer group">
          <img src="<?=e($heroPhoto)?>" alt="Signature latte art at <?=e($cafeName)?>" class="explode-base-img" loading="eager">

          <div class="explode-caption-bar absolute inset-x-0 bottom-0 z-20 p-5 sm:p-6 flex items-end justify-between gap-4 text-white">
            <div class="min-w-0">
              <p class="text-[11px] font-semibold uppercase tracking-[0.22em] text-[#FCEAF2]" data-explode-label>Signature Pour</p>
              <p class="font-display text-xl sm:text-2xl mt-1 leading-tight truncate" data-explode-title>Velvet Espresso &amp; Latte Art</p>
              <div class="mt-3 flex items-center gap-1.5">
                <?php foreach($heroSlides as $si => $sl): ?>
                <button type="button" data-explode-dot aria-label="Show frame <?=$si+1?>" class="h-1.5 rounded-full transition-all duration-300 <?=$si===0?'w-6 bg-white':'w-2 bg-white/45 hover:bg-white/80'?>"></button>
                <?php endforeach ?>
                <span class="ml-2 text-[11px] font-medium text-white/75" data-explode-counter>01 / 04</span>
              </div>
            </div>
            <button type="button" data-explode-next class="shrink-0 inline-flex items-center gap-1.5 rounded-xl bg-white/95 text-ink px-3.5 py-2 text-xs font-semibold hover:bg-brand transition shadow-sm">
              <?=icon('sparkles','w-3.5 h-3.5 text-[#C978A1]')?>
              <span>Next Frame</span>
            </button>
          </div>
        </div>
      </div>
      <p class="mt-3 text-right text-xs text-mute flex items-center justify-end gap-1.5">
        <?=icon('mouse-pointer-click','w-3.5 h-3.5 text-[#C978A1]')?>
        <span>Hover to tilt · click photograph to shatter &amp; reveal</span>
      </p>
    </div>
  </div>
</section>

<!-- C1. Alternating Editorial Section 1: Image Left, Text Right -->
<section class="border-t border-line py-20 sm:py-28">
  <div class="grid items-center gap-12 lg:grid-cols-[.96fr_1.04fr] lg:gap-20">
    <div data-reveal>
      <div data-tilt data-tilt-max="4.5" class="rounded-2xl">
        <div id="craft-explode-stage"
             data-explode-stage
             data-explode-images="<?=e(json_encode($craftSlides))?>"
             class="explode-stage img-skeleton relative aspect-[4/4.2] w-full rounded-2xl editorial-shadow cursor-pointer">
          <img src="<?=e($promoPhoto)?>" alt="Handcrafted iced coffee" class="explode-base-img" loading="lazy">
          <div class="explode-caption-bar absolute inset-x-0 bottom-0 z-20 p-5 flex items-end justify-between gap-3 text-white">
            <div>
              <p class="text-[10px] font-semibold uppercase tracking-[0.22em] text-[#FCEAF2]" data-explode-label>Small-Batch Craft</p>
              <p class="font-display text-lg sm:text-xl mt-0.5" data-explode-title>Chilled to Perfection</p>
            </div>
            <button type="button" data-explode-next class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-white/90 text-ink px-3 py-1.5 text-xs font-semibold hover:bg-brand transition">
              <?=icon('refresh-cw','w-3.5 h-3.5 text-[#C978A1]')?> Next
            </button>
          </div>
        </div>
      </div>
    </div>

    <div class="max-w-lg">
      <p class="eyebrow" data-text-reveal>The Pour &amp; The Craft</p>
      <h2 class="editorial-display mt-3 text-4xl leading-[1.08] text-ink sm:text-5xl" data-text-reveal data-delay="70">
        Something special,<br>
        <span class="italic text-[#C978A1]">crafted just for you.</span>
      </h2>
      <p class="mt-6 text-[15.5px] leading-7 text-mute" data-text-reveal data-delay="120">
        Every drink begins with freshly dialed espresso, silky textured milk, and house-made syrups. Pair your pour with laminated pastries baked each morning — whether lingering at a sunlit table or picking up on the go.
      </p>
      <div class="mt-8 flex flex-wrap items-center gap-5" data-reveal data-delay="160">
        <a href="<?=BASE?>/menu.php" class="group inline-flex items-center gap-2 text-sm font-semibold text-[#C978A1] hover:text-ink transition-colors">
          <span>View Full Menu</span>
          <span class="icon-swap">
            <span class="icon-swap-default"><?=icon('arrow-right','w-4 h-4')?></span>
            <span class="icon-swap-alt"><?=icon('coffee','w-4 h-4')?></span>
          </span>
        </a>
        <button type="button" data-explode-trigger="craft-explode-stage" class="inline-flex items-center gap-1.5 text-sm font-medium text-mute hover:text-ink transition-colors">
          <?=icon('layers','w-4 h-4 text-[#C978A1]')?> Preview another pour
        </button>
      </div>
    </div>
  </div>
</section>

<!-- C2. Alternating Editorial Section 2: Text Left, Image Right -->
<section id="story" class="border-t border-line py-20 sm:py-28">
  <div id="about" class="grid items-center gap-12 lg:grid-cols-[1.04fr_.96fr] lg:gap-20">
    <div class="order-2 max-w-lg lg:order-1">
      <p class="eyebrow" data-text-reveal>Our Story</p>
      <h2 class="editorial-display mt-3 text-4xl leading-[1.08] text-ink sm:text-5xl" data-text-reveal data-delay="70">
        A quiet space,<br>
        <span class="italic text-[#C978A1]">a lot of heart.</span>
      </h2>
      <p class="mt-6 text-[15.5px] leading-7 text-mute" data-text-reveal data-delay="120">
        <?=e($cafeName)?> is a neighborhood café built around honest coffee, warm pastries, and unhurried conversation. We roast, bake, and serve with quiet intention so every visit feels like a gentle pause in your day.
      </p>
      <div class="mt-8 flex flex-wrap items-center gap-3.5" data-reveal data-delay="160">
        <a href="<?=BASE?>/menu.php" class="btn-ink group inline-flex items-center gap-2 rounded-xl px-6 py-3 text-sm font-medium">
          <span>Order Online</span>
          <span class="icon-swap">
            <span class="icon-swap-default"><?=icon('arrow-right','w-4 h-4')?></span>
            <span class="icon-swap-alt"><?=icon('shopping-bag','w-4 h-4')?></span>
          </span>
        </a>
        <a href="<?=BASE?>/about.php" class="nav-action inline-flex items-center gap-2 rounded-xl border border-line bg-white px-6 py-3 text-sm font-medium text-ink hover:bg-soft">
          Meet the Creators <?=icon('arrow-up-right','w-4 h-4 text-[#C978A1]')?>
        </a>
      </div>
    </div>

    <div class="order-1 lg:order-2" data-reveal data-delay="100">
      <div data-tilt data-tilt-max="4.5" class="rounded-2xl">
        <div class="img-skeleton aspect-[4/4.1] overflow-hidden rounded-2xl border border-line/70 editorial-shadow group">
          <?=home_image(['image'=>''],$aboutPhoto,'h-full w-full object-cover editorial-img-zoom','The cozy interior of '.$cafeName,'lazy')?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Signature Favorites (Clean Unboxed Editorial Grid) -->
<section class="border-t border-line py-20 sm:py-24" id="favorites">
  <div class="mb-12 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
    <div>
      <p class="eyebrow" data-text-reveal>From Our Counter</p>
      <h2 class="editorial-display mt-2.5 text-4xl text-ink sm:text-5xl" data-text-reveal data-delay="60">House Favorites</h2>
    </div>
    <a href="<?=BASE?>/menu.php" class="group inline-flex items-center gap-2 text-sm font-semibold text-[#C978A1] hover:text-ink transition-colors">
      <span>See all menu items</span>
      <?=icon('arrow-right','w-4 h-4 transition-transform duration-300 group-hover:translate-x-1')?>
    </a>
  </div>

  <div class="grid grid-cols-1 gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
    <?php $idx=0; foreach($featured as $p): $qty=cart_product_qty((int)$p['id']); $delay=($idx++%3)*70; ?>
    <article data-reveal data-delay="<?=$delay?>" data-product-id="<?=$p['id']?>" class="group flex flex-col">
      <div class="img-skeleton aspect-[4/3] overflow-hidden rounded-2xl border border-line/70">
        <?=img($p,'h-full w-full object-cover editorial-img-zoom')?>
      </div>
      <div class="pt-4 flex-1 flex flex-col justify-between">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-mute"><?=e($p['cat'] ?? 'Signature')?></p>
            <h3 class="font-display text-xl text-ink mt-0.5"><?=e($p['name'])?></h3>
            <p class="mt-1.5 text-sm leading-6 text-mute line-clamp-2"><?=e($p['description'])?></p>
          </div>
          <span class="shrink-0 font-semibold text-[#C978A1] text-base"><?=money($p['price'])?></span>
        </div>

        <div class="mt-5 pt-4 border-t border-line/70 flex items-center justify-between gap-2">
          <div class="inline-flex items-center rounded-xl border border-line bg-white p-0.5">
            <form method="post" action="cart.php">
              <?=csrf()?>
              <input type="hidden" name="return" value="index.php">
              <input type="hidden" name="act" value="dec">
              <input type="hidden" name="id" value="<?=$p['id']?>">
              <button class="h-8 w-8 inline-flex items-center justify-center rounded-lg text-ink transition hover:bg-soft disabled:cursor-not-allowed disabled:opacity-35" aria-label="Decrease <?=e($p['name'])?> quantity" <?=$qty?'':'disabled'?>><?=icon('minus','w-3.5 h-3.5')?></button>
            </form>
            <span data-cart-qty="<?=$p['id']?>" class="w-8 text-center text-sm font-semibold text-ink"><?=$qty?></span>
            <form method="post" action="cart.php">
              <?=csrf()?>
              <input type="hidden" name="return" value="index.php">
              <input type="hidden" name="act" value="inc">
              <input type="hidden" name="id" value="<?=$p['id']?>">
              <button class="h-8 w-8 inline-flex items-center justify-center rounded-lg text-ink transition hover:bg-soft" aria-label="Increase <?=e($p['name'])?> quantity"><?=icon('plus','w-3.5 h-3.5')?></button>
            </form>
          </div>
          <form method="post" action="cart.php">
            <?=csrf()?>
            <input type="hidden" name="act" value="add">
            <input type="hidden" name="id" value="<?=$p['id']?>">
            <button class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-brand hover:border-brand">
              <?=icon('shopping-bag','w-3.5 h-3.5 text-[#C978A1]')?> Add
            </button>
          </form>
        </div>
      </div>
    </article>
    <?php endforeach ?>
  </div>
</section>

<!-- D. Edge-to-Edge Real-World Featured Gallery -->
<section id="gallery" class="border-t border-line py-20 sm:py-24">
  <div class="mb-10 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
    <div>
      <p class="eyebrow" data-text-reveal>Captured Moments</p>
      <h2 class="editorial-display mt-2 text-4xl text-ink sm:text-5xl" data-text-reveal data-delay="60">Life at <?=e($cafeName)?></h2>
    </div>
    <p class="text-sm text-mute flex items-center gap-2">
      <?=icon('instagram','w-4 h-4 text-[#C978A1]')?>
      <span>@galletacafe · Fresh pours &amp; sunlit tables</span>
    </p>
  </div>

  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-2.5 overflow-hidden rounded-2xl">
    <?php foreach($galleryPhotos as $gi => $gp): ?>
    <figure data-reveal data-delay="<?=$gi * 55?>" class="img-skeleton group relative aspect-[4/5] overflow-hidden bg-soft">
      <img src="<?=e($gp['src'])?>" alt="<?=e($gp['caption'])?>" loading="lazy" class="h-full w-full object-cover editorial-img-zoom">
      <figcaption class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-[#271E24]/75 via-[#271E24]/20 to-transparent px-3 py-3 text-[11px] font-medium text-white opacity-0 group-hover:opacity-100 transition-opacity duration-300">
        <?=e($gp['caption'])?>
      </figcaption>
    </figure>
    <?php endforeach ?>
  </div>
</section>

<!-- Three Editorial Pillars -->
<section class="grid gap-8 border-y border-line py-14 sm:grid-cols-3 sm:gap-12">
  <div data-reveal>
    <div class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-soft text-[#C978A1]"><?=icon('coffee','w-5 h-5')?></div>
    <h3 class="font-display text-xl text-ink">Freshly Brewed</h3>
    <p class="mt-2 text-sm leading-6 text-mute">Dialed-in espresso and signature pours prepared fresh to every ticket.</p>
  </div>
  <div data-reveal data-delay="80">
    <div class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-soft text-[#C978A1]"><?=icon('heart','w-5 h-5')?></div>
    <h3 class="font-display text-xl text-ink">Made with Care</h3>
    <p class="mt-2 text-sm leading-6 text-mute">Customizable sweetness, milk choices, and warm pastries crafted in-house.</p>
  </div>
  <div data-reveal data-delay="160">
    <div class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-soft text-[#C978A1]"><?=icon('armchair','w-5 h-5')?></div>
    <h3 class="font-display text-xl text-ink">Calm Atmosphere</h3>
    <p class="mt-2 text-sm leading-6 text-mute">Dine in at your table, pick up at the counter, or have it delivered warm.</p>
  </div>
</section>

<!-- Editorial Call-to-Action -->
<section data-reveal class="my-20 rounded-2xl bg-soft/75 border border-line px-6 py-16 text-center sm:px-12 sm:py-20">
  <p class="eyebrow">Your Next Café Moment</p>
  <h2 class="editorial-display mt-3 text-4xl text-ink sm:text-5xl">Your next favorite cup is waiting.</h2>
  <p class="mx-auto mt-4 max-w-md text-sm sm:text-base leading-7 text-mute">Browse our handcrafted drinks and freshly baked pastries, customize to your taste, and order in seconds.</p>
  <div class="mt-8">
    <a href="<?=BASE?>/menu.php" class="btn-gooey text-sm">
      <?=gooey_btn_inner('Start Your Order','arrow-right','sparkles')?>
    </a>
  </div>
</section>

<!-- E. Complete Editorial Footer -->
<footer id="contact" class="border-t border-line pt-12 pb-6 text-sm text-mute">
  <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
    <div>
      <div class="flex items-center gap-2.5 text-ink">
        <img src="<?=BASE?>/assets/images/logo/logo.jpg" class="h-9 w-9 rounded-full object-cover ring-1 ring-line" alt="">
        <span class="font-display text-lg font-medium"><?=e($cafeName)?></span>
      </div>
      <p class="mt-3 max-w-xs leading-6 text-xs sm:text-sm"><?=e(setting('tagline','Fresh coffee, sweet bites, cozy moments.'))?></p>
    </div>
    <div>
      <h3 class="text-xs font-semibold uppercase tracking-[0.2em] text-ink">Explore</h3>
      <a class="mt-3 block hover:text-[#C978A1] transition-colors" href="#favorites">House Favorites</a>
      <a class="mt-2 block hover:text-[#C978A1] transition-colors" href="#gallery">Café Gallery</a>
      <a class="mt-2 block hover:text-[#C978A1] transition-colors" href="<?=BASE?>/about.php">Our Story &amp; Creators</a>
      <a class="mt-2 block hover:text-[#C978A1] transition-colors" href="<?=BASE?>/menu.php">Full Menu</a>
    </div>
    <div>
      <h3 class="text-xs font-semibold uppercase tracking-[0.2em] text-ink">Visit Us</h3>
      <p class="mt-3 leading-6 flex items-start gap-2"><?=icon('clock','w-4 h-4 text-[#C978A1] mt-1')?><span><?=e(setting('store_hours','Mon–Sun · 8:00 AM–9:00 PM'))?></span></p>
      <p class="mt-2 leading-6 flex items-start gap-2"><?=icon('map-pin','w-4 h-4 text-[#C978A1] mt-1')?><span><?=e(setting('store_address',$cafeName.', Philippines'))?></span></p>
    </div>
    <div>
      <h3 class="text-xs font-semibold uppercase tracking-[0.2em] text-ink">Contact</h3>
      <p class="mt-3 leading-6 flex items-center gap-2"><?=icon('mail','w-4 h-4 text-[#C978A1]')?><span><?=e(setting('contact_email','hello@galleta.cafe'))?></span></p>
      <div class="mt-4 flex items-center gap-2">
        <a href="#gallery" aria-label="Instagram" class="h-9 w-9 inline-flex items-center justify-center rounded-xl border border-line bg-white text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition"><?=icon('instagram','w-4 h-4')?></a>
        <a href="#contact" aria-label="Facebook" class="h-9 w-9 inline-flex items-center justify-center rounded-xl border border-line bg-white text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition"><?=icon('facebook','w-4 h-4')?></a>
        <a href="<?=BASE?>/menu.php" aria-label="Order Menu" class="h-9 w-9 inline-flex items-center justify-center rounded-xl border border-line bg-white text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition"><?=icon('coffee','w-4 h-4')?></a>
      </div>
    </div>
  </div>

  <div class="mt-12 border-t border-line pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
    <p>© <?=date('Y')?> <?=e($cafeName)?>. Crafted with care.</p>
    <div class="flex flex-wrap items-center justify-center gap-2">
      <span class="uppercase tracking-[0.18em] text-[10px] mr-1">Creators:</span>
      <a href="https://paologarciapersonalportfolio.vercel.app/" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-1.5 font-medium text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition">Paolo <?=icon('arrow-up-right','w-3 h-3')?></a>
      <a href="https://kevinsportfolio21.netlify.app" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-1.5 font-medium text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition">Kevin <?=icon('arrow-up-right','w-3 h-3')?></a>
      <a href="https://fancy-rabanadas-fb03c8.netlify.app/" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-1.5 font-medium text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition">Emir <?=icon('arrow-up-right','w-3 h-3')?></a>
      <a href="https://manongongportfolioads.netlify.app/" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-1.5 font-medium text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition">Clint <?=icon('arrow-up-right','w-3 h-3')?></a>
      <a href="https://giancodysalilig.netlify.app/" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-1.5 font-medium text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition">Gian <?=icon('arrow-up-right','w-3 h-3')?></a>
      <a href="https://limuel.vercel.app/" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-1.5 font-medium text-ink hover:border-[#C978A1] hover:text-[#C978A1] transition">Limuel <?=icon('arrow-up-right','w-3 h-3')?></a>
    </div>
  </div>
</footer>
<?php foot();
