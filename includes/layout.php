<?php
require_once __DIR__.'/../config/app.php';

function icon(string $name, string $class='w-4 h-4'): string {
  return '<i data-lucide="'.e($name).'" class="inline-block shrink-0 '.e($class).'" aria-hidden="true"></i>';
}

function gooey_btn_inner(string $label, string $iconDefault='arrow-right', string $iconHover='sparkles'): string {
  return '<span class="gooey-blobs" aria-hidden="true"><span class="gooey-blob"></span><span class="gooey-blob"></span><span class="gooey-blob"></span><span class="gooey-blob"></span></span>'
    .'<span class="gooey-label"><span>'.e($label).'</span>'
    .'<span class="icon-swap"><span class="icon-swap-default">'.icon($iconDefault,'w-4 h-4').'</span><span class="icon-swap-alt">'.icon($iconHover,'w-4 h-4').'</span></span>'
    .'</span>';
}

// Preserved signature for backward compatibility; renders a clean editorial Lucide emblem
function cafe_mascot_svg(string $mood='happy', int $size=56, string $id=''): string {
  $map = [
    'login'  => 'lock',
    'signup' => 'user-plus',
    'wave'   => 'log-out',
    'sleepy' => 'coffee',
    'happy'  => 'coffee',
  ];
  $iconName = $map[$mood] ?? 'coffee';
  $idAttr = $id ? ' id="'.e($id).'"' : '';
  $px = max(44, min(72, (int)round($size * 0.56)));
  return '<div'.$idAttr.' class="inline-flex items-center justify-center rounded-2xl bg-soft border border-line text-[#C978A1]" style="width:'.$px.'px;height:'.$px.'px;">'
    .icon($iconName, 'w-6 h-6')
    .'</div>';
}

