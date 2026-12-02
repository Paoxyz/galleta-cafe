<?php
require_once __DIR__.'/../config/app.php';

function cafe_mascot_svg(string $mood='happy', int $size=96, string $id=''): string {
  $extraClass = $mood==='login' ? 'mascot-login' : '';
  $idAttr = $id ? ' id="'.e($id).'"' : '';
  $mouth = match($mood) {
    'wave' => '<path d="M51 69 Q60 76 69 69" stroke="#352B32" stroke-width="3" stroke-linecap="round" fill="none"/>',
    'sleepy' => '<ellipse cx="60" cy="72" rx="4" ry="3" fill="#352B32"/>',
    'signup' => '<path d="M50 67 Q60 78 70 67 Z" fill="#C978A1" stroke="#352B32" stroke-width="2.5" stroke-linejoin="round"/>',
    default => '<path d="M52 68 Q60 75 68 68" stroke="#352B32" stroke-width="3" stroke-linecap="round" fill="none"/>',
  };
  $eyes = $mood==='sleepy'
    ? '<path d="M44 60 Q48 64 52 60" stroke="#352B32" stroke-width="2.8" stroke-linecap="round" fill="none"/><path d="M68 60 Q72 64 76 60" stroke="#352B32" stroke-width="2.8" stroke-linecap="round" fill="none"/>'
    : '<g class="mascot-blink"><circle cx="48" cy="59" r="3.6" fill="#352B32"/><circle cx="49.2" cy="57.8" r="1.2" fill="#fff"/><circle cx="72" cy="59" r="3.6" fill="#352B32"/><circle cx="73.2" cy="57.8" r="1.2" fill="#fff"/></g>';
  $waveArm = $mood==='wave'
    ? '<g class="mascot-wave"><path d="M88 64 Q103 54 102 42" stroke="#352B32" stroke-width="4" stroke-linecap="round" fill="none"/><circle cx="102" cy="40" r="5" fill="#FCEAF2" stroke="#352B32" stroke-width="2.6"/></g>'
    : '<path d="M88 60 Q103 60 103 70 Q103 80 86 78" stroke="#352B32" stroke-width="4.5" stroke-linecap="round" fill="none"/>';
  $hideHands = $mood==='login'
    ? '<g class="mascot-hands"><ellipse cx="47" cy="59" rx="8" ry="6.5" fill="#FCEAF2" stroke="#352B32" stroke-width="2.6"/><ellipse cx="73" cy="59" rx="8" ry="6.5" fill="#FCEAF2" stroke="#352B32" stroke-width="2.6"/></g>'
    : '';
  return '<svg'.$idAttr.' class="inline-block '.$extraClass.'" width="'.$size.'" height="'.$size.'" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
    .'<ellipse cx="60" cy="108" rx="28" ry="5.5" fill="#F2D5E3"/>'
    .'<g class="sparkle-twinkle"><path d="M22 36 L24.5 41.5 L30 44 L24.5 46.5 L22 52 L19.5 46.5 L14 44 L19.5 41.5 Z" fill="#EFA1C4"/></g>'
    .'<g class="sparkle-twinkle-delay"><path d="M98 24 L100 28 L104 30 L100 32 L98 36 L96 32 L92 30 L96 28 Z" fill="#F59E0B"/></g>'
    .'<g class="mascot-bob">'
      .'<path class="steam-puff-1" d="M46 28 Q42 20 47 13" stroke="#C978A1" stroke-width="3" stroke-linecap="round"/>'
      .'<path class="steam-puff-2" d="M60 25 Q56 16 61 9" stroke="#EFA1C4" stroke-width="3.2" stroke-linecap="round"/>'
      .'<path class="steam-puff-3" d="M74 28 Q70 20 75 13" stroke="#C978A1" stroke-width="3" stroke-linecap="round"/>'
      .$waveArm
      .'<path d="M32 42 L88 42 L82 95 Q81 101 74 101 L46 101 Q39 101 38 95 Z" fill="#FFFFFF" stroke="#352B32" stroke-width="3.5" stroke-linejoin="round"/>'
      .'<path d="M35 55 L85 55 L82.5 82 L37.5 82 Z" fill="#FCEAF2"/>'
      .'<rect x="27" y="34" width="66" height="11" rx="5.5" fill="#EFA1C4" stroke="#352B32" stroke-width="3.5"/>'
      .'<path d="M34 34 Q42 25 53 29 Q60 22 68 29 Q79 25 86 34 Z" fill="#FFF8FB" stroke="#352B32" stroke-width="3" stroke-linejoin="round"/>'
      .'<circle cx="40" cy="66" r="4.2" fill="#EFA1C4" opacity=".75"/>'
      .'<circle cx="80" cy="66" r="4.2" fill="#EFA1C4" opacity=".75"/>'
      .$eyes
      .$mouth
      .$hideHands
    .'</g>'
  .'</svg>';
}

