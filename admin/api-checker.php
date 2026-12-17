<?php require '../includes/layout.php'; require_role(['admin']); head('API Checker'); ?>
<div class="flex flex-wrap items-end justify-between gap-4 mb-6">
  <div>
    <p class="eyebrow">System Diagnostics &amp; Postman Suite</p>
    <h1 class="editorial-display text-3xl sm:text-4xl text-ink mt-1">API Health &amp; Postman Checker</h1>
    <p class="text-xs text-mute mt-1">Run live endpoint checks directly from your browser or export the Postman Collection with built-in test scripts.</p>
  </div>
  <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
    <a href="<?=BASE?>/postman/galleta-cafe.postman_collection.json" download class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3.5 py-2 text-ink hover:bg-soft"><?=icon('download','w-3.5 h-3.5 text-[#C978A1]')?> Postman Collection</a>
    <a href="<?=BASE?>/postman/galleta-cafe-local.postman_environment.json" download class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3.5 py-2 text-ink hover:bg-soft"><?=icon('sliders-horizontal','w-3.5 h-3.5 text-[#C978A1]')?> Environment JSON</a>
    <button type="button" id="run-all-btn" class="<?=BTN?> !py-2 !px-4 text-xs"><?=icon('play','w-3.5 h-3.5')?> Run All Checks</button>
  </div>
</div>

<!-- Live Summary Strip -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
  <div class="<?=card('p-4 border-t-2 border-t-[#C978A1]')?>">
    <p class="text-[11px] uppercase tracking-wider text-mute">Total Checks</p>
    <div id="sum-total" class="font-display text-2xl text-ink mt-1">9</div>
  </div>
  <div class="<?=card('p-4 border-t-2 border-t-green-500')?>">
    <p class="text-[11px] uppercase tracking-wider text-mute">Passed</p>
    <div id="sum-pass" class="font-display text-2xl text-green-700 mt-1">0</div>
  </div>
  <div class="<?=card('p-4 border-t-2 border-t-red-400')?>">
    <p class="text-[11px] uppercase tracking-wider text-mute">Failed</p>
    <div id="sum-fail" class="font-display text-2xl text-red-700 mt-1">0</div>
  </div>
  <div class="<?=card('p-4 border-t-2 border-t-brand')?>">
    <p class="text-[11px] uppercase tracking-wider text-mute">Avg Latency</p>
    <div id="sum-ms" class="font-display text-2xl text-ink mt-1">—</div>
  </div>
</div>

<!-- Endpoint Test Rows -->
<div id="api-list" class="<?=card('divide-y divide-line overflow-hidden')?>"></div>

