/**
 * Galleta Café — Advanced UI Interaction Library
 * Covers:
 *  3.1 3D Tilt Effect ([data-tilt])
 *  3.2 Text Swapping ([data-text-swap])
 *  3.5 Success Check Animation (window.animateSuccessCheck)
 *  3.6 Error Shake Animation (window.shakeError + native form invalid)
 *  3.7 Input Clear Dissolve ([data-clearable])
 *  3.8 Skeleton Loader & Smooth Reveal (.img-skeleton)
 *  3.9 Text Reveal Animation ([data-text-reveal])
 *  3.10 Animated Dropdown Menu Bar ([data-dropdown])
 *  3.11 Toast Open/Close Animation (window.showCafeToast)
 */
(function () {
  'use strict';

  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var isCoarse = window.matchMedia && window.matchMedia('(hover: none), (pointer: coarse)').matches;

  /* ------------------------------------------------------------------
     3.1 3D Tilt Effect (Disabled on touch devices & reduced motion)
     ------------------------------------------------------------------ */
  function initTilt() {
    if (prefersReduced || isCoarse) return;
    document.querySelectorAll('[data-tilt]').forEach(function (el) {
      var maxDeg = parseFloat(el.dataset.tiltMax || '6.5');
      el.addEventListener('pointerenter', function () {
        el.classList.add('is-tilting');
      });
      el.addEventListener('pointermove', function (e) {
        var r = el.getBoundingClientRect();
        if (!r.width || !r.height) return;
        var px = (e.clientX - r.left) / r.width - 0.5;
        var py = (e.clientY - r.top) / r.height - 0.5;
        var rx = (-py * maxDeg * 2).toFixed(2);
        var ry = (px * maxDeg * 2).toFixed(2);
        el.style.transform = 'perspective(1050px) rotateX(' + rx + 'deg) rotateY(' + ry + 'deg) scale3d(1.014,1.014,1.014)';
      });
      el.addEventListener('pointerleave', function () {
        el.classList.remove('is-tilting');
        el.style.transform = '';
      });
    });
  }

  /* ------------------------------------------------------------------
     3.2 Text Swapping (Smooth vertical clip swap, zero layout shift)
     ------------------------------------------------------------------ */
  function initTextSwap() {
    document.querySelectorAll('[data-text-swap]').forEach(function (el) {
      var items = el.querySelectorAll('.text-swap-item');
      if (items.length < 2) return;
      var idx = 0;
      items[0].classList.add('is-active');
      if (prefersReduced) return;
      var interval = parseInt(el.dataset.swapInterval || '3200', 10);
      setInterval(function () {
        var prev = items[idx];
        idx = (idx + 1) % items.length;
        var next = items[idx];
        prev.classList.remove('is-active');
        prev.classList.add('is-leaving');
        next.classList.remove('is-leaving');
        void next.offsetWidth;
        next.classList.add('is-active');
        setTimeout(function () {
          prev.classList.remove('is-leaving');
        }, 680);
      }, interval);
    });
  }

  /* ------------------------------------------------------------------
     3.5 Success Check Animation (Only call AFTER backend confirmation)
     ------------------------------------------------------------------ */
  window.animateSuccessCheck = function (btn, durationMs) {
    if (!btn) return;
    if (btn.dataset.origHtml === undefined) {
      btn.dataset.origHtml = btn.innerHTML;
    }
    btn.classList.add('is-swapped');
    btn.innerHTML =
      '<svg class="success-check-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<path class="success-check-path" d="M5 13l4 4L19 7"/></svg><span>Added</span>';
    clearTimeout(btn._checkTimer);
    btn._checkTimer = setTimeout(function () {
      btn.innerHTML = btn.dataset.origHtml;
      btn.classList.remove('is-swapped');
      if (window.refreshCafeIcons) window.refreshCafeIcons();
    }, durationMs || 1150);
  };

  /* ------------------------------------------------------------------
     3.6 Error Shake Animation (Form validation + backend errors)
     ------------------------------------------------------------------ */
  window.shakeError = function (el) {
    if (!el || prefersReduced) return;
    el.classList.remove('is-shaking');
    void el.offsetWidth;
    el.classList.add('is-shaking');
    if (el.matches && el.matches('input, select, textarea')) {
      el.classList.add('input-error');
      el.addEventListener('input', function clearErr() {
        el.classList.remove('input-error');
        el.removeEventListener('input', clearErr);
      });
    }
    setTimeout(function () { el.classList.remove('is-shaking'); }, 480);
  };

  function initErrorShake() {
    document.addEventListener('invalid', function (e) {
      var target = e.target;
      if (target instanceof HTMLElement) {
        window.shakeError(target);
      }
    }, true);

    // Shake server-returned error flash banners cleanly once on arrival
    document.querySelectorAll('.flash-banner[data-flash-type="err"]').forEach(function (banner) {
      window.shakeError(banner);
    });
  }

  /* ------------------------------------------------------------------
     3.7 Input Clear Dissolve ([data-clearable])
     ------------------------------------------------------------------ */
  function initClearableInputs() {
    document.querySelectorAll('input[data-clearable]').forEach(function (inp) {
      if (inp.closest('.clearable-wrap')) return;
      var wrap = document.createElement('div');
      wrap.className = 'clearable-wrap';
      inp.parentNode.insertBefore(wrap, inp);
      wrap.appendChild(inp);

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'clearable-btn';
      btn.setAttribute('aria-label', 'Clear input');
      btn.innerHTML = '<i data-lucide="x" class="w-3.5 h-3.5" aria-hidden="true"></i>';
      wrap.appendChild(btn);

      function sync() {
        wrap.classList.toggle('has-value', inp.value.length > 0);
      }
      sync();
      inp.addEventListener('input', sync);

      btn.addEventListener('click', function () {
        if (!inp.value) return;
        if (prefersReduced) {
          inp.value = '';
          sync();
          inp.dispatchEvent(new Event('input', { bubbles: true }));
          inp.focus();
          return;
        }
        inp.classList.add('is-dissolving');
        setTimeout(function () {
          inp.value = '';
          inp.classList.remove('is-dissolving');
          sync();
          inp.dispatchEvent(new Event('input', { bubbles: true }));
          inp.focus();
        }, 200);
      });
    });
    if (window.refreshCafeIcons) window.refreshCafeIcons();
  }

  /* ------------------------------------------------------------------
     3.8 Skeleton Loader & Smooth Image Reveal (.img-skeleton)
     ------------------------------------------------------------------ */
  function initSkeletonImages() {
    document.querySelectorAll('.img-skeleton').forEach(function (box) {
      var img = box.querySelector('img');
      if (!img) {
        box.classList.add('is-loaded');
        return;
      }
      function markLoaded() {
        box.classList.add('is-loaded');
      }
      if (img.complete && img.naturalWidth > 0) {
        markLoaded();
      } else {
        img.addEventListener('load', markLoaded, { once: true });
        img.addEventListener('error', markLoaded, { once: true });
      }
    });
  }

  /* ------------------------------------------------------------------
     3.9 Text Reveal & Scroll Reveal (Safe fallback, never invisible)
     ------------------------------------------------------------------ */
  function initReveals() {
    var els = document.querySelectorAll('[data-reveal], [data-text-reveal]');
    if (!els.length) return;
    if (prefersReduced || !('IntersectionObserver' in window)) {
      els.forEach(function (el) { el.classList.add('is-visible'); });
      return;
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) {
          var d = parseInt(en.target.dataset.delay || '0', 10);
          if (d > 0) en.target.style.transitionDelay = d + 'ms';
          en.target.classList.add('is-visible');
          io.unobserve(en.target);
        }
      });
    }, { threshold: 0.08, rootMargin: '0px 0px -20px 0px' });
    els.forEach(function (el) { io.observe(el); });
  }

  /* ------------------------------------------------------------------
     3.10 Animated Dropdown Menu Bar (Click-outside, Escape, Keyboard)
     ------------------------------------------------------------------ */
  function initDropdowns() {
    var drops = Array.prototype.slice.call(document.querySelectorAll('[data-dropdown]'));
    if (!drops.length) return;

    function closeAll(except) {
      drops.forEach(function (d) {
        if (d === except) return;
        d.classList.remove('is-open');
        var btn = d.querySelector('[data-dropdown-btn]');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      });
    }

    drops.forEach(function (d) {
      var btn = d.querySelector('[data-dropdown-btn]');
      if (!btn) return;
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var willOpen = !d.classList.contains('is-open');
        closeAll(willOpen ? d : null);
        d.classList.toggle('is-open', willOpen);
        btn.setAttribute('aria-expanded', String(willOpen));
      });
    });

    document.addEventListener('click', function (e) {
      if (!e.target.closest('[data-dropdown]')) closeAll(null);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeAll(null);
    });
  }

  /* ------------------------------------------------------------------
     3.11 Polished Toast Open/Close System (ok / err / warn / info)
     ------------------------------------------------------------------ */
  window.showCafeToast = function (msg, typeOrIsErr) {
    var stack = document.getElementById('cafe-toast-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'cafe-toast-stack';
      stack.setAttribute('role', 'region');
      stack.setAttribute('aria-live', 'polite');
      stack.setAttribute('aria-label', 'Notifications');
      document.body.appendChild(stack);
    }

    var type = 'ok';
    if (typeOrIsErr === true || typeOrIsErr === 'err' || typeOrIsErr === 'error') type = 'err';
    else if (typeOrIsErr === 'warn' || typeOrIsErr === 'warning') type = 'warn';
    else if (typeOrIsErr === 'info') type = 'info';

    var palette = {
      ok:   { bg: 'bg-[#271E24] text-white', badge: 'bg-brand text-ink', icon: 'check' },
      err:  { bg: 'bg-red-700 text-white',   badge: 'bg-white/20 text-white', icon: 'alert-circle' },
      warn: { bg: 'bg-amber-700 text-white', badge: 'bg-white/20 text-white', icon: 'alert-triangle' },
      info: { bg: 'bg-[#C978A1] text-white', badge: 'bg-white/20 text-white', icon: 'info' }
    }[type];

    var duration = type === 'err' ? 3600 : 2600;
    var item = document.createElement('div');
    item.className = 'cafe-toast-item ' + palette.bg;
    item.innerHTML =
      '<span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full ' + palette.badge + '">' +
      '<i data-lucide="' + palette.icon + '" class="w-3.5 h-3.5" aria-hidden="true"></i></span>' +
      '<span class="flex-1 leading-snug"></span>' +
      '<button type="button" class="p-1 opacity-70 hover:opacity-100 transition shrink-0" aria-label="Dismiss notification">' +
      '<i data-lucide="x" class="w-3.5 h-3.5" aria-hidden="true"></i></button>' +
      '<span class="cafe-toast-bar" style="animation-duration:' + duration + 'ms"></span>';
    item.querySelector('span.flex-1').textContent = msg;

    function dismiss() {
      if (item.dataset.closed) return;
      item.dataset.closed = '1';
      item.classList.remove('is-shown');
      item.classList.add('is-closing');
      setTimeout(function () { item.remove(); }, 300);
    }

    item.querySelector('button').addEventListener('click', dismiss);
    stack.appendChild(item);
    if (window.refreshCafeIcons) window.refreshCafeIcons();

    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        item.classList.add('is-shown');
      });
    });

    setTimeout(dismiss, duration);
  };

  /* ------------------------------------------------------------------
     3.12 GSAP + ScrollTrigger + Flip & Lenis Smooth Scroll
     ------------------------------------------------------------------ */
  function initMotionEngine() {
    if (window.gsap) {
      if (window.ScrollTrigger) window.gsap.registerPlugin(window.ScrollTrigger);
      if (window.Flip) window.gsap.registerPlugin(window.Flip);
    }
    if (prefersReduced || isCoarse || !window.Lenis) return;
    var lenis = new window.Lenis({
      duration: 1.05,
      easing: function (t) { return Math.min(1, 1.001 - Math.pow(2, -10 * t)); },
      smoothWheel: true
    });
    window.cafeLenis = lenis;
    if (window.ScrollTrigger) {
      lenis.on('scroll', window.ScrollTrigger.update);
    }
    if (window.gsap) {
      window.gsap.ticker.add(function (time) { lenis.raf(time * 1000); });
      window.gsap.ticker.lagSmoothing(0);
    } else {
      function raf(time) { lenis.raf(time); requestAnimationFrame(raf); }
      requestAnimationFrame(raf);
    }
  }

  /* ------------------------------------------------------------------
     3.13 Smooth Button Navigation & Scroll-Position Preservation
     - Same-page buttons/links/forms keep the exact viewport scroll position
     - Cross-page buttons smoothly fade out/in with GSAP (no jarring jump)
     ------------------------------------------------------------------ */
  function initSmoothButtonTransitions() {
    var SCROLL_KEY = 'galleta_scroll_preserve';
    var NAV_KEY = 'galleta_nav_transition';
    var main = document.querySelector('main');

    function saveScrollFor(pathname) {
      try {
        sessionStorage.setItem(SCROLL_KEY, JSON.stringify({
          path: pathname,
          y: window.scrollY || window.pageYOffset || 0,
          ts: Date.now()
        }));
        sessionStorage.removeItem(NAV_KEY);
      } catch (e) {}
    }

    // 1. Complete entrance transition (and lock restored scroll position if same-page)
    var restoreY = typeof window.__galletaRestoreY === 'number' ? window.__galletaRestoreY : null;
    if (restoreY !== null) {
      window.scrollTo(0, restoreY);
      if (window.cafeLenis && typeof window.cafeLenis.scrollTo === 'function') {
        window.cafeLenis.scrollTo(restoreY, { immediate: true });
      }
      try { sessionStorage.removeItem(SCROLL_KEY); } catch (e) {}
      delete window.__galletaRestoreY;
      document.documentElement.classList.remove('is-restoring-scroll');
      if ('scrollRestoration' in history) history.scrollRestoration = 'auto';

      if (main && window.gsap && !prefersReduced) {
        window.gsap.fromTo(main,
          { opacity: 0 },
          { opacity: 1, duration: 0.26, ease: 'power2.out', clearProps: 'opacity' }
        );
      } else if (main) {
        main.style.opacity = '1';
      }
    } else if (document.documentElement.classList.contains('is-nav-entering')) {
      try { sessionStorage.removeItem(NAV_KEY); } catch (e) {}
      document.documentElement.classList.remove('is-nav-entering');
      if (main && window.gsap && !prefersReduced) {
        window.gsap.fromTo(main,
          { opacity: 0, y: 10 },
          { opacity: 1, y: 0, duration: 0.34, ease: 'power2.out', clearProps: 'opacity,transform' }
        );
      } else if (main) {
        main.style.opacity = '1';
      }
    }

    // Ensure browser back/forward (bfcache) always restores visible main
    window.addEventListener('pageshow', function () {
      document.documentElement.classList.remove('is-restoring-scroll', 'is-nav-entering');
      if (main) {
        if (window.gsap) window.gsap.killTweensOf(main);
        main.style.opacity = '';
        main.style.transform = '';
      }
    });

    // 2. Intercept same-origin link clicks for smooth transitions & scroll preservation
    var isNavigating = false;
    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
      var a = e.target.closest('a[href]');
      if (!a) return;
      var href = a.getAttribute('href') || '';
      if (!href || href.startsWith('javascript:') || a.target === '_blank' || a.hasAttribute('download')) return;
      if (href.indexOf('ticket.php') !== -1 || href.indexOf('format=csv') !== -1 || href.indexOf('backup.php') !== -1) return;

      // In-page hash link: smooth scroll via Lenis without jumping
      if (href.startsWith('#')) {
        if (href.length > 1) {
          var targetEl = document.querySelector(href);
          if (targetEl && window.cafeLenis && !prefersReduced) {
            e.preventDefault();
            window.cafeLenis.scrollTo(targetEl, { offset: -80 });
          }
        }
        return;
      }

      var url;
      try {
        url = new URL(a.href, window.location.href);
      } catch (err) {
        return;
      }
      if (url.origin !== window.location.origin) return;

      var samePath = url.pathname === window.location.pathname;
      if (samePath && url.search === window.location.search && url.hash) {
        var hashEl = document.querySelector(url.hash);
        if (hashEl && window.cafeLenis && !prefersReduced) {
          e.preventDefault();
          window.cafeLenis.scrollTo(hashEl, { offset: -80 });
        }
        return;
      }

      if (isNavigating) {
        e.preventDefault();
        return;
      }

      // Preserve exact viewport scroll position when clicking same-page buttons/filters/tabs
      if (samePath && !url.hash) {
        saveScrollFor(url.pathname);
      } else {
        try {
          sessionStorage.removeItem(SCROLL_KEY);
          sessionStorage.setItem(NAV_KEY, '1');
        } catch (err) {}
      }

      if (prefersReduced || !main || !window.gsap) return;

      e.preventDefault();
      isNavigating = true;
      var dest = a.href;
      if (samePath && !url.hash) {
        window.gsap.to(main, {
          opacity: 0.12,
          duration: 0.14,
          ease: 'power2.out',
          onComplete: function () { window.location.href = dest; }
        });
      } else {
        window.gsap.to(main, {
          opacity: 0,
          y: -6,
          duration: 0.16,
          ease: 'power2.in',
          onComplete: function () { window.location.href = dest; }
        });
      }
    });

    // 3. Preserve scroll position on non-AJAX same-page form button submits (e.g. coupons, favorites, stock, board, cart)
    document.addEventListener('submit', function (e) {
      var f = e.target;
      if (!(f instanceof HTMLFormElement)) return;
      if (e.defaultPrevented || f.dataset.overlayTitle) return;
      var actionUrl;
      try {
        actionUrl = new URL(f.getAttribute('action') || window.location.href, window.location.href);
      } catch (err) {
        return;
      }
      if (actionUrl.origin === window.location.origin && actionUrl.pathname === window.location.pathname) {
        saveScrollFor(actionUrl.pathname);
        if (main && window.gsap && !prefersReduced) {
          window.gsap.to(main, { opacity: 0.45, duration: 0.14, ease: 'power2.out' });
        }
      }
    });
  }

  /* ------------------------------------------------------------------
     3.14 Section Scroll Background Transition (Continuous Scrubbed GSAP)
     Smoothly blends page background color as each section scrolls in
     ------------------------------------------------------------------ */
  function initSectionScrollBackground() {
    var sections = Array.prototype.slice.call(document.querySelectorAll('[data-scroll-bg]'));
    if (!sections.length) return;

    // Ensure CSS transition does not fight GSAP per-frame interpolation
    document.body.style.transition = '';
    document.body.style.backgroundColor = sections[0].dataset.scrollBg || '#FFF8FB';

    function setBg(color, immediate) {
      if (!color) return;
      if (window.gsap && !prefersReduced && !immediate) {
        window.gsap.to(document.body, {
          backgroundColor: color,
          duration: 0.55,
          ease: 'power2.out',
          overwrite: 'auto'
        });
      } else {
        document.body.style.backgroundColor = color;
      }
    }

    if (window.gsap && window.ScrollTrigger && !prefersReduced) {
      sections.forEach(function (section, idx) {
        var nextBg = section.dataset.scrollBg;
        var prevBg = idx > 0 ? sections[idx - 1].dataset.scrollBg : nextBg;
        var isDark = section.dataset.scrollTheme === 'dark';

        if (idx > 0 && prevBg && nextBg && prevBg !== nextBg) {
          var blend = window.gsap.utils.interpolate(prevBg, nextBg);
          window.ScrollTrigger.create({
            trigger: section,
            start: 'top 88%',
            end: 'top 22%',
            onUpdate: function (self) {
              setBg(blend(self.progress), false);
            },
            onEnter: function () {
              setBg(blend(0), false);
            },
            onLeave: function () {
              setBg(nextBg, false);
            },
            onLeaveBack: function () {
              setBg(prevBg, false);
            }
          });
        }

        if (isDark) {
          window.ScrollTrigger.create({
            trigger: section,
            start: 'top 52%',
            end: 'bottom 48%',
            onEnter: function () { document.body.classList.add('is-scroll-dark'); },
            onEnterBack: function () { document.body.classList.add('is-scroll-dark'); },
            onLeave: function () { document.body.classList.remove('is-scroll-dark'); },
            onLeaveBack: function () { document.body.classList.remove('is-scroll-dark'); }
          });
        }
      });

      window.addEventListener('load', function () {
        if (window.ScrollTrigger) window.ScrollTrigger.refresh();
      });
    } else if ('IntersectionObserver' in window) {
      document.body.style.transition = prefersReduced ? 'none' : 'background-color 0.85s cubic-bezier(0.22, 1, 0.36, 1)';
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            document.body.style.backgroundColor = entry.target.dataset.scrollBg || '#FFF8FB';
            document.body.classList.toggle('is-scroll-dark', entry.target.dataset.scrollTheme === 'dark');
          }
        });
      }, { rootMargin: '-40% 0px -40% 0px', threshold: 0 });
      sections.forEach(function (s) { io.observe(s); });
    }
  }

  /* ------------------------------------------------------------------
     3.15 Fluid Gliding Top Navbar Underline (Hover + Cross-Page Glide)
     ------------------------------------------------------------------ */
  function initFluidNavIndicator() {
    var nav = document.getElementById('site-nav');
    if (!nav) return;
    var links = Array.prototype.slice.call(nav.querySelectorAll('.nav-link'));
    if (!links.length) return;

    var STORAGE_KEY = 'galleta_nav_indicator';
    var indicator = document.createElement('span');
    indicator.className = 'nav-fluid-indicator';
    indicator.setAttribute('aria-hidden', 'true');
    nav.appendChild(indicator);
    nav.classList.add('has-fluid-indicator');

    var activeLink = nav.querySelector('.nav-link.is-active');

    function measure(el) {
      if (!el || nav.offsetParent === null) return null;
      var navRect = nav.getBoundingClientRect();
      var elRect = el.getBoundingClientRect();
      var pad = Math.min(12, Math.floor(elRect.width * 0.16));
      return {
        x: Math.round((elRect.left - navRect.left) + nav.scrollLeft + pad),
        w: Math.max(14, Math.round(elRect.width - pad * 2))
      };
    }

    function moveTo(el, opts) {
      opts = opts || {};
      var m = measure(el);
      if (!m) {
        if (window.gsap && !opts.immediate) {
          window.gsap.to(indicator, { opacity: 0, duration: 0.22, ease: 'power2.out', overwrite: 'auto' });
        } else {
          indicator.style.opacity = '0';
        }
        return;
      }
      if (opts.immediate || prefersReduced || !window.gsap) {
        indicator.style.width = m.w + 'px';
        indicator.style.transform = 'translate3d(' + m.x + 'px, 0, 0)';
        indicator.style.opacity = '1';
        if (window.gsap) window.gsap.set(indicator, { x: m.x, width: m.w, opacity: 1 });
        return;
      }
      window.gsap.to(indicator, {
        x: m.x,
        width: m.w,
        opacity: 1,
        duration: opts.duration || 0.38,
        ease: opts.ease || 'power3.out',
        overwrite: 'auto'
      });
    }

    function saveCurrentState(fallbackEl) {
      try {
        var x, w;
        if (window.gsap && parseFloat(getComputedStyle(indicator).opacity || '0') > 0.05) {
          x = Number(window.gsap.getProperty(indicator, 'x')) || 0;
          w = Number(window.gsap.getProperty(indicator, 'width')) || 0;
        } else {
          var m = measure(fallbackEl || activeLink);
          if (!m) return;
          x = m.x;
          w = m.w;
        }
        if (w > 0) {
          sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ x: x, w: w, ts: Date.now() }));
        }
      } catch (e) {}
    }

    // Initial placement: glide smoothly from previous page's navbar position if available
    var prev = null;
    try {
      var raw = sessionStorage.getItem(STORAGE_KEY);
      if (raw) {
        var parsed = JSON.parse(raw);
        if (parsed && (Date.now() - (parsed.ts || 0)) < 10000 && typeof parsed.x === 'number' && typeof parsed.w === 'number') {
          prev = parsed;
        }
        sessionStorage.removeItem(STORAGE_KEY);
      }
    } catch (e) {}

    if (prev && activeLink && window.gsap && !prefersReduced && nav.offsetParent !== null) {
      window.gsap.set(indicator, { x: prev.x, width: prev.w, opacity: 1 });
      requestAnimationFrame(function () {
        moveTo(activeLink, { duration: 0.52, ease: 'power3.out' });
      });
    } else if (activeLink) {
      moveTo(activeLink, { immediate: true });
    }

    // Fluid hover tracking across navbar items
    links.forEach(function (link) {
      link.addEventListener('pointerenter', function () {
        moveTo(link, { duration: 0.36, ease: 'power3.out' });
      });
      link.addEventListener('focus', function () {
        moveTo(link, { duration: 0.34, ease: 'power3.out' });
      });
      link.addEventListener('click', function () {
        saveCurrentState(activeLink || link);
        moveTo(link, { duration: 0.28, ease: 'power2.out' });
      });
    });

    nav.addEventListener('pointerleave', function () {
      if (activeLink) {
        moveTo(activeLink, { duration: 0.44, ease: 'power3.out' });
      } else if (window.gsap && !prefersReduced) {
        window.gsap.to(indicator, { opacity: 0, duration: 0.24, ease: 'power2.out', overwrite: 'auto' });
      } else {
        indicator.style.opacity = '0';
      }
    });

    // Keep aligned on resize and font load
    var resizeTimer = null;
    window.addEventListener('resize', function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () {
        if (activeLink) moveTo(activeLink, { immediate: true });
      }, 90);
    });
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () {
        if (activeLink) moveTo(activeLink, prev ? { duration: 0.42, ease: 'power3.out' } : { immediate: true });
      });
    }
  }

  function boot() {
    initMotionEngine();
    initSmoothButtonTransitions();
    initFluidNavIndicator();
    initSectionScrollBackground();
    initTilt();
    initTextSwap();
    initErrorShake();
    initClearableInputs();
    initSkeletonImages();
    initReveals();
    initDropdowns();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