function head($title,$minimal=false){
  $u=user(); $f=flash(); $b=BASE;
  $cafeName=setting('cafe_name','Galleta Café');
  $links=[['index.php','Home'],['menu.php','Menu'],['index.php#about','About Us'],['index.php#contact','Contact Us'],['orders.php','My Orders']];
  if($u&&$u['role']!=='customer') $links=[];
  if($u&&$u['role']==='server'){
    $links[]=['server/board.php','Order Board'];
    $links[]=['server/tables.php','Tables'];
    $links[]=['admin/pos.php','Counter POS'];
    $links[]=['server/stock.php','Quick Stock'];
    $links[]=['server/pickup.php','Now Serving'];
    $links[]=['server/shift.php','My Shift'];
  }
  if($u&&$u['role']==='admin'){
    $links[]=['server/board.php','Order Board'];
    $links[]=['server/tables.php','Tables'];
    $links[]=['admin/pos.php','Counter POS'];
    $links[]=['admin/dashboard.php','Dashboard'];
    $links[]=['admin/orders.php','Orders'];
    $links[]=['admin/products.php','Products'];
    $links[]=['admin/categories.php','Categories'];
    $links[]=['admin/promos.php','Promos'];
    $links[]=['admin/tables.php','Table QRs'];
    $links[]=['admin/employees.php','Employees'];
    $links[]=['admin/customers.php','Customers'];
    $links[]=['admin/reports.php','Reports'];
    $links[]=['admin/expenses.php','Expenses'];
    $links[]=['admin/feedback.php','Reviews'];
    $links[]=['admin/settings.php','Settings'];
    $links[]=['admin/activity.php','Activity'];
  }
  $cartCount=cart_count();
  $scriptPath=ltrim(str_replace($b,'',(string)($_SERVER['SCRIPT_NAME']??'')),'/');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($title)?> · <?=e($cafeName)?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>if(window.tailwind){tailwind.config={theme:{extend:{colors:{brand:'#EFA1C4',soft:'#FCEAF2',light:'#FFF8FB',ink:'#352B32',mute:'#82747D',line:'#F2D5E3'}}}};}</script>
<link rel="stylesheet" href="<?=$b?>/assets/css/cafe-ui.css?v=3">
</head>
<body class="bg-light text-ink min-h-screen overflow-x-hidden">

<!-- Global Cartoony Transition & Loading Overlay -->
<div id="cafe-overlay" aria-hidden="true">
  <div class="overlay-card text-center px-8 py-7 rounded-[2rem] bg-white/95 border-2 border-line shadow-2xl max-w-xs w-[90%]">
    <div id="co-mood-happy" class="co-mood"><?=cafe_mascot_svg('happy',104)?></div>
    <div id="co-mood-wave" class="co-mood hidden"><?=cafe_mascot_svg('wave',104)?></div>
    <div id="co-mood-signup" class="co-mood hidden"><?=cafe_mascot_svg('signup',104)?></div>
    <h2 id="co-title" class="font-display text-2xl font-semibold text-ink mt-1">Brewing…</h2>
    <p id="co-sub" class="text-sm text-mute mt-1">Just a moment while we pour your page.</p>
    <div class="overlay-dots mt-4"><span></span><span></span><span></span></div>
  </div>
</div>

<header id="site-header" class="site-header bg-white/90 backdrop-blur-md border-b border-line/80 sticky top-0 z-30"><div class="max-w-6xl mx-auto px-3 sm:px-4 py-2.5 flex items-center gap-2 sm:gap-3 flex-wrap">
<a href="<?=$b?>/index.php" class="group flex items-center gap-2.5 shrink-0"><img src="<?=$b?>/assets/images/logo/logo.jpg" class="h-10 w-10 sm:h-11 sm:w-11 rounded-full object-cover ring-2 ring-soft transition-transform duration-300 group-hover:scale-110 group-hover:-rotate-6" alt="<?=e($cafeName)?>"><span class="font-display text-lg font-semibold hidden sm:block tracking-tight"><?=e($cafeName)?></span></a>
<?php if($minimal): ?>
<a href="<?=$b?>/menu.php" class="nav-action ml-auto rounded-full border border-line bg-white px-4 py-2 text-sm hover:bg-soft">← Back to menu</a>
<?php else: ?>
<button id="nav-toggle" type="button" class="mobile-menu-button md:hidden ml-auto p-2 rounded-full border border-line hover:bg-soft" aria-label="Toggle navigation" aria-expanded="false"><svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
<nav id="site-nav" class="hidden md:flex order-3 md:order-none w-full md:w-auto gap-1 overflow-x-auto flex-1 min-w-0 text-sm"><?php foreach($links as $l): $isActive=(strpos($l[0],'#')===false && $scriptPath===$l[0]); ?><a class="nav-link <?=$isActive?'is-active':''?> px-2.5 sm:px-3 py-2 rounded-full whitespace-nowrap inline-flex items-center gap-1.5" href="<?=$b.'/'.$l[0]?>"><?=$l[1]?></a><?php endforeach ?></nav>
<div class="text-sm flex items-center gap-1.5 sm:gap-2 shrink-0">
<?php if(!$u || $u['role']==='customer'): ?>
<a id="header-cart-btn" href="<?=$b?>/cart.php" aria-label="Shopping cart" class="nav-action cart-action relative inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full border border-line bg-white hover:bg-soft"><svg class="h-5 w-5 text-[#C978A1]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.8a2 2 0 0 0 1.9-1.4L21 8H6M10 20h.01M18 20h.01"/></svg><span class="hidden sm:inline font-medium">Cart</span><span data-cart-count data-hide-zero="1" class="absolute -right-1 -top-2 inline-flex min-w-5 h-5 items-center justify-center rounded-full bg-[#C978A1] px-1 text-[11px] leading-none font-semibold text-white shadow-sm <?=$cartCount?'':'hidden'?>"><?=$cartCount?></span></a>
<?php endif ?>
<?php if($u): ?>
<details class="relative"><summary class="nav-action list-none cursor-pointer px-3.5 py-2 rounded-full border border-line/70 bg-white hover:bg-soft font-medium"><?=e($u['name'])?> <span class="text-mute">⌄</span></summary><div class="dropdown-panel absolute right-0 mt-2 w-48 rounded-2xl bg-white border border-line shadow-xl p-2 z-30"><p class="px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-mute"><?=e($u['role'])?></p><a class="block px-3 py-2 rounded-xl hover:bg-soft transition-colors" href="<?=$b?>/profile.php">My Profile</a><form method="post" action="<?=$b?>/logout.php" data-overlay-title="See you next cup!" data-overlay-sub="Logging you out safely…" data-overlay-mood="wave" data-overlay-delay="750"><?=csrf()?><button class="w-full text-left px-3 py-2 rounded-xl hover:bg-red-50 text-red-700 transition-colors">Logout</button></form></div></details>
<?php else: ?>
<a class="nav-action px-3.5 sm:px-4 py-2 rounded-full border border-line bg-white hover:bg-soft font-medium" href="<?=$b?>/login.php">Login</a><a class="btn-cafe px-3.5 sm:px-4 py-2 rounded-full bg-brand text-ink font-semibold hover:bg-[#E58EB7]" href="<?=$b?>/register.php">Sign up</a>
<?php endif ?>
</div>
<?php endif ?>
</div></header>
<?php if(!$minimal): ?><script>var navToggle=document.getElementById('nav-toggle'),siteNav=document.getElementById('site-nav'),siteHeader=document.getElementById('site-header');if(navToggle&&siteNav){navToggle.addEventListener('click',function(){var open=!siteNav.classList.contains('nav-open');siteNav.classList.toggle('hidden',!open);siteNav.classList.toggle('nav-open',open);navToggle.classList.toggle('is-open',open);navToggle.setAttribute('aria-expanded',String(open));});}if(siteHeader){var updateHeader=function(){siteHeader.classList.toggle('is-scrolled',window.scrollY>8)};updateHeader();window.addEventListener('scroll',updateHeader,{passive:true});}</script><?php endif ?>
<div id="cafe-toast" role="status" aria-live="polite" class="rounded-full bg-[#352B32] text-white px-4 py-2.5 text-sm font-medium shadow-xl flex items-center gap-2"><span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-brand text-ink text-xs font-bold">✓</span><span id="cafe-toast-text">Updated cart</span></div>
<script>
(function(){
  var reduced=window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var overlay=document.getElementById('cafe-overlay');
  var coTitle=document.getElementById('co-title');
  var coSub=document.getElementById('co-sub');

  window.showCafeOverlay=function(opts){
    if(!overlay) return;
    opts=opts||{};
    coTitle.textContent=opts.title||'Brewing…';
    coSub.textContent=opts.sub||'Just a moment while we pour your page.';
    var mood=opts.mood||'happy';
    overlay.querySelectorAll('.co-mood').forEach(function(el){ el.classList.add('hidden'); });
    var activeMood=document.getElementById('co-mood-'+mood)||document.getElementById('co-mood-happy');
    if(activeMood) activeMood.classList.remove('hidden');
    overlay.classList.add('is-active');
    overlay.setAttribute('aria-hidden','false');
  };
  window.hideCafeOverlay=function(){
    if(!overlay) return;
    overlay.classList.remove('is-active');
    overlay.setAttribute('aria-hidden','true');
  };
  window.addEventListener('pageshow', window.hideCafeOverlay);

  // Cartoony sparkle & +1 burst from any clicked button
  window.burstCafeParticles=function(el){
    if(reduced || !el) return;
    var rect=el.getBoundingClientRect();
    var cx=rect.left+rect.width/2, cy=rect.top+rect.height/2;
    var symbols=['☕','✨','♥','+1','★','🍪'];
    var colors=['#C978A1','#EFA1C4','#F59E0B','#352B32','#EC4899','#D97706'];
    for(var i=0;i<6;i++){
      var p=document.createElement('span');
      p.className='cafe-particle';
      p.textContent=symbols[i%symbols.length];
      p.style.left=cx+'px';
      p.style.top=cy+'px';
      p.style.fontSize=(i===3?'14px':'15px');
      p.style.color=colors[i%colors.length];
      var angle=(Math.PI*2/6)*i - Math.PI/2 + (Math.random()*0.4-0.2);
      var dist=34+Math.random()*28;
      p.style.setProperty('--tx', Math.round(Math.cos(angle)*dist)+'px');
      p.style.setProperty('--ty', Math.round(Math.sin(angle)*dist - 16)+'px');
      p.style.setProperty('--rot', Math.round(Math.random()*40-20)+'deg');
      document.body.appendChild(p);
      setTimeout((function(node){ return function(){ node.remove(); }; })(p), 820);
    }
  };

  var toastTimer=null;
  window.showCafeToast=function(msg,isErr){
    var t=document.getElementById('cafe-toast'), txt=document.getElementById('cafe-toast-text');
    if(!t||!txt) return;
    txt.textContent=msg;
    t.classList.toggle('bg-red-700',!!isErr);
    t.classList.toggle('bg-[#352B32]',!isErr);
    t.classList.add('is-shown');
    clearTimeout(toastTimer);
    toastTimer=setTimeout(function(){ t.classList.remove('is-shown'); }, 2200);
  };

  // Playful transition overlay on Logout / Login / Signup / Checkout forms
  document.addEventListener('submit',function(e){
    var f=e.target;
    if(!(f instanceof HTMLFormElement)) return;
    if(f.dataset.overlayTitle && !f.dataset.overlaySubmitted){
      if(reduced) return;
      e.preventDefault();
      f.dataset.overlaySubmitted='1';
      window.showCafeOverlay({
        title: f.dataset.overlayTitle,
        sub: f.dataset.overlaySub||'Just a second…',
        mood: f.dataset.overlayMood||'happy'
      });
      var delay=parseInt(f.dataset.overlayDelay||'650',10);
      setTimeout(function(){ f.submit(); }, delay);
      return;
    }

    // AJAX Cart add / inc / dec with sparkle burst & cart wiggle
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
          window.showCafeToast((data&&data.error)||'Could not update cart.',true);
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
          window.burstCafeParticles(submit||f);
          var cartBtn=document.getElementById('header-cart-btn');
          if(cartBtn){ cartBtn.classList.remove('cart-wiggle'); void cartBtn.offsetWidth; cartBtn.classList.add('cart-wiggle'); }
          window.showCafeToast('Added to cart · '+data.count+' item'+(data.count===1?'':'s'));
        } else if(act==='dec'){
          window.showCafeToast('Updated cart · '+data.count+' item'+(data.count===1?'':'s'));
        }
        if(f.closest('#customize-modal')&&window.closeCustomizeModal){window.closeCustomizeModal();}
      })
      .catch(function(){window.location.reload()})
      .finally(function(){if(submit)submit.disabled=false});
  });

  // Show brewing cup loader if page navigation takes >160ms
  var navTimer=null;
  document.addEventListener('click',function(e){
    if(reduced || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a=e.target.closest('a[href]');
    if(!a) return;
    var href=a.getAttribute('href')||'';
    if(!href || href.startsWith('#') || href.startsWith('javascript:') || a.target==='_blank' || a.hasAttribute('download')) return;
    if(href.indexOf('ticket.php')!==-1 || href.indexOf('format=csv')!==-1) return;
    try{
      var url=new URL(a.href, window.location.href);
      if(url.origin!==window.location.origin) return;
      if(url.pathname===window.location.pathname && url.search===window.location.search && url.hash) return;
    }catch(err){ return; }
    clearTimeout(navTimer);
    navTimer=setTimeout(function(){
      window.showCafeOverlay({title:'Brewing…', sub:'Serving up your page!', mood:'happy'});
    }, 160);
  });
})();
</script>
<main class="page-enter max-w-6xl mx-auto px-3 sm:px-4 py-5 sm:py-7 min-w-0">
<?php if($f): ?><div class="flash-banner mb-4 px-4 py-3 rounded-2xl text-sm flex items-center justify-between gap-3 shadow-sm <?=$f[1]==='ok'?'bg-soft border border-brand/40 text-ink':'bg-red-50 border border-red-200 text-red-800'?>"><span><?=e($f[0])?></span><button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none opacity-60 hover:opacity-100" aria-label="Dismiss">×</button></div><?php endif;
}
function foot(){
  echo '</main><script>(function(){var els=document.querySelectorAll("[data-reveal]");if(!els.length)return;if(!("IntersectionObserver" in window)){els.forEach(function(el){el.classList.add("is-visible")});return;}var io=new IntersectionObserver(function(entries){entries.forEach(function(en){if(en.isIntersecting){var d=parseInt(en.target.dataset.delay||"0",10);if(d>0)en.target.style.transitionDelay=d+"ms";en.target.classList.add("is-visible");io.unobserve(en.target);}});},{threshold:0.08,rootMargin:"0px 0px -24px 0px"});els.forEach(function(el){io.observe(el);});})();</script></body></html>';
}
function card($c=''){ return 'cafe-card bg-white/95 border border-line rounded-3xl shadow-sm '.$c; }
const BTN='btn-cafe px-5 py-2.5 rounded-full bg-brand text-ink font-semibold hover:bg-[#E78FB8] transition';
const INP='w-full border border-line rounded-2xl px-4 py-2.5 bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand transition';
