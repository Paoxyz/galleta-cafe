<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
$one=fn($q)=>$d->query($q)->fetchColumn();
$st=[
  ['Paid sales today', money($one("SELECT COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at)=CURDATE() AND status<>'cancelled' AND payment_status='paid'")), 'banknote'],
  ['Orders today', $one('SELECT COUNT(*) FROM orders WHERE DATE(created_at)=CURDATE()'), 'receipt'],
  ['Pending now', $one("SELECT COUNT(*) FROM orders WHERE status='pending'"), 'clock'],
  ['Unpaid active', $one("SELECT COUNT(*) FROM orders WHERE status<>'cancelled' AND payment_status='unpaid'"), 'credit-card'],
  ['Customers', $one("SELECT COUNT(*) FROM users WHERE role='customer'"), 'users'],
  ['Products', $one('SELECT COUNT(*) FROM products'), 'coffee'],
];
$sales=$d->query("SELECT DATE(created_at) d,SUM(total) t FROM orders WHERE status<>'cancelled' AND payment_status='paid' AND created_at>=CURDATE()-INTERVAL 6 DAY GROUP BY d ORDER BY d")->fetchAll();
$byMethod=$d->query("SELECT COALESCE(NULLIF(payment_method,''),'Other') m, COUNT(*) c, COALESCE(SUM(total),0) t FROM orders WHERE status<>'cancelled' AND payment_status='paid' AND created_at>=CURDATE()-INTERVAL 29 DAY GROUP BY m ORDER BY t DESC")->fetchAll();
$best=$d->query("SELECT product_name n,SUM(qty) q FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.status<>'cancelled' AND o.payment_status='paid' GROUP BY product_name ORDER BY q DESC LIMIT 5")->fetchAll();
$lowStock=$d->query("SELECT id,name,stock_qty,low_stock_threshold FROM products WHERE stock_qty IS NOT NULL AND stock_qty<=low_stock_threshold ORDER BY stock_qty ASC,name ASC LIMIT 8")->fetchAll();
$lowIngredients=$d->query("SELECT id,name,unit,stock_qty FROM ingredients WHERE stock_qty<=low_stock_threshold ORDER BY stock_qty ASC,name ASC LIMIT 8")->fetchAll();
$rec=$d->query('SELECT o.*,u.name cust FROM orders o LEFT JOIN users u ON u.id=o.customer_id ORDER BY o.id DESC LIMIT 8')->fetchAll();