<script>
(function(){
  var BASE = <?=json_encode(BASE)?>;
  var checks = [
    {
      name: 'Health Check & DB Connection',
      method: 'GET',
      url: '/api/health.php',
      expectStatus: 200,
      assert: function(d){ return d.ok === true && d.status === 'healthy' && d.database && d.database.connected === true; }
    },
    {
      name: 'Menu — List All Products & Categories',
      method: 'GET',
      url: '/api/menu.php',
      expectStatus: 200,
      assert: function(d){ return d.ok === true && Array.isArray(d.products) && d.products.length > 0 && Array.isArray(d.categories); }
    },
    {
      name: 'Menu — Partial Search (?q=spa)',
      method: 'GET',
      url: '/api/menu.php?q=spa',
      expectStatus: 200,
      assert: function(d){ return d.ok === true && d.products.some(function(p){ return p.name.toLowerCase().indexOf('spanish') !== -1; }); }
    },
    {
      name: 'Promos — List Active & Tiered Rules',
      method: 'GET',
      url: '/api/promos.php',
      expectStatus: 200,
      assert: function(d){ return d.ok === true && d.rules && d.rules.low_tier_max_percent === 10 && d.rules.high_tier_max_percent === 20; }
    },
    {
      name: 'Promos — Validate WELCOME10 on ₱120 (10% Low Tier Pass)',
      method: 'POST',
      url: '/api/promos.php',
      body: { code: 'WELCOME10', subtotal: 120 },
      expectStatus: 200,
      assert: function(d){ return d.valid === true && Number(d.discount) === 12; }
    },
    {
      name: 'Promos — Block >10% (QA15) on ₱150 (Low Tier Guard)',
      method: 'POST',
      url: '/api/promos.php',
      body: { code: 'QA15', subtotal: 150 },
      expectStatus: 422,
      assert: function(d){ return d.valid === false && String(d.error || '').indexOf('10%') !== -1; }
    },
    {
      name: 'Auth — Verify Current Admin Session',
      method: 'GET',
      url: '/api/auth.php',
      expectStatus: 200,
      assert: function(d){ return d.ok === true && d.authenticated === true && d.user && d.user.role === 'admin'; }
    },
    {
      name: 'Orders — List Recent Orders (Authenticated)',
      method: 'GET',
      url: '/api/orders.php?limit=5',
      expectStatus: 200,
      assert: function(d){ return d.ok === true && Array.isArray(d.orders); }
    },
    {
      name: 'Stats — Live Dashboard KPIs (Admin)',
      method: 'GET',
      url: '/api/stats.php',
      expectStatus: 200,
      assert: function(d){ return d.ok === true && d.metrics && typeof d.metrics.orders_today === 'number'; }
    }
  ];

  var listEl = document.getElementById('api-list');
  var sumPass = document.getElementById('sum-pass');
  var sumFail = document.getElementById('sum-fail');
  var sumMs = document.getElementById('sum-ms');
  var results = {};

  function methodColor(m){
    if(m==='POST') return 'bg-amber-50 text-amber-800 border-amber-200';
    if(m==='PATCH') return 'bg-sky-50 text-sky-800 border-sky-200';
    if(m==='DELETE') return 'bg-red-50 text-red-700 border-red-200';
    return 'bg-soft text-[#C978A1] border-line';
  }

  function renderRows(){
    listEl.innerHTML = checks.map(function(c, i){
      return '<div class="p-4 sm:px-5" data-check-row="'+i+'">'
        +'<div class="flex flex-wrap items-center justify-between gap-3">'
          +'<div class="flex items-center gap-2.5 min-w-0">'
            +'<span class="rounded-lg border px-2 py-0.5 text-[11px] font-bold '+methodColor(c.method)+'">'+c.method+'</span>'
            +'<div class="min-w-0">'
              +'<div class="text-sm font-semibold text-ink truncate">'+c.name+'</div>'
              +'<code class="text-[11px] text-mute">'+BASE+c.url+'</code>'
            +'</div>'
          +'</div>'
          +'<div class="flex items-center gap-2 shrink-0">'
            +'<span data-latency="'+i+'" class="text-xs text-mute"></span>'
            +'<span data-badge="'+i+'" class="rounded-lg bg-light border border-line px-2.5 py-1 text-xs font-medium text-mute">Idle</span>'
            +'<button type="button" data-run-one="'+i+'" class="nav-action rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-soft">Test</button>'
          +'</div>'
        +'</div>'
        +'<details data-preview-wrap="'+i+'" class="hidden mt-3">'
          +'<summary class="cursor-pointer text-xs font-semibold text-[#C978A1] hover:underline">View JSON response</summary>'
          +'<pre data-preview="'+i+'" class="mt-2 rounded-xl bg-[#271E24] text-[#FCEAF2] p-3 text-xs overflow-x-auto max-h-56"></pre>'
        +'</details>'
      +'</div>';
    }).join('');
  }

  function updateSummary(){
    var vals = Object.values(results);
    var p = vals.filter(function(r){ return r.pass; }).length;
    var f = vals.filter(function(r){ return !r.pass; }).length;
    sumPass.textContent = p;
    sumFail.textContent = f;
    if(vals.length){
      var avg = Math.round(vals.reduce(function(s,r){ return s + r.ms; }, 0) / vals.length);
      sumMs.textContent = avg + ' ms';
    }
  }

  async function runOne(i){
    var c = checks[i];
    var badge = listEl.querySelector('[data-badge="'+i+'"]');
    var lat = listEl.querySelector('[data-latency="'+i+'"]');
    var wrap = listEl.querySelector('[data-preview-wrap="'+i+'"]');
    var pre = listEl.querySelector('[data-preview="'+i+'"]');
    badge.className = 'rounded-lg bg-soft px-2.5 py-1 text-xs font-semibold text-[#C978A1]';
    badge.textContent = 'Running…';

    var t0 = performance.now();
    try {
      var opts = { method: c.method, credentials: 'same-origin', headers: {} };
      if(c.body){
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(c.body);
      }
      var res = await fetch(BASE + c.url, opts);
      var ms = Math.round(performance.now() - t0);
      var text = await res.text();
      var data = null;
      try { data = JSON.parse(text); } catch(e) {}

      var pass = res.status === c.expectStatus && data !== null && c.assert(data);
      results[i] = { pass: pass, ms: ms };
      lat.textContent = ms + ' ms';
      badge.className = pass
        ? 'rounded-lg bg-green-50 border border-green-200 px-2.5 py-1 text-xs font-bold text-green-800'
        : 'rounded-lg bg-red-50 border border-red-200 px-2.5 py-1 text-xs font-bold text-red-700';
      badge.textContent = (pass ? 'PASS' : 'FAIL') + ' · HTTP ' + res.status;
      wrap.classList.remove('hidden');
      pre.textContent = data ? JSON.stringify(data, null, 2) : text.slice(0, 600);
    } catch(err) {
      var msErr = Math.round(performance.now() - t0);
      results[i] = { pass: false, ms: msErr };
      lat.textContent = msErr + ' ms';
      badge.className = 'rounded-lg bg-red-50 border border-red-200 px-2.5 py-1 text-xs font-bold text-red-700';
      badge.textContent = 'ERROR';
      wrap.classList.remove('hidden');
      pre.textContent = String(err);
    }
    updateSummary();
  }

  renderRows();
  listEl.addEventListener('click', function(e){
    var btn = e.target.closest('[data-run-one]');
    if(btn) runOne(parseInt(btn.dataset.runOne, 10));
  });
  document.getElementById('run-all-btn').addEventListener('click', async function(){
    for(var i = 0; i < checks.length; i++) await runOne(i);
    if(window.showCafeToast){
      var f = parseInt(sumFail.textContent, 10);
      window.showCafeToast(f === 0 ? 'All API checks passed!' : f + ' API check(s) failed.', f === 0 ? 'ok' : 'err');
    }
  });
})();
</script>
<?php foot();
