/**
 * Galleta Café — Real-World Photograph Explosion Engine
 *
 * Breaks an actual photograph inside a bounded `[data-explode-stage]` frame
 * into polygonal image fragments (using CSS clip-path polygons over the exact
 * image source), animates them outward with 3D depth and smooth physics, and
 * transitions cleanly to the next photograph — with zero layout shift and zero
 * card/container movement.
 */
(function () {
  'use strict';

  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function buildPolygons(cols, rows) {
    // Generate jittered grid vertices so shards look organic and editorial, not rigid squares
    var pts = [];
    for (var r = 0; r <= rows; r++) {
      var row = [];
      for (var c = 0; c <= cols; c++) {
        var x = (c / cols) * 100;
        var y = (r / rows) * 100;
        if (c > 0 && c < cols) {
          x += (Math.random() - 0.5) * (42 / cols);
        }
        if (r > 0 && r < rows) {
          y += (Math.random() - 0.5) * (42 / rows);
        }
        row.push({ x: Math.max(0, Math.min(100, x)), y: Math.max(0, Math.min(100, y)) });
      }
      pts.push(row);
    }

    var shards = [];
    for (var rr = 0; rr < rows; rr++) {
      for (var cc = 0; cc < cols; cc++) {
        var p00 = pts[rr][cc];
        var p10 = pts[rr][cc + 1];
        var p01 = pts[rr + 1][cc];
        var p11 = pts[rr + 1][cc + 1];

        // Split each cell diagonally into 2 crisp triangular photographic fragments
        if ((rr + cc) % 2 === 0) {
          shards.push([p00, p10, p11]);
          shards.push([p00, p11, p01]);
        } else {
          shards.push([p00, p10, p01]);
          shards.push([p10, p11, p01]);
        }
      }
    }
    return shards;
  }

  function centroid(poly) {
    var x = 0, y = 0;
    for (var i = 0; i < poly.length; i++) {
      x += poly[i].x;
      y += poly[i].y;
    }
    return { x: x / poly.length, y: y / poly.length };
  }

  function polyCss(poly) {
    return 'polygon(' + poly.map(function (p) {
      return p.x.toFixed(2) + '% ' + p.y.toFixed(2) + '%';
    }).join(', ') + ')';
  }

  function initStage(stage) {
    var img = stage.querySelector('img.explode-base-img');
    if (!img) return;

    var slides = [];
    try {
      slides = JSON.parse(stage.dataset.explodeImages || '[]');
    } catch (e) {
      slides = [];
    }
    if (!slides.length) {
      slides = [{ src: img.currentSrc || img.src, alt: img.alt || '', label: '', title: '' }];
    }

    // Preload all real-world photographs for zero-flicker transitions
    slides.forEach(function (s) {
      if (s && s.src) {
        var preload = new Image();
        preload.src = s.src;
      }
    });

    var currentIndex = 0;
    var isAnimating = false;

    var labelEl = stage.querySelector('[data-explode-label]');
    var titleEl = stage.querySelector('[data-explode-title]');
    var counterEl = stage.querySelector('[data-explode-counter]');
    var dots = stage.querySelectorAll('[data-explode-dot]');

    function syncMeta(idx) {
      var slide = slides[idx] || slides[0];
      if (labelEl && slide.label !== undefined) labelEl.textContent = slide.label;
      if (titleEl && slide.title !== undefined) titleEl.textContent = slide.title;
      if (counterEl) {
        counterEl.textContent = String(idx + 1).padStart(2, '0') + ' / ' + String(slides.length).padStart(2, '0');
      }
      dots.forEach(function (d, i) {
        var active = i === idx;
        d.setAttribute('aria-current', active ? 'true' : 'false');
        d.classList.toggle('bg-white', active);
        d.classList.toggle('w-6', active);
        d.classList.toggle('bg-white/45', !active);
        d.classList.toggle('w-2', !active);
      });
    }

    function explodeTo(nextIdx, originXPercent, originYPercent) {
      if (isAnimating) return;
      nextIdx = ((nextIdx % slides.length) + slides.length) % slides.length;

      var prevSrc = img.currentSrc || img.src;
      var nextSlide = slides[nextIdx] || slides[0];

      // Reduced motion: clean instant/subtle crossfade without flying fragments
      if (prefersReduced) {
        currentIndex = nextIdx;
        img.src = nextSlide.src;
        if (nextSlide.alt) img.alt = nextSlide.alt;
        syncMeta(currentIndex);
        return;
      }

      isAnimating = true;
      var rect = stage.getBoundingClientRect();
      var ox = typeof originXPercent === 'number' ? originXPercent : 50;
      var oy = typeof originYPercent === 'number' ? originYPercent : 50;

      // Responsive fragment density: crisp & silky 60fps on both mobile and desktop
      var isSmall = rect.width < 420;
      var cols = isSmall ? 4 : 6;
      var rows = isSmall ? 3 : 4;
      var polygons = buildPolygons(cols, rows);

      var layer = document.createElement('div');
      layer.className = 'explode-shard-layer';
      layer.setAttribute('aria-hidden', 'true');

      var maxDuration = 0;

      polygons.forEach(function (poly) {
        var c = centroid(poly);
        var dx = c.x - ox;
        var dy = c.y - oy;
        var dist = Math.hypot(dx, dy) || 1;
        var angle = Math.atan2(dy, dx) + (Math.random() - 0.5) * 0.45;

        // Outward radial explosion scaled proportionally to frame dimensions
        var spread = (0.28 + Math.random() * 0.34) * Math.min(rect.width, rect.height);
        var tx = Math.cos(angle) * spread;
        var ty = Math.sin(angle) * spread + (Math.random() * 24 - 8);
        var tz = Math.round((Math.random() - 0.25) * 140);
        var rx = Math.round((Math.random() - 0.5) * 52);
        var ry = Math.round((Math.random() - 0.5) * 52);
        var rz = Math.round((Math.random() - 0.5) * 44);
        var sc = (0.58 + Math.random() * 0.28).toFixed(2);

        // Shockwave stagger radiating from impact origin
        var delay = Math.round(Math.min(180, dist * 1.9));
        var dur = Math.round(760 + Math.random() * 240);
        if (delay + dur > maxDuration) maxDuration = delay + dur;

        var shard = document.createElement('div');
        shard.className = 'explode-shard';
        shard.style.backgroundImage = 'url("' + prevSrc.replace(/"/g, '\\"') + '")';
        shard.style.clipPath = polyCss(poly);
        shard.style.webkitClipPath = polyCss(poly);
        shard.style.setProperty('--tx', tx.toFixed(1) + 'px');
        shard.style.setProperty('--ty', ty.toFixed(1) + 'px');
        shard.style.setProperty('--tz', tz + 'px');
        shard.style.setProperty('--rx', rx + 'deg');
        shard.style.setProperty('--ry', ry + 'deg');
        shard.style.setProperty('--rz', rz + 'deg');
        shard.style.setProperty('--sc', sc);
        shard.style.setProperty('--del', delay + 'ms');
        shard.style.setProperty('--dur', dur + 'ms');

        layer.appendChild(shard);
      });

      stage.appendChild(layer);

      // Swap the underlying image immediately underneath the intact shard layer
      currentIndex = nextIdx;
      img.src = nextSlide.src;
      if (nextSlide.alt) img.alt = nextSlide.alt;
      syncMeta(currentIndex);

      stage.classList.remove('is-revealing');
      void stage.offsetWidth;
      stage.classList.add('is-revealing');

      // Trigger GPU explosion on next animation frame
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          var nodes = layer.children;
          for (var i = 0; i < nodes.length; i++) {
            nodes[i].classList.add('is-flying');
          }
        });
      });

      setTimeout(function () {
        layer.remove();
        stage.classList.remove('is-revealing');
        isAnimating = false;
      }, maxDuration + 120);
    }

    // Click directly on photograph to explode from cursor impact point
    stage.addEventListener('click', function (e) {
      if (e.target.closest('button, a')) return;
      var rect = stage.getBoundingClientRect();
      var ox = ((e.clientX - rect.left) / rect.width) * 100;
      var oy = ((e.clientY - rect.top) / rect.height) * 100;
      explodeTo(currentIndex + 1, ox, oy);
    });

    // Dedicated trigger buttons inside or bound to this stage
    var nextBtns = stage.querySelectorAll('[data-explode-next]');
    nextBtns.forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        explodeTo(currentIndex + 1, 50, 50);
      });
    });

    dots.forEach(function (dot, idx) {
      dot.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (idx !== currentIndex) explodeTo(idx, 50, 50);
      });
    });

    // External trigger support via data-explode-trigger="#stage-id"
    if (stage.id) {
      document.querySelectorAll('[data-explode-trigger="' + stage.id + '"]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          explodeTo(currentIndex + 1, 50, 50);
        });
      });
    }

    // Optional intentional one-time reveal explosion when scrolled into view (only if data-explode-on-view="1")
    if (stage.dataset.explodeOnView === '1' && !prefersReduced && 'IntersectionObserver' in window) {
      var triggeredOnce = false;
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting && !triggeredOnce) {
            triggeredOnce = true;
            io.unobserve(stage);
            setTimeout(function () {
              explodeTo(currentIndex + 1, 50, 50);
            }, 650);
          }
        });
      }, { threshold: 0.55 });
      io.observe(stage);
    }

    syncMeta(0);
  }

  function boot() {
    document.querySelectorAll('[data-explode-stage]').forEach(initStage);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
