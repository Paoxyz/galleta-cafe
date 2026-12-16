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

  function boot() {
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
