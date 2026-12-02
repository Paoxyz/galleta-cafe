<?php
require 'includes/layout.php';
$code=(int)($_GET['code']??404);
if(!in_array($code,[403,404,500],true)) $code=404;
http_response_code($code);
$copy=[
  403=>['Access denied','Oops! That corner of the café is for staff only.'],
  404=>['Page not found','We couldn’t find the page you’re looking for—maybe it was freshly brewed away.'],
  500=>['Something went wrong','Our espresso machine hiccuped. Please try again in a moment.'],
][$code];
head($copy[0], true); ?>
<div class="<?=card('max-w-lg mx-auto p-8 sm:p-10 text-center my-8')?>">
  <div class="mb-2"><?=cafe_mascot_svg('sleepy',116)?></div>
  <p class="text-xs font-bold uppercase tracking-[.25em] text-[#C978A1]">Error <?=$code?></p>
  <h1 class="font-display text-3xl font-semibold mt-1"><?=e($copy[0])?></h1>
  <p class="text-sm text-mute mt-2 leading-6"><?=e($copy[1])?></p>
  <div class="flex flex-wrap justify-center gap-3 mt-6">
    <a href="<?=BASE?>/menu.php" class="<?=BTN?>">Go to Menu</a>
    <a href="<?=BASE?>/index.php" class="nav-action rounded-full border border-line bg-white px-5 py-2.5 text-sm font-medium hover:bg-soft">Home</a>
  </div>
</div>
<?php foot();