function head($title,$minimal=false){
  $u=user(); $f=flash(); $b=BASE;
  $cafeName=setting('cafe_name','Galleta Café');
  $isCustomerOrGuest = (!$u || $u['role']==='customer');
  $links=[];
  if($u&&$u['role']==='server'){
    $links[]=['server/board.php','Order Board'];
    $links[]=['server/tables.php','Tables'];
    $links[]=['admin/pos.php','Counter POS'];
    $links[]=['server/coupons.php','Coupons'];
    $links[]=['server/stock.php','Stock'];
    $links[]=['server/pickup.php','Now Serving'];
    $links[]=['server/shift.php','My Shift'];
    $links[]=['server/logs.php','Logs'];
  }
  if($u&&$u['role']==='admin'){
    $links[]=['server/board.php','Order Board'];
    $links[]=['server/tables.php','Tables'];
    $links[]=['admin/pos.php','POS'];
    $links[]=['admin/dashboard.php','Dashboard'];
    $links[]=['admin/orders.php','Orders'];
    $links[]=['admin/products.php','Products'];
    $links[]=['admin/ingredients.php','Ingredients'];
    $links[]=['admin/categories.php','Categories'];
    $links[]=['admin/promos.php','Promos'];
    $links[]=['admin/tables.php','Tables QR'];
    $links[]=['admin/employees.php','Staff'];
    $links[]=['admin/customers.php','Customers'];
    $links[]=['admin/reports.php','Reports'];
    $links[]=['admin/expenses.php','Expenses'];
    $links[]=['admin/feedback.php','Reviews'];
    $links[]=['admin/settings.php','Settings'];
    $links[]=['admin/activity.php','Activity'];
    $links[]=['admin/api-checker.php','API Checker'];
  }
  $cartCount=cart_count();
  $scriptPath=ltrim(str_replace($b,'',(string)($_SERVER['SCRIPT_NAME']??'')),'/');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($title)?> · <?=e($cafeName)?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;1,400&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="<?=$b?>/assets/vendor/tailwindcss.js"></script>
<script>if(window.tailwind){tailwind.config={theme:{extend:{colors:{brand:'#EFA1C4',soft:'#FCEAF2',light:'#FFF8FB',ink:'#271E24',mute:'#7B6D75',line:'#F2D5E3'}}}};}</script>
<link rel="stylesheet" href="<?=$b?>/assets/css/cafe-ui.css?v=12">
<script>
(function(){
  try{
    var raw=sessionStorage.getItem('galleta_scroll_preserve');
    if(raw){
      var d=JSON.parse(raw);
      if(d && d.path===window.location.pathname && (Date.now()-(d.ts||0))<15000){
        if('scrollRestoration' in history) history.scrollRestoration='manual';
        document.documentElement.classList.add('is-restoring-scroll');
        window.__galletaRestoreY=typeof d.y==='number'?d.y:0;
      }
    } else if(sessionStorage.getItem('galleta_nav_transition')==='1'){
      document.documentElement.classList.add('is-nav-entering');
    }
  }catch(e){}
})();
</script>
<script src="<?=$b?>/assets/vendor/lucide.min.js" defer></script>
<script src="<?=$b?>/assets/vendor/gsap.min.js" defer></script>
<script src="<?=$b?>/assets/vendor/ScrollTrigger.min.js" defer></script>
<script src="<?=$b?>/assets/vendor/Flip.min.js" defer></script>
<script src="<?=$b?>/assets/vendor/lenis.min.js" defer></script>
<script src="<?=$b?>/assets/js/image-explode.js?v=2" defer></script>
<script src="<?=$b?>/assets/js/cafe-interactions.js?v=7" defer></script>
</head>
<body class="bg-light text-ink min-h-screen overflow-x-hidden selection:bg-soft selection:text-ink">

<!-- SVG Gooey Filter for Pink Liquid Button Reveal -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <defs>
    <filter id="cafe-goo">
      <feGaussianBlur in="SourceGraphic" stdDeviation="8" result="blur" />
      <feColorMatrix in="blur" mode="matrix" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 19 -8" result="goo" />
      <feComposite in="SourceGraphic" in2="goo" operator="atop" />
    </filter>
  </defs>
</svg>

<!-- Minimalist Editorial Transition Overlay -->
<div id="cafe-overlay" aria-hidden="true">
  <div class="overlay-card text-center px-8 py-7 rounded-2xl bg-white border border-line editorial-shadow max-w-xs w-[90%]">
    <div class="mx-auto mb-3 editorial-spinner"></div>
    <h2 id="co-title" class="font-display text-2xl font-medium text-ink">Brewing…</h2>
    <p id="co-sub" class="text-xs text-mute mt-1.5">Preparing your experience.</p>
  </div>
</div>

<header id="site-header" class="site-header sticky top-0 z-30">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 sm:h-[4.5rem] flex items-center gap-3 sm:gap-5 flex-wrap">
    <a href="<?=$b?>/index.php" class="group flex items-center gap-3 shrink-0">
      <img src="<?=$b?>/assets/images/logo/logo.jpg" class="h-9 w-9 sm:h-10 sm:w-10 rounded-full object-cover ring-1 ring-line transition-transform duration-300 group-hover:scale-105" alt="<?=e($cafeName)?>">
      <span class="font-display text-xl font-medium tracking-tight text-ink hidden sm:block"><?=e($cafeName)?></span>
    </a>

    <?php if($minimal): ?>
    <a href="<?=$b?>/menu.php" class="nav-action ml-auto inline-flex items-center gap-2 rounded-xl border border-line bg-white px-4 py-2 text-sm font-medium text-ink hover:bg-soft"><?=icon('arrow-left','w-4 h-4 text-[#C978A1]')?> Back to menu</a>
    <?php else: ?>
    <button id="nav-toggle" type="button" class="mobile-menu-button md:hidden ml-auto p-2 rounded-xl border border-line bg-white hover:bg-soft text-ink" aria-label="Toggle navigation" aria-expanded="false"><?=icon('menu','w-5 h-5')?></button>

    <nav id="site-nav" class="hidden md:flex order-3 md:order-none w-full md:w-auto items-center gap-1 flex-1 min-w-0 text-[13.5px] <?=$isCustomerOrGuest?'md:justify-center':'overflow-x-auto'?>">
      <?php if($isCustomerOrGuest): ?>
        <a class="nav-link <?=$scriptPath==='index.php'?'is-active':''?> px-3 py-2 rounded-lg whitespace-nowrap" href="<?=$b?>/index.php">Home</a>
        <a class="nav-link <?=$scriptPath==='menu.php'?'is-active':''?> px-3 py-2 rounded-lg whitespace-nowrap" href="<?=$b?>/menu.php">Menu</a>

        <!-- 3.10 Animated Dropdown Menu -->
        <div class="cafe-dropdown" data-dropdown>
          <button type="button" data-dropdown-btn aria-expanded="false" class="nav-link <?=$scriptPath==='about.php'?'is-active':''?> px-3 py-2 rounded-lg whitespace-nowrap inline-flex items-center gap-1.5">
            <span>Explore</span>
            <?=icon('chevron-down','w-3.5 h-3.5 text-[#C978A1] cafe-dropdown-chevron')?>
          </button>
          <div class="cafe-dropdown-menu left-0" role="menu">
            <a role="menuitem" href="<?=$b?>/index.php#favorites" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-sm text-ink hover:bg-soft transition-colors"><?=icon('coffee','w-4 h-4 text-[#C978A1]')?> House Favorites</a>
            <a role="menuitem" href="<?=$b?>/index.php#gallery" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-sm text-ink hover:bg-soft transition-colors"><?=icon('camera','w-4 h-4 text-[#C978A1]')?> Café Gallery</a>
            <a role="menuitem" href="<?=$b?>/about.php" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-sm text-ink hover:bg-soft transition-colors"><?=icon('book-open','w-4 h-4 text-[#C978A1]')?> Our Story &amp; Creators</a>
            <a role="menuitem" href="<?=$b?>/index.php#contact" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-sm text-ink hover:bg-soft transition-colors"><?=icon('map-pin','w-4 h-4 text-[#C978A1]')?> Hours &amp; Location</a>
          </div>
        </div>

        <a class="nav-link <?=$scriptPath==='orders.php'?'is-active':''?> px-3 py-2 rounded-lg whitespace-nowrap" href="<?=$b?>/orders.php">My Orders</a>
      <?php else: ?>
        <?php foreach($links as $l): $isActive=(strpos($l[0],'#')===false && $scriptPath===$l[0]); ?>
        <a class="nav-link <?=$isActive?'is-active':''?> px-3 py-2 rounded-lg whitespace-nowrap inline-flex items-center gap-1.5" href="<?=$b.'/'.$l[0]?>"><?=$l[1]?></a>
        <?php endforeach ?>
      <?php endif ?>
    </nav>

    <div class="text-sm flex items-center gap-2 shrink-0">
      <?php if($isCustomerOrGuest): ?>
      <a id="header-cart-btn" href="<?=$b?>/cart.php" aria-label="Shopping bag" class="nav-action group relative inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-line bg-white hover:bg-soft text-ink">
        <span class="icon-swap text-[#C978A1]">
          <span class="icon-swap-default"><?=icon('shopping-bag','w-4 h-4')?></span>
          <span class="icon-swap-alt"><?=icon('arrow-up-right','w-4 h-4')?></span>
        </span>
        <span class="hidden sm:inline font-medium text-[13.5px]">Bag</span>
        <span data-cart-count data-hide-zero="1" class="inline-flex min-w-5 h-5 items-center justify-center rounded-full bg-[#C978A1] px-1.5 text-[11px] leading-none font-semibold text-white <?=$cartCount?'':'hidden'?>"><?=$cartCount?></span>
      </a>
      <?php endif ?>

      <?php if($u): ?>
      <div class="cafe-dropdown" data-dropdown>
        <button type="button" data-dropdown-btn aria-expanded="false" class="nav-action inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-line bg-white hover:bg-soft font-medium text-[13.5px] text-ink">
          <?=icon('user','w-4 h-4 text-[#C978A1]')?>
          <span class="max-w-[110px] truncate"><?=e($u['name'])?></span>
          <?=icon('chevron-down','w-3.5 h-3.5 text-mute cafe-dropdown-chevron')?>
        </button>
        <div class="cafe-dropdown-menu right-0" role="menu">
          <div class="px-3 py-2 border-b border-line/60 mb-1">
            <p class="text-xs font-semibold text-ink truncate"><?=e($u['name'])?></p>
            <p class="text-[11px] uppercase tracking-wider text-mute mt-0.5"><?=e($u['role'])?></p>
          </div>
          <a role="menuitem" class="flex items-center gap-2 px-3 py-2 rounded-xl text-sm text-ink hover:bg-soft transition-colors" href="<?=$b?>/profile.php"><?=icon('user-cog','w-4 h-4 text-[#C978A1]')?> My Profile</a>
          <form method="post" action="<?=$b?>/logout.php" data-overlay-title="Signing out" data-overlay-sub="See you on your next visit." data-overlay-delay="420">
            <?=csrf()?>
            <button role="menuitem" class="w-full flex items-center gap-2 text-left px-3 py-2 rounded-xl text-sm hover:bg-red-50 text-red-700 transition-colors"><?=icon('log-out','w-4 h-4')?> Sign out</button>
          </form>
        </div>
      </div>
      <?php else: ?>
      <a class="nav-action px-3.5 py-2 rounded-xl border border-line bg-white hover:bg-soft font-medium text-[13.5px] text-ink" href="<?=$b?>/login.php">Sign in</a>
      <a class="btn-gooey !py-2 !px-4 text-[13.5px]" href="<?=$b?>/menu.php"><?=gooey_btn_inner('Order Now','arrow-right','coffee')?></a>
      <?php endif ?>
    </div>
    <?php endif ?>
  </div>
</header>

<?php if(!$minimal): ?>
<script>
var navToggle=document.getElementById('nav-toggle'),siteNav=document.getElementById('site-nav'),siteHeader=document.getElementById('site-header');
if(navToggle&&siteNav){
  navToggle.addEventListener('click',function(){
    var open=!siteNav.classList.contains('nav-open');
    siteNav.classList.toggle('hidden',!open);
    siteNav.classList.toggle('nav-open',open);
    navToggle.classList.toggle('is-open',open);
    navToggle.setAttribute('aria-expanded',String(open));
  });
}
if(siteHeader){
  var updateHeader=function(){siteHeader.classList.toggle('is-scrolled',window.scrollY>8)};
  updateHeader();
  window.addEventListener('scroll',updateHeader,{passive:true});
}
</script>
<?php endif ?>

<div id="cafe-toast-stack" role="region" aria-live="polite" aria-label="Notifications"></div>

<script>
(function(){
  var reduced=window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var overlay=document.getElementById('cafe-overlay');
  var coTitle=document.getElementById('co-title');
  var coSub=document.getElementById('co-sub');

  window.refreshCafeIcons=function(){
    if(window.lucide && typeof window.lucide.createIcons==='function'){
      window.lucide.createIcons({attrs:{'stroke-width':1.75}});
    }
  };
  document.addEventListener('DOMContentLoaded', window.refreshCafeIcons);

  window.showCafeOverlay=function(opts){
    if(!overlay) return;
    opts=opts||{};
    coTitle.textContent=opts.title||'Brewing…';
    coSub.textContent=opts.sub||'Preparing your experience.';
    overlay.classList.add('is-active');
    overlay.setAttribute('aria-hidden','false');
  };
  window.hideCafeOverlay=function(){
    if(!overlay) return;
    overlay.classList.remove('is-active');
    overlay.setAttribute('aria-hidden','true');
  };
  window.addEventListener('pageshow', window.hideCafeOverlay);

  document.addEventListener('submit',function(e){
    var f=e.target;
    if(!(f instanceof HTMLFormElement)) return;
    if(f.dataset.overlayTitle && !f.dataset.overlaySubmitted){
      if(reduced) return;
      e.preventDefault();
      f.dataset.overlaySubmitted='1';
      window.showCafeOverlay({
        title: f.dataset.overlayTitle,
        sub: f.dataset.overlaySub||'Just a moment…'
      });
      var delay=parseInt(f.dataset.overlayDelay||'420',10);
      setTimeout(function(){ f.submit(); }, delay);
      return;
    }

    // AJAX Cart add / inc / dec with backend-confirmed Success Check & Error Shake
    if(!f.action.endsWith('/cart.php')||(!f.querySelector('input[name="return"]')&&!f.querySelector('input[name="act"][value="add"]')))return;
    if(f.dataset.noAjax==='1')return;
    e.preventDefault();
    var act=(f.querySelector('input[name="act"]')||{}).value||'add';
    var submit=f.querySelector('button[type="submit"],button:not([type])');
    if(submit)submit.disabled=true;
    fetch(f.action,{method:'POST',body:new FormData(f),headers:{'X-Requested-With':'XMLHttpRequest'}})
      .then(function(r){return r.json().then(function(d){return {ok:r.ok,data:d}})})
      .then(function(res){
        var data=res.data;
        if(!res.ok||!data.ok){
          if(window.shakeError) window.shakeError(submit||f);
          if(window.showCafeToast) window.showCafeToast((data&&data.error)||'Could not update bag.','err');
          return;
        }
        document.querySelectorAll('[data-cart-qty="'+data.id+'"]').forEach(function(el){
          el.textContent=data.qty;
          el.classList.remove('cart-pop'); void el.offsetWidth; el.classList.add('cart-pop');
        });
        document.querySelectorAll('[data-cart-count]').forEach(function(el){
          el.textContent=data.count;
          if(el.dataset.hideZero==='1') el.classList.toggle('hidden',!data.count);
          el.classList.remove('cart-pop'); void el.offsetWidth; el.classList.add('cart-pop');
        });
        document.querySelectorAll('[data-product-id="'+data.id+'"] button[aria-label^="Decrease"]').forEach(function(button){button.disabled=data.qty===0});
        if(act==='add'||act==='inc'){
          var cartBtn=document.getElementById('header-cart-btn');
          if(cartBtn){ cartBtn.classList.remove('cart-wiggle'); void cartBtn.offsetWidth; cartBtn.classList.add('cart-wiggle'); }
          if(act==='add' && submit && window.animateSuccessCheck) window.animateSuccessCheck(submit);
          if(window.showCafeToast) window.showCafeToast('Added to bag · '+data.count+' item'+(data.count===1?'':'s'),'ok');
        } else if(act==='dec'){
          if(window.showCafeToast) window.showCafeToast('Updated bag · '+data.count+' item'+(data.count===1?'':'s'),'info');
        }
        if(f.closest('#customize-modal')&&window.closeCustomizeModal){window.closeCustomizeModal();}
      })
      .catch(function(){window.location.reload()})
      .finally(function(){if(submit)submit.disabled=false});
  });

})();
</script>
<main class="page-enter max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10 min-w-0">
<?php if($f): ?><div data-flash-type="<?=e($f[1])?>" class="flash-banner mb-6 px-4 py-3 rounded-xl text-sm flex items-center justify-between gap-3 <?=$f[1]==='ok'?'bg-soft/90 border border-brand/50 text-ink':'bg-red-50 border border-red-200 text-red-800'?>"><span class="flex items-center gap-2"><?php if($f[1]==='ok'): ?><svg class="success-check-svg text-[#C978A1]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path class="success-check-path" d="M5 13l4 4L19 7"/></svg><?php else: ?><?=icon('alert-circle','w-4 h-4 text-red-600')?><?php endif ?><span><?=e($f[0])?></span></span><button type="button" onclick="this.parentElement.remove()" class="p-1 opacity-60 hover:opacity-100 transition" aria-label="Dismiss"><?=icon('x','w-4 h-4')?></button></div><?php endif;
}
function foot(){
  echo '</main><script>if(typeof window.__galletaRestoreY==="number"){window.scrollTo(0,window.__galletaRestoreY);}if(window.refreshCafeIcons)window.refreshCafeIcons();</script></body></html>';
}
function card($c=''){ return 'cafe-card rounded-2xl '.$c; }
const BTN='btn-cafe inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-brand text-ink font-semibold hover:bg-[#E78FB8] transition';
const INP='w-full border border-line rounded-xl px-4 py-2.5 bg-white text-ink placeholder:text-mute/70 focus:outline-none focus:ring-2 focus:ring-brand/60 focus:border-[#C978A1] transition';
