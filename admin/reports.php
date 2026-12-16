<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
$from=$_GET['from']??date('Y-m-d',strtotime('-6 days'));
$to=$_GET['to']??date('Y-m-d');
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)) $from=date('Y-m-d',strtotime('-6 days'));
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)) $to=date('Y-m-d');

$where="o.created_at>=? AND o.created_at<=? AND o.status<>'cancelled' AND o.payment_status='paid'";
$params=[$from.' 00:00:00', $to.' 23:59:59'];

$summary=$d->prepare("SELECT COUNT(*) orders,COALESCE(SUM(o.total),0) sales,COALESCE(SUM(o.discount),0) discounts,COALESCE(SUM(o.tax),0) tax,COALESCE(SUM(o.service_charge),0) service FROM orders o WHERE $where");
$summary->execute($params);
$summary=$summary->fetch();

$unpaid=$d->prepare("SELECT COUNT(*) cnt, COALESCE(SUM(o.total),0) total FROM orders o WHERE o.created_at>=? AND o.created_at<=? AND o.status<>'cancelled' AND o.payment_status='unpaid'");
$unpaid->execute($params);
$unpaid=$unpaid->fetch();

$daily=$d->prepare("SELECT DATE(o.created_at) d, COUNT(*) orders, COALESCE(SUM(o.total),0) sales FROM orders o WHERE $where GROUP BY d ORDER BY d");
$daily->execute($params);
$daily=$daily->fetchAll();

$byMethod=$d->prepare("SELECT COALESCE(NULLIF(o.payment_method,''),'Other') m, COUNT(*) cnt, COALESCE(SUM(o.total),0) sales FROM orders o WHERE $where GROUP BY m ORDER BY sales DESC");
$byMethod->execute($params);
$byMethod=$byMethod->fetchAll();

$byType=$d->prepare("SELECT o.order_type t, COUNT(*) cnt, COALESCE(SUM(o.total),0) sales FROM orders o WHERE $where GROUP BY t ORDER BY sales DESC");
$byType->execute($params);
$byType=$byType->fetchAll();

$byCat=$d->prepare("SELECT COALESCE(c.name,'Uncategorized') cat, SUM(i.qty) qty, SUM(i.qty*i.price) revenue FROM order_items i JOIN orders o ON o.id=i.order_id LEFT JOIN products p ON p.id=i.product_id LEFT JOIN categories c ON c.id=p.category_id WHERE $where GROUP BY cat ORDER BY revenue DESC");
$byCat->execute($params);
$byCat=$byCat->fetchAll();

$best=$d->prepare("SELECT i.product_name,SUM(i.qty) qty,SUM(i.qty*i.price) revenue FROM order_items i JOIN orders o ON o.id=i.order_id WHERE $where GROUP BY i.product_name ORDER BY qty DESC LIMIT 10");
$best->execute($params);
$best=$best->fetchAll();

$cogsStmt=$d->prepare("SELECT COALESCE(SUM(i.qty * COALESCE(i.unit_cost, p.cost_price, 0)),0) FROM order_items i JOIN orders o ON o.id=i.order_id LEFT JOIN products p ON p.id=i.product_id WHERE $where");
$cogsStmt->execute($params);
$totalCogs=round((float)$cogsStmt->fetchColumn(),2);

$expStmt=$d->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date>=? AND expense_date<=?');
$expStmt->execute([$from,$to]);
$totalExpenses=round((float)$expStmt->fetchColumn(),2);

$grossProfit=round((float)$summary['sales'] - $totalCogs, 2);
$netProfit=round($grossProfit - $totalExpenses, 2);

if(($_GET['format']??'')==='csv'){
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="galleta-sales-'.$from.'-to-'.$to.'.csv"');
  $out=fopen('php://output','w');
  fputcsv($out,['Paid sales report',$from,$to]);
  fputcsv($out,['Paid Orders',$summary['orders']]);
  fputcsv($out,['Paid Sales',$summary['sales']]);
  fputcsv($out,['COGS (Item Cost)',$totalCogs]);
  fputcsv($out,['Gross Profit',$grossProfit]);
  fputcsv($out,['Operating Expenses',$totalExpenses]);
  fputcsv($out,['Net Profit',$netProfit]);
  fputcsv($out,['Discounts',$summary['discounts']]);
  fputcsv($out,['Tax',$summary['tax']]);
  fputcsv($out,['Service Charge',$summary['service']]);
  fputcsv($out,[]);
  fputcsv($out,['Daily Breakdown']);
  fputcsv($out,['Date','Orders','Sales']);
  foreach($daily as $r) fputcsv($out,[$r['d'],$r['orders'],$r['sales']]);
  fputcsv($out,[]);
  fputcsv($out,['Category Breakdown']);
  fputcsv($out,['Category','Quantity','Revenue']);
  foreach($byCat as $r) fputcsv($out,[$r['cat'],$r['qty'],$r['revenue']]);
  fputcsv($out,[]);
  fputcsv($out,['Top Products']);
  fputcsv($out,['Product','Quantity','Revenue']);
  foreach($best as $row) fputcsv($out,[$row['product_name'],$row['qty'],$row['revenue']]);
  fclose($out);
  exit;
}

