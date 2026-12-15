<?php
require 'includes/layout.php';
$cafeName = setting('cafe_name', 'Galleta Café');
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
];
head('About & Creators'); ?>
<div class="mx-auto max-w-4xl space-y-8">
  <!-- Café Story Header -->
  <section data-reveal class="<?=card('p-6 sm:p-10 bg-gradient-to-br from-soft via-[#FFF4F9] to-white overflow-hidden relative')?>">
    <div class="float-slow absolute -right-12 -top-12 h-40 w-40 rounded-full bg-white/70"></div>
    <div class="relative grid gap-6 md:grid-cols-[1.2fr_.8fr] items-center">
      <div>
        <p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">Our story</p>
        <h1 class="font-display text-4xl sm:text-5xl font-semibold text-ink mt-2 leading-tight">About <?=e($cafeName)?></h1>
        <p class="mt-4 text-sm sm:text-base leading-7 text-mute"><?=e($cafeName)?> is a welcoming neighborhood café built around good coffee, honest food, and the people who make every visit special. Built as a complete ordering, kitchen board, POS, and management experience.</p>
        <div class="mt-6 flex flex-wrap gap-3">
          <a href="<?=BASE?>/menu.php" class="<?=BTN?>">Explore Menu</a>
          <a href="<?=BASE?>/index.php" class="nav-action rounded-full border border-line bg-white px-5 py-2.5 text-sm font-medium hover:bg-soft">← Back Home</a>
        </div>
      </div>
      <div class="h-56 sm:h-64 overflow-hidden rounded-[2rem] border-4 border-white shadow-lg">
        <img src="<?=BASE?>/assets/images/about/cafe-interior.jpg" class="h-full w-full object-cover" alt="<?=e($cafeName)?> interior">
      </div>
    </div>
  </section>

  <!-- Separate Developer / Creator Portfolio Cards -->
  <section class="space-y-4">
    <div data-reveal class="text-center">
      <p class="text-xs font-semibold uppercase tracking-[.25em] text-mute">Behind the system</p>
      <h2 class="font-display text-3xl font-semibold mt-1">Meet the Creators</h2>
      <p class="text-sm text-mute mt-1">Visit each developer’s personal portfolio separately in a new tab.</p>
    </div>

    <div class="grid sm:grid-cols-2 gap-5">
      <?php foreach ($creators as $idx => $c): ?>
      <article data-reveal data-delay="<?=$idx * 90?>" class="<?=card('cafe-card-hover p-6 flex flex-col justify-between gap-5')?>">
        <div class="flex items-start gap-4">
          <div class="h-14 w-14 rounded-2xl bg-gradient-to-br from-brand to-[#C978A1] text-white font-display text-2xl font-bold flex items-center justify-center shrink-0 shadow-sm"><?=e($c['initial'])?></div>
          <div class="min-w-0">
            <span class="inline-block rounded-full bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-[#C978A1]"><?=e($c['badge'])?></span>
            <h3 class="font-display text-2xl font-semibold text-ink mt-1"><?=e($c['name'])?></h3>
            <p class="text-xs font-medium text-mute"><?=e($c['role'])?></p>
            <p class="text-sm text-mute mt-2 leading-6"><?=e($c['desc'])?></p>
          </div>
        </div>
        <div class="pt-3 border-t border-line/70 flex items-center justify-between gap-3">
          <span class="text-xs text-mute truncate"><?=e(preg_replace('#^https?://#', '', rtrim($c['url'], '/')))?></span>
          <a href="<?=e($c['url'])?>" target="_blank" rel="noopener noreferrer" class="<?=BTN?> !px-4 !py-2 text-xs shrink-0">Visit Portfolio ↗</a>
        </div>
      </article>
      <?php endforeach ?>
    </div>
  </section>
</div>
<?php foot();
