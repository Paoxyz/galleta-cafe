<?php
require 'includes/layout.php';
$cafeName = setting('cafe_name', 'Galleta Café');
$storySlides = [
  ['src'=>BASE.'/assets/images/about/cafe-interior.jpg', 'alt'=>$cafeName.' interior', 'label'=>'The Café', 'title'=>'Warm Minimalist Space'],
  ['src'=>BASE.'/assets/images/hero/hero-coffee.jpg', 'alt'=>'Latte art craft', 'label'=>'The Espresso Bar', 'title'=>'Hand-Poured Every Morning'],
  ['src'=>BASE.'/assets/images/promotions/iced-coffee.jpg', 'alt'=>'Chilled coffee', 'label'=>'Cold Craft', 'title'=>'Small-Batch Iced Brews'],
];
$creators = [
  [
    'name' => 'Paolo Garcia',
    'role' => 'Co-Creator & Developer',
    'initial' => 'P',
    'url' => 'https://paologarciapersonalportfolio.vercel.app/',
    'badge' => 'Vercel Portfolio',
    'desc' => 'Full-stack web design, UI craft, and ordering experience.',
  ],
  [
    'name' => 'Kevin',
    'role' => 'Co-Creator & Developer',
    'initial' => 'K',
    'url' => 'https://kevinsportfolio21.netlify.app',
    'badge' => 'Netlify Portfolio',
    'desc' => 'System architecture, café workflow features, and backend engineering.',
  ],
  [
    'name' => 'Emir Marcelino',
    'role' => 'Co-Creator & Developer',
    'initial' => 'E',
    'url' => 'https://fancy-rabanadas-fb03c8.netlify.app/',
    'badge' => 'Netlify Portfolio',
    'desc' => 'Computer Science student & developer building purposeful web experiences.',
  ],
  [
    'name' => 'Clint Lloyd S. Manongong',
    'role' => 'Co-Creator · Full-Stack & UI/UX',
    'initial' => 'C',
    'url' => 'https://manongongportfolioads.netlify.app/',
    'badge' => 'Netlify Portfolio',
    'desc' => 'Full-stack web developer and UI/UX designer crafting modern web experiences.',
  ],
  [
    'name' => 'Gian Cody Salilig',
    'role' => 'Co-Creator & Developer',
    'initial' => 'G',
    'url' => 'https://giancodysalilig.netlify.app/',
    'badge' => 'Netlify Portfolio',
    'desc' => 'Web developer building clean, responsive, and user-focused digital experiences.',
  ],
  [
    'name' => 'Limuel Ray Acabal',
    'role' => 'Co-Creator & Developer',
    'initial' => 'L',
    'url' => 'https://limuel.vercel.app/',
    'badge' => 'Vercel Portfolio',
    'desc' => 'Web developer and designer crafting modern, responsive, and user-friendly web experiences.',
  ],
  
];
head('About & Creators'); ?>
<div class="mx-auto max-w-6xl space-y-16">
  <!-- Editorial Story Header -->
  <section class="grid gap-10 lg:grid-cols-[1.05fr_.95fr] items-center pt-2">
    <div data-reveal>
      <p class="eyebrow">Our Story</p>
      <h1 class="editorial-display text-4xl sm:text-6xl text-ink mt-3 leading-[1.05]">About <?=e($cafeName)?></h1>
      <p class="mt-5 text-[15.5px] leading-7 text-mute max-w-xl">
        <?=e($cafeName)?> is a welcoming neighborhood café built around honest coffee, freshly baked pastries, and the people who make every visit memorable. Behind the counter, our custom platform unites customer ordering, live kitchen boards, POS, inventory, and analytics into one seamless experience.
      </p>
      <div class="mt-8 flex flex-wrap gap-3">
        <a href="<?=BASE?>/menu.php" class="<?=BTN?> text-sm">Explore Menu <?=icon('arrow-right','w-4 h-4')?></a>
        <a href="<?=BASE?>/index.php" class="nav-action inline-flex items-center gap-2 rounded-xl border border-line bg-white px-5 py-2.5 text-sm font-medium text-ink hover:bg-soft"><?=icon('arrow-left','w-4 h-4 text-[#C978A1]')?> Back Home</a>
      </div>
    </div>

    <div data-reveal data-delay="100">
      <div data-tilt data-tilt-max="4.5" class="rounded-2xl">
        <div id="about-explode-stage"
             data-explode-stage
             data-explode-images="<?=e(json_encode($storySlides))?>"
             class="explode-stage img-skeleton relative aspect-[4/3.4] w-full rounded-2xl editorial-shadow cursor-pointer">
        <img src="<?=BASE?>/assets/images/about/cafe-interior.jpg" class="explode-base-img" alt="<?=e($cafeName)?> interior">
        <div class="explode-caption-bar absolute inset-x-0 bottom-0 z-20 p-5 flex items-end justify-between gap-3 text-white">
          <div>
            <p class="text-[10px] font-semibold uppercase tracking-[0.22em] text-[#FCEAF2]" data-explode-label>The Café</p>
            <p class="font-display text-xl mt-0.5" data-explode-title>Warm Minimalist Space</p>
          </div>
          <button type="button" data-explode-next class="inline-flex items-center gap-1.5 rounded-lg bg-white/95 text-ink px-3 py-1.5 text-xs font-semibold hover:bg-brand transition">
            <?=icon('sparkles','w-3.5 h-3.5 text-[#C978A1]')?> Next
          </button>
        </div>
      </div>
      </div>
    </div>
  </section>

  <!-- Separate Developer / Creator Portfolio Cards -->
  <section class="border-t border-line pt-14 space-y-8">
    <div data-reveal class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
      <div>
        <p class="eyebrow">Behind the System</p>
        <h2 class="editorial-display text-3xl sm:text-4xl text-ink mt-2">Meet the Creators</h2>
      </div>
      <p class="text-sm text-mute max-w-sm">Visit each developer’s personal portfolio separately in a new tab.</p>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
      <?php foreach ($creators as $idx => $c): ?>
      <article data-reveal data-delay="<?=$idx * 80?>" class="<?=card('cafe-card-hover p-6 flex flex-col justify-between gap-6')?>">
        <div class="flex items-start gap-4">
          <div class="h-12 w-12 rounded-xl bg-soft border border-line text-[#C978A1] font-display text-2xl font-semibold flex items-center justify-center shrink-0"><?=e($c['initial'])?></div>
          <div class="min-w-0">
            <span class="inline-flex items-center gap-1 rounded-lg bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-[#C978A1]"><?=icon('code-2','w-3 h-3')?> <?=e($c['badge'])?></span>
            <h3 class="font-display text-2xl text-ink mt-1.5"><?=e($c['name'])?></h3>
            <p class="text-xs font-medium text-mute"><?=e($c['role'])?></p>
            <p class="text-sm text-mute mt-2.5 leading-6"><?=e($c['desc'])?></p>
          </div>
        </div>
        <div class="pt-4 border-t border-line/70 flex items-center justify-between gap-3">
          <span class="text-xs text-mute truncate"><?=e(preg_replace('#^https?://#', '', rtrim($c['url'], '/')))?></span>
          <a href="<?=e($c['url'])?>" target="_blank" rel="noopener noreferrer" class="<?=BTN?> !px-4 !py-2 text-xs shrink-0">Visit <?=icon('arrow-up-right','w-3.5 h-3.5')?></a>
        </div>
      </article>
      <?php endforeach ?>
    </div>
  </section>
</div>
<?php foot();