$today=date('Y-m-d');
$presets=[
  ['Today',$today,$today],
  ['Last 7 days',date('Y-m-d',strtotime('-6 days')),$today],
  ['Last 30 days',date('Y-m-d',strtotime('-29 days')),$today],
  ['This month',date('Y-m-01'),$today],
];

head('Reports'); ?>
<style>@media print{.no-print{display:none!important}}</style>
<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Performance</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Sales reports</h1>
    <p class="text-xs text-mute mt-1">Showing paid, non-cancelled orders. (<?=$unpaid['cnt']?> unpaid order<?=$unpaid['cnt']!=1?'s':''?> totaling <?=money($unpaid['total'])?> in this period.)</p>
  </div>
  <div class="no-print flex flex-wrap gap-2">
    <button type="button" onclick="window.print()" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 text-sm hover:bg-soft"><?=icon('printer','w-4 h-4 text-[#C978A1]')?> Print</button>
    <a class="<?=BTN?> !py-2 text-sm" href="?from=<?=e($from)?>&to=<?=e($to)?>&format=csv">Export CSV</a>
  </div>
</div>

<form method="get" class="no-print <?=card('p-4 mb-5')?> flex flex-wrap items-end gap-3">
  <label class="text-sm">From<input class="<?=INP?> mt-1" type="date" name="from" value="<?=e($from)?>"></label>
  <label class="text-sm">To<input class="<?=INP?> mt-1" type="date" name="to" value="<?=e($to)?>"></label>
  <button class="<?=BTN?>">Apply dates</button>
  <div class="flex flex-wrap gap-1.5 sm:ml-auto">
    <?php foreach($presets as $pr): $active=($from===$pr[1] && $to===$pr[2]); ?>
    <a href="?from=<?=$pr[1]?>&to=<?=$pr[2]?>" class="rounded-full px-3 py-1.5 text-xs font-medium border <?=$active?'bg-brand border-brand text-ink':'bg-white border-line hover:bg-soft'?>"><?=$pr[0]?></a>
    <?php endforeach ?>
  </div>
</form>

<div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-4 mb-5">
  <div data-reveal class="<?=card('p-4 border-t-4 border-t-brand/80')?>"><div class="text-xs text-mute">Paid orders</div><b class="text-2xl"><?=$summary['orders']?></b></div>
  <div data-reveal data-delay="40" class="<?=card('p-4 border-t-4 border-t-brand/80')?>"><div class="text-xs text-mute">Paid sales</div><b class="text-2xl text-[#C978A1]"><?=money($summary['sales'])?></b></div>
  <div data-reveal data-delay="80" class="<?=card('p-4 border-t-4 border-t-amber-300')?>"><div class="text-xs text-mute">Item cost (COGS)</div><b class="text-2xl"><?=money($totalCogs)?></b></div>
  <div data-reveal data-delay="120" class="<?=card('p-4 border-t-4 border-t-green-400')?>"><div class="text-xs text-mute">Gross profit</div><b class="text-2xl text-green-700"><?=money($grossProfit)?></b></div>
  <div data-reveal data-delay="160" class="<?=card('p-4 border-t-4 border-t-red-300')?>"><div class="text-xs text-mute">Expenses</div><b class="text-2xl text-red-700"><?=money($totalExpenses)?></b></div>
  <div data-reveal data-delay="200" class="<?=card('p-4 border-t-4 border-t-emerald-500')?>"><div class="text-xs text-mute">Net profit</div><b class="text-2xl <?=$netProfit>=0?'text-emerald-700':'text-red-700'?>"><?=money($netProfit)?></b></div>
  <div data-reveal data-delay="240" class="<?=card('p-4 border-t-4 border-t-brand/40')?>"><div class="text-xs text-mute">Discounts</div><b class="text-2xl"><?=money($summary['discounts'])?></b></div>
  <div data-reveal data-delay="280" class="<?=card('p-4 border-t-4 border-t-brand/40')?>"><div class="text-xs text-mute">Tax + Service</div><b class="text-2xl"><?=money((float)$summary['tax']+(float)$summary['service'])?></b></div>