head('Admin'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Overview</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Admin Dashboard</h1>
  </div>
  <div class="flex flex-wrap gap-2 text-xs font-semibold">
    <a href="pos.php" class="<?=BTN?> !px-4 !py-2 text-xs">+ Counter POS</a>
    <a href="products.php" class="nav-action rounded-full border border-line bg-white px-3.5 py-2 hover:bg-soft">+ Product</a>
    <a href="promos.php" class="nav-action rounded-full border border-line bg-white px-3.5 py-2 hover:bg-soft">+ Promo</a>
    <a href="tables.php" class="nav-action rounded-full border border-line bg-white px-3.5 py-2 hover:bg-soft">Table QRs</a>
    <a href="reports.php?from=<?=date('Y-m-d')?>&to=<?=date('Y-m-d')?>&format=csv" class="nav-action rounded-full border border-line bg-white px-3.5 py-2 hover:bg-soft">Today CSV</a>
  </div>
</div>

<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-5">
  <?php $si=0; foreach($st as $s): ?>
  <div data-reveal data-delay="<?=($si++)*55?>" class="<?=card('cafe-card-hover p-4 border-t-2 border-t-[#C978A1]')?>">
    <div class="flex items-center justify-between text-xs text-mute"><span><?=$s[0]?></span><span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-soft text-[#C978A1]"><?=icon($s[2],'w-4 h-4')?></span></div>
    <div class="font-display text-2xl mt-2 text-ink"><?=$s[1]?></div>
  </div>
  <?php endforeach ?>
</div>

<?php if($lowStock || $lowIngredients): ?>
<div data-reveal class="mb-5 rounded-2xl border border-amber-200 bg-amber-50/80 p-4 space-y-2.5">
  <div class="flex items-center justify-between gap-2">
    <h2 class="text-sm font-semibold text-amber-900 flex items-center gap-2"><?=icon('alert-triangle','w-4 h-4 text-amber-700')?> Low stock alerts</h2>
    <div class="flex gap-3 text-xs font-semibold text-amber-900">
      <?php if($lowStock): ?><a href="products.php" class="underline">Restock products →</a><?php endif ?>
      <?php if($lowIngredients): ?><a href="ingredients.php" class="underline">Restock ingredients →</a><?php endif ?>
    </div>
  </div>
  <div class="flex flex-wrap gap-2">
    <?php foreach($lowStock as $ls): ?>
    <a href="products.php?edit=<?=$ls['id']?>" class="rounded-lg bg-white border border-amber-200 px-3 py-1 text-xs text-amber-900 hover:bg-amber-100 transition">
      <?=e($ls['name'])?> · <b><?=(int)$ls['stock_qty']?></b> left
    </a>
    <?php endforeach ?>
    <?php foreach($lowIngredients as $li): ?>
    <a href="ingredients.php" class="inline-flex items-center gap-1.5 rounded-lg bg-white border border-amber-200 px-3 py-1 text-xs text-amber-900 hover:bg-amber-100 transition">
      <?=icon('package','w-3.5 h-3.5 text-amber-700')?> <?=e($li['name'])?> · <b><?=rtrim(rtrim((string)$li['stock_qty'],'0'),'.')?> <?=e($li['unit'])?></b>
    </a>
    <?php endforeach ?>
  </div>
</div>
<?php endif ?>

<div class="grid lg:grid-cols-3 gap-4">
  <div data-reveal class="<?=card('p-5 lg:col-span-2')?>">
    <h2 class="font-semibold mb-3">Paid sales – last 7 days</h2>
    <div class="relative h-64"><canvas id="c"></canvas></div>
  </div>
  <div data-reveal data-delay="90" class="<?=card('p-5 flex flex-col justify-between')?>">
    <div>
      <h2 class="font-semibold mb-3">Payments (30 days)</h2>
      <?php if($byMethod): ?>
      <div class="relative h-44 mb-3"><canvas id="pmChart"></canvas></div>
      <div class="space-y-1 text-xs">
        <?php foreach($byMethod as $m): ?>
        <div class="flex justify-between"><span class="text-mute"><?=e($m['m'])?> (<?=$m['c']?>)</span><b><?=money($m['t'])?></b></div>
        <?php endforeach ?>
      </div>
      <?php else: ?><p class="text-sm text-mute py-8 text-center">No paid orders in the last 30 days.</p><?php endif ?>
    </div>
  </div>
</div>

<div class="grid lg:grid-cols-3 gap-4 mt-4">
  <div data-reveal class="<?=card('p-5 lg:col-span-2 overflow-x-auto')?>">
    <div class="flex items-center justify-between mb-3">
      <h2 class="font-semibold">Recent transactions</h2>
      <a href="orders.php" class="text-xs font-semibold text-[#C978A1] hover:underline">View all →</a>
    </div>
    <table class="w-full text-sm min-w-[32rem]">
      <thead><tr class="text-left text-xs uppercase tracking-wide text-mute"><th class="pb-2">Order</th><th class="pb-2">Customer</th><th class="pb-2">Status</th><th class="pb-2">Payment</th><th class="pb-2 text-right">Total</th></tr></thead>
      <tbody>
      <?php foreach($rec as $o): ?>
      <tr class="border-t border-line">
        <td class="py-2.5"><a class="font-semibold text-[#C978A1] hover:underline" href="orders.php?view=<?=$o['id']?>"><?=e($o['order_no'])?></a></td>
        <td><?=e(order_display_name($o))?></td>
        <td><span class="rounded-full bg-soft px-2 py-0.5 text-xs"><?=ucfirst(e($o['status']))?></span></td>
        <td><?=ucfirst(e($o['payment_status']))?></td>
        <td class="text-right font-medium"><?=money($o['total'])?></td>
      </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div data-reveal data-delay="90" class="<?=card('p-5')?>">
    <h2 class="font-semibold mb-3">Best sellers (paid)</h2>
    <?php if(!$best): ?><p class="text-sm text-mute py-4">No paid sales yet.</p><?php endif ?>
    <div class="space-y-2.5">
      <?php $rank=1; foreach($best as $b): ?>
      <div class="flex items-center justify-between gap-2 text-sm">
        <span class="flex items-center gap-2 min-w-0"><span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-soft text-xs font-bold text-[#C978A1]"><?=$rank++?></span><span class="truncate"><?=e($b['n'])?></span></span>
        <b class="shrink-0"><?=$b['q']?> sold</b>
      </div>
      <?php endforeach ?>
    </div>
  </div>
</div>

<script src="<?=BASE?>/assets/vendor/chart.umd.min.js"></script>
<script>
if(window.Chart){
  new Chart(document.getElementById('c'),{
    type:'bar',
    data:{labels:<?=json_encode(array_column($sales,'d'))?>,datasets:[{label:<?=json_encode(currency_symbol())?>,data:<?=json_encode(array_map('floatval',array_column($sales,'t')))?>,backgroundColor:'#EFA1C4',hoverBackgroundColor:'#C978A1',borderRadius:10}]},
    options:{maintainAspectRatio:false,plugins:{legend:{display:false}}}
  });
  var pmEl=document.getElementById('pmChart');
  if(pmEl){
    new Chart(pmEl,{
      type:'doughnut',
      data:{labels:<?=json_encode(array_column($byMethod,'m'))?>,datasets:[{data:<?=json_encode(array_map('floatval',array_column($byMethod,'t')))?>,backgroundColor:['#EFA1C4','#C978A1','#F59E0B','#60A5FA','#34D399'],borderWidth:0}]},
      options:{maintainAspectRatio:false,cutout:'64%',plugins:{legend:{display:false}}}
    });
  }
}
</script>
<?php foot();