</div>

<div class="grid lg:grid-cols-3 gap-4 mb-5">
  <div data-reveal class="<?=card('p-5 lg:col-span-2')?>">
    <h2 class="font-semibold mb-3">Daily sales trend</h2>
    <div class="relative h-64"><canvas id="repChart"></canvas></div>
  </div>
  <div data-reveal data-delay="80" class="<?=card('p-5 space-y-5')?>">
    <div>
      <h2 class="font-semibold mb-2">By payment method</h2>
      <?php if(!$byMethod): ?><p class="text-xs text-mute">No data.</p><?php endif ?>
      <div class="space-y-1.5 text-sm">
        <?php foreach($byMethod as $m): ?><div class="flex justify-between"><span><?=e($m['m'])?> <span class="text-xs text-mute">(<?=$m['cnt']?>)</span></span><b><?=money($m['sales'])?></b></div><?php endforeach ?>
      </div>
    </div>
    <div class="border-t border-line pt-4">
      <h2 class="font-semibold mb-2">By order type</h2>
      <?php if(!$byType): ?><p class="text-xs text-mute">No data.</p><?php endif ?>
      <div class="space-y-1.5 text-sm">
        <?php foreach($byType as $t): ?><div class="flex justify-between"><span class="capitalize"><?=e($t['t'])?> <span class="text-xs text-mute">(<?=$t['cnt']?>)</span></span><b><?=money($t['sales'])?></b></div><?php endforeach ?>
      </div>
    </div>
  </div>
</div>

<div class="grid lg:grid-cols-2 gap-4">
  <div data-reveal class="<?=card('overflow-x-auto')?>">
    <h2 class="p-4 font-semibold">Best-selling products (paid)</h2>
    <table class="w-full text-sm">
      <thead><tr class="border-t border-line text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Product</th><th>Qty</th><th class="p-3 text-right">Revenue</th></tr></thead>
      <tbody>
        <?php foreach($best as $row): ?><tr class="border-t border-line"><td class="p-3"><?=e($row['product_name'])?></td><td><?=$row['qty']?></td><td class="p-3 text-right font-medium"><?=money($row['revenue'])?></td></tr><?php endforeach ?>
        <?php if(!$best): ?><tr><td class="p-8 text-center text-mute" colspan="3">No paid sales in this date range.</td></tr><?php endif ?>
      </tbody>
    </table>
  </div>
  <div data-reveal data-delay="80" class="<?=card('overflow-x-auto')?>">
    <h2 class="p-4 font-semibold">Sales by category</h2>
    <table class="w-full text-sm">
      <thead><tr class="border-t border-line text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Category</th><th>Qty</th><th class="p-3 text-right">Revenue</th></tr></thead>
      <tbody>
        <?php foreach($byCat as $row): ?><tr class="border-t border-line"><td class="p-3"><?=e($row['cat'])?></td><td><?=$row['qty']?></td><td class="p-3 text-right font-medium"><?=money($row['revenue'])?></td></tr><?php endforeach ?>
        <?php if(!$byCat): ?><tr><td class="p-8 text-center text-mute" colspan="3">No category data in this date range.</td></tr><?php endif ?>
      </tbody>
    </table>
  </div>
</div>

<script src="<?=BASE?>/assets/vendor/chart.umd.min.js"></script>
<script>
if(window.Chart){
  new Chart(document.getElementById('repChart'),{
    type:'line',
    data:{
      labels:<?=json_encode(array_column($daily,'d'))?>,
      datasets:[{label:<?=json_encode(currency_symbol())?>,data:<?=json_encode(array_map('floatval',array_column($daily,'sales')))?>,borderColor:'#C978A1',backgroundColor:'rgba(239,161,196,0.22)',fill:true,tension:0.35,pointRadius:4,pointBackgroundColor:'#C978A1'}]
    },
    options:{maintainAspectRatio:false,plugins:{legend:{display:false}}}
  });
}
</script>
<?php foot();
