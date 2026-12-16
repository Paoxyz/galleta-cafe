<?php require '../includes/layout.php'; require_role(['admin']); $d=db();

// Admin order override actions (status change, mark paid, refund)
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $oid=(int)($_POST['order_id']??0);
  $act=(string)($_POST['act']??'');
  $d->beginTransaction();
  try{
    $sel=$d->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');
    $sel->execute([$oid]);
    $ord=$sel->fetch();
    if(!$ord){
      $d->rollBack();
      flash('Order not found.','err');
      go('admin/orders.php');
    }
    if($act==='status'){
      $newStatus=(string)($_POST['status']??'');
      if(in_array($newStatus,['pending','confirmed','preparing','ready','out_for_delivery','completed','cancelled'],true)){
        $wasCancelled=$ord['status']==='cancelled';
        $reason=trim((string)($_POST['reject_reason']??''));
        $rider=substr(trim((string)($_POST['rider_name']??'')),0,80);
        $d->prepare('UPDATE orders SET status=?, rider_name=IF(?<>"",?,rider_name), reject_reason=IF(?<>"",?,reject_reason) WHERE id=?')
          ->execute([$newStatus,$rider,$rider,$reason,substr($reason,0,200),$oid]);
        if($newStatus==='cancelled' && !$wasCancelled) restore_order_stock($d,$oid);
        if($newStatus==='completed') record_order_paid($d,$oid);
        $d->commit();
        log_act("admin order {$ord['order_no']}: status -> $newStatus");
        flash("Order {$ord['order_no']} updated to ".ucwords(str_replace('_',' ',$newStatus)).'.');
        go('admin/orders.php?view='.$oid);
      }
    } elseif($act==='mark_paid'){
      if(record_order_paid($d,$oid,$_POST['payment_ref']??null)){
        $d->commit();
        log_act("admin order {$ord['order_no']}: marked paid");
        flash("Order {$ord['order_no']} marked as paid.");
      } else {
        $d->rollBack();
        flash('Order is already marked paid.');
      }
      go('admin/orders.php?view='.$oid);
    } elseif($act==='refund'){
      if($ord['payment_status']!=='paid'){
        $d->rollBack();
        flash('Only paid orders can be refunded.','err');
      } else {
        $d->prepare("UPDATE orders SET payment_status='refunded', status='cancelled', reject_reason=COALESCE(NULLIF(reject_reason,''),'Refunded by admin') WHERE id=?")->execute([$oid]);
        refund_order_points($d,$oid);
        if($ord['status']!=='cancelled') restore_order_stock($d,$oid);
        $d->commit();
        log_act("admin order {$ord['order_no']}: refunded");
        flash("Order {$ord['order_no']} refunded (stock & loyalty points reconciled).");
      }
      go('admin/orders.php?view='.$oid);
    }
    $d->rollBack();
  }catch(PDOException $x){
    $d->rollBack();
    flash('Could not update order.','err');
  }
  go('admin/orders.php'.($oid?'?view='.$oid:''));
}

// Single order detail view
$viewId=(int)($_GET['view']??0);
if($viewId>0){
  $s=$d->prepare('SELECT o.*,u.name customer,u.email customer_email,srv.name server_name FROM orders o LEFT JOIN users u ON u.id=o.customer_id LEFT JOIN users srv ON srv.id=o.server_id WHERE o.id=? LIMIT 1');
  $s->execute([$viewId]);
  $ord=$s->fetch();
  if(!$ord){ flash('Order not found.','err'); go('admin/orders.php'); }
  $it=$d->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$viewId]); $items=$it->fetchAll();
  $py=$d->prepare('SELECT * FROM payments WHERE order_id=? ORDER BY id DESC'); $py->execute([$viewId]); $payments=$py->fetchAll();
  head('Order '.$ord['order_no']); ?>
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
      <a href="orders.php" class="text-xs font-semibold text-[#C978A1] hover:underline">← Back to orders</a>
      <h1 class="text-2xl font-semibold mt-1"><?=e($ord['order_no'])?></h1>
      <p class="text-sm text-mute"><?=e(order_display_name($ord))?><?php if($ord['customer_email']): ?> (<?=e($ord['customer_email'])?>)<?php else: ?> (Guest)<?php endif ?> · <?=date('M j, Y g:i A',strtotime($ord['created_at']))?></p>
    </div>
    <a href="<?=BASE?>/receipt.php?order=<?=rawurlencode($ord['order_no'])?>" class="rounded-full border border-line px-4 py-2 text-sm hover:bg-soft">Print receipt</a>
  </div>

  <div class="grid lg:grid-cols-3 gap-4">
    <div class="<?=card('p-5 lg:col-span-2 space-y-4')?>">
      <h2 class="font-semibold">Items</h2>
      <div class="divide-y divide-line">
        <?php foreach($items as $x): ?>
        <div class="py-2.5 flex justify-between gap-3 text-sm">
          <div>
            <b><?=$x['qty']?> × <?=e($x['product_name'])?></b>
            <?php if(!empty($x['options_text'])): ?><div class="text-xs text-[#C978A1]"><?=e($x['options_text'])?></div><?php endif ?>
          </div>
          <span><?=money($x['price']*$x['qty'])?></span>
        </div>
        <?php endforeach ?>
      </div>
      <div class="border-t border-line pt-3 text-sm space-y-1">
        <div class="flex justify-between"><span>Subtotal</span><span><?=money($ord['subtotal'])?></span></div>
        <?php if((float)$ord['discount']>0): ?><div class="flex justify-between text-green-700"><span>Discount (<?=e($ord['promo_code']?:'Promo')?><?=!empty($ord['points_redeemed'])?' + '.(int)$ord['points_redeemed'].' pts':''?>)</span><span>−<?=money($ord['discount'])?></span></div><?php endif ?>
        <div class="flex justify-between"><span>Service charge</span><span><?=money($ord['service_charge'])?></span></div>
        <div class="flex justify-between"><span>Tax</span><span><?=money($ord['tax'])?></span></div>
        <?php if((float)($ord['delivery_fee']??0)>0): ?><div class="flex justify-between"><span>Delivery fee</span><span><?=money($ord['delivery_fee'])?></span></div><?php endif ?>
        <div class="flex justify-between font-semibold text-base pt-2 border-t border-line"><span>Total</span><span><?=money($ord['total'])?></span></div>
        <?php if(!empty($ord['cash_tendered'])): ?><div class="flex justify-between text-xs text-mute"><span>Cash tendered</span><span><?=money($ord['cash_tendered'])?></span></div><?php endif ?>
        <?php if($ord['change_due']!==null): ?><div class="flex justify-between text-xs font-medium"><span>Change due</span><span><?=money($ord['change_due'])?></span></div><?php endif ?>
      </div>
      <?php if($cn=order_clean_notes($ord)): ?><p class="text-xs bg-soft rounded-2xl p-3"><b>Notes:</b> <?=e($cn)?></p><?php endif ?>
      <?php if($ord['reject_reason']): ?><p class="text-xs bg-red-50 text-red-800 rounded-2xl p-3"><b>Cancel/Reject reason:</b> <?=e($ord['reject_reason'])?></p><?php endif ?>
    </div>

    <div class="space-y-4">
      <div class="<?=card('p-5 space-y-3 text-sm')?>">
        <h2 class="font-semibold">Order details</h2>
        <div class="flex justify-between"><span class="text-mute">Type</span><span class="capitalize"><?=e($ord['order_type'])?><?php if($ord['table_no']): ?> · <?=e($ord['table_no'])?><?php endif ?></span></div>
        <?php if(!empty($ord['delivery_address'])): ?><div class="flex justify-between gap-4"><span class="text-mute shrink-0">Address</span><span class="text-right"><?=e($ord['delivery_address'])?></span></div><?php endif ?>
        <?php if(!empty($ord['rider_name'])): ?><div class="flex justify-between"><span class="text-mute">Rider</span><span><?=e($ord['rider_name'])?></span></div><?php endif ?>
        <?php if(!empty($ord['pickup_time'])): ?><div class="flex justify-between"><span class="text-mute">Requested time</span><span><?=e($ord['pickup_time'])?></span></div><?php endif ?>
        <div class="flex justify-between"><span class="text-mute">Status</span><span class="rounded-full bg-soft px-2.5 py-0.5 text-xs font-medium"><?=ucwords(str_replace('_',' ',e($ord['status'])))?></span></div>
        <div class="flex justify-between"><span class="text-mute">Payment</span><span><?=e($ord['payment_method'])?> · <b><?=ucfirst(e($ord['payment_status']))?></b></span></div>
        <?php if($ord['payment_ref']): ?><div class="flex justify-between"><span class="text-mute">Reference</span><span><?=e($ord['payment_ref'])?></span></div><?php endif ?>
        <?php if((int)($ord['points_earned']??0)>0): ?><div class="flex justify-between"><span class="text-mute">Points earned</span><span class="text-[#C978A1] font-semibold">+<?=(int)$ord['points_earned']?> pts</span></div><?php endif ?>
        <?php if($ord['server_name']): ?><div class="flex justify-between"><span class="text-mute">Handled by</span><span><?=e($ord['server_name'])?></span></div><?php endif ?>
      </div>

      <form method="post" class="<?=card('p-5 space-y-3')?>">
        <?=csrf()?>
        <input type="hidden" name="order_id" value="<?=$ord['id']?>">
        <input type="hidden" name="act" value="status">
        <h2 class="font-semibold text-sm">Update status</h2>
        <select name="status" class="<?=INP?> text-sm">
          <?php foreach(['pending','confirmed','preparing','ready','out_for_delivery','completed','cancelled'] as $st): ?>
          <option value="<?=$st?>" <?=$ord['status']===$st?'selected':''?>><?=ucwords(str_replace('_',' ',$st))?></option>
          <?php endforeach ?>
        </select>
        <input name="rider_name" value="<?=e($ord['rider_name']??'')?>" class="<?=INP?> text-sm" placeholder="Rider name (optional, for delivery)">
        <input name="reject_reason" class="<?=INP?> text-sm" placeholder="Reason (optional, if cancelling)">
        <button class="<?=BTN?> w-full text-sm">Save status</button>
      </form>

      <div class="<?=card('p-5 space-y-2')?>">
        <h2 class="font-semibold text-sm">Payment actions</h2>
        <?php if($ord['payment_status']==='unpaid'): ?>
        <form method="post" class="space-y-2">
          <?=csrf()?>
          <input type="hidden" name="order_id" value="<?=$ord['id']?>">
          <input type="hidden" name="act" value="mark_paid">
          <input name="payment_ref" value="<?=e($ord['payment_ref']??'')?>" class="<?=INP?> !py-2 text-xs" placeholder="Reference # (optional)">
          <button class="w-full rounded-full bg-green-600 text-white py-2 text-sm font-medium hover:bg-green-700">Mark as paid</button>
        </form>
        <?php elseif($ord['payment_status']==='paid'): ?>
        <form method="post" onsubmit="return confirm('Mark this order as refunded and cancel it?')">
          <?=csrf()?>
          <input type="hidden" name="order_id" value="<?=$ord['id']?>">
          <input type="hidden" name="act" value="refund">
          <button class="w-full rounded-full border border-red-300 bg-red-50 text-red-700 py-2 text-sm font-medium hover:bg-red-100">Issue refund / void</button>
        </form>
        <?php else: ?>
        <p class="text-xs text-mute">This order has been refunded.</p>
        <?php endif ?>
        <?php if($payments): ?>
        <div class="pt-2 border-t border-line text-xs text-mute space-y-1">
          <b>Payment log</b>
          <?php foreach($payments as $p): ?>
          <div><?=money($p['amount'])?> via <?=e($p['method'])?><?=$p['reference_no']?' ('.e($p['reference_no']).')':''?> · <?=date('M j, g:i A',strtotime($p['paid_at']))?></div>
          <?php endforeach ?>
        </div>
        <?php endif ?>
      </div>
    </div>
  </div>
  <?php foot(); exit;
}

// Paginated order list
$q=trim((string)($_GET['q']??''));
$status=(string)($_GET['status']??'');
$payment=(string)($_GET['payment']??'');
$otype=(string)($_GET['type']??'');
$from=(string)($_GET['from']??'');
$to=(string)($_GET['to']??'');
$page=max(1,(int)($_GET['page']??1));
$perPage=25;

$where=[]; $params=[];
if($q){
  $where[]='(o.order_no LIKE ? OR u.name LIKE ? OR o.guest_name LIKE ? OR o.table_no LIKE ? OR o.payment_ref LIKE ? OR o.notes LIKE ?)';
  for($k=0;$k<6;$k++) $params[]="%$q%";
}
if(in_array($status,['pending','confirmed','preparing','ready','out_for_delivery','completed','cancelled'],true)){ $where[]='o.status=?'; $params[]=$status; }
if(in_array($payment,['unpaid','paid','refunded'],true)){ $where[]='o.payment_status=?'; $params[]=$payment; }
if(in_array($otype,['dine-in','takeaway','delivery'],true)){ $where[]='o.order_type=?'; $params[]=$otype; }
if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)){ $where[]='o.created_at>=?'; $params[]=$from.' 00:00:00'; } else { $from=''; }
if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)){ $where[]='o.created_at<=?'; $params[]=$to.' 23:59:59'; } else { $to=''; }
$whereSql=$where ? ' WHERE '.implode(' AND ',$where) : '';

if(($_GET['format']??'')==='csv'){
  $exp=$d->prepare('SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id'.$whereSql.' ORDER BY o.id DESC LIMIT 2000');
  $exp->execute($params);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="galleta-orders-'.date('Ymd').'.csv"');
  $out=fopen('php://output','w');
  fputcsv($out,['Order No','Customer','Type','Table','Date','Subtotal','Discount','Service','Tax','Total','Payment Method','Payment Ref','Payment Status','Status']);
  foreach($exp->fetchAll() as $o){
    fputcsv($out,[$o['order_no'],order_display_name($o),$o['order_type'],$o['table_no']??'',$o['created_at'],$o['subtotal'],$o['discount'],$o['service_charge'],$o['tax'],$o['total'],$o['payment_method'],$o['payment_ref']??'',$o['payment_status'],$o['status']]);
  }
  fclose($out);
  exit;
}

$cntStmt=$d->prepare('SELECT COUNT(*) FROM orders o LEFT JOIN users u ON u.id=o.customer_id'.$whereSql);
$cntStmt->execute($params);
$totalRows=(int)$cntStmt->fetchColumn();
$totalPages=max(1,(int)ceil($totalRows/$perPage));
$page=min($page,$totalPages);
$offset=($page-1)*$perPage;

$sql='SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id'.$whereSql." ORDER BY o.id DESC LIMIT $perPage OFFSET $offset";
$s=$d->prepare($sql); $s->execute($params); $orders=$s->fetchAll();

$itemPrevStmt=$d->prepare('SELECT product_name, qty FROM order_items WHERE order_id=?');
$orderItemSummary=[];
foreach($orders as $o){
  $itemPrevStmt->execute([$o['id']]);
  $rows=$itemPrevStmt->fetchAll();
  $totQty=0; $first='';
  foreach($rows as $r){ $totQty+=(int)$r['qty']; if($first==='') $first=$r['product_name']; }
  $more=max(0,count($rows)-1);
  $orderItemSummary[$o['id']]=['qty'=>$totQty,'preview'=>$first.($more>0?" +$more more":'')];
}

$statusCounts=$d->query('SELECT status, COUNT(*) c FROM orders GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$allOrdersCount=array_sum($statusCounts);
$exportQs=http_build_query(array_filter(['q'=>$q,'status'=>$status,'payment'=>$payment,'type'=>$otype,'from'=>$from,'to'=>$to,'format'=>'csv']));
$hasExtraFilters=($payment!==''||$otype!==''||$from!==''||$to!=='');

$statusBadge=fn($st)=>match($st){
  'pending'=>'bg-amber-100 text-amber-900',
  'confirmed'=>'bg-sky-100 text-sky-800',
  'preparing'=>'bg-purple-100 text-purple-800',
  'ready'=>'bg-green-100 text-green-800',
  'out_for_delivery'=>'bg-indigo-100 text-indigo-800',
  'completed'=>'bg-soft text-ink',
  'cancelled'=>'bg-red-100 text-red-700',
  default=>'bg-soft text-ink'
};
$payBadge=fn($ps)=>match($ps){
  'paid'=>'bg-green-100 text-green-800',
  'refunded'=>'bg-red-100 text-red-700',
  default=>'bg-amber-100 text-amber-800'
};

head('Orders'); ?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
  <div>
    <h1 class="font-display text-2xl sm:text-3xl font-semibold">Orders</h1>
    <p class="text-xs text-mute mt-0.5"><?=$totalRows?> matching order<?=$totalRows!==1?'s':''?> · click any row to inspect or update.</p>
  </div>
  <div class="flex gap-2">
    <a href="pos.php" class="<?=BTN?> !py-2 !px-4 text-xs">+ Take Order</a>
    <a href="?<?=e($exportQs)?>" class="nav-action rounded-full border border-line bg-white px-4 py-2 text-xs font-semibold hover:bg-soft">⬇ Export CSV</a>
  </div>
</div>

<!-- One-Click Status Tabs -->
<div class="flex gap-1.5 overflow-x-auto pb-2 mb-3 text-xs">
  <a href="orders.php" class="rounded-full px-3.5 py-2 border whitespace-nowrap transition <?=$status===''?'bg-brand border-[#C978A1] font-bold text-ink':'bg-white border-line hover:bg-soft'?>">All (<?=$allOrdersCount?>)</a>
  <?php foreach(['pending'=>'New','confirmed'=>'Confirmed','preparing'=>'Preparing','ready'=>'Ready','out_for_delivery'=>'Out for Delivery','completed'=>'Completed','cancelled'=>'Cancelled'] as $sk=>$sl): ?>
  <a href="?status=<?=$sk?>" class="rounded-full px-3.5 py-2 border whitespace-nowrap transition <?=$status===$sk?'bg-brand border-[#C978A1] font-bold text-ink':'bg-white border-line hover:bg-soft'?>"><?=$sl?> (<?=(int)($statusCounts[$sk]??0)?>)</a>
  <?php endforeach ?>
</div>

<!-- Clean Search + Collapsible Extra Filters -->
<form method="get" class="<?=card('p-3.5 mb-4 space-y-3')?>">
  <?php if($status): ?><input type="hidden" name="status" value="<?=e($status)?>"><?php endif ?>
  <div class="flex flex-wrap gap-2 items-center">
    <div class="relative flex-1 min-w-[14rem]">
      <input data-clearable class="<?=INP?> !py-2 !pl-9 text-sm" name="q" value="<?=e($q)?>" placeholder="Search order #, customer, table, or ref…">
      <span class="absolute left-3 top-1/2 -translate-y-1/2 text-mute"><?=icon('search','w-4 h-4')?></span>
    </div>
    <button class="<?=BTN?> !py-2 !px-5 text-sm">Search</button>
    <?php if($q||$status||$hasExtraFilters): ?><a href="orders.php" class="text-xs text-mute underline px-2">Reset</a><?php endif ?>
  </div>
  <details <?=$hasExtraFilters?'open':''?> class="text-xs">
    <summary class="cursor-pointer font-semibold text-mute hover:text-ink list-none inline-flex items-center gap-1.5"><?=icon('sliders-horizontal','w-3.5 h-3.5 text-[#C978A1]')?> More filters (payment, type, date range)</summary>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-2.5 mt-2.5 pt-2.5 border-t border-line/70">
      <label>Payment<select class="<?=INP?> !py-1.5 mt-1 text-xs" name="payment"><option value="">All payments</option><option value="unpaid" <?=$payment==='unpaid'?'selected':''?>>Unpaid</option><option value="paid" <?=$payment==='paid'?'selected':''?>>Paid</option><option value="refunded" <?=$payment==='refunded'?'selected':''?>>Refunded</option></select></label>
      <label>Type<select class="<?=INP?> !py-1.5 mt-1 text-xs" name="type"><option value="">All types</option><option value="dine-in" <?=$otype==='dine-in'?'selected':''?>>Dine-in</option><option value="takeaway" <?=$otype==='takeaway'?'selected':''?>>Takeaway</option><option value="delivery" <?=$otype==='delivery'?'selected':''?>>Delivery</option></select></label>
      <label>From<input class="<?=INP?> !py-1.5 mt-1 text-xs" type="date" name="from" value="<?=e($from)?>"></label>
      <label>To<input class="<?=INP?> !py-1.5 mt-1 text-xs" type="date" name="to" value="<?=e($to)?>"></label>
    </div>
  </details>
</form>

<div class="<?=card('overflow-x-auto')?>">
  <table class="w-full min-w-[54rem] text-sm">
    <thead><tr class="text-left text-[11px] uppercase tracking-wider text-mute bg-light/70"><th class="p-3.5">Order & Time</th><th>Customer & Type</th><th>Items</th><th>Total</th><th>Status</th><th>Payment</th><th class="p-3.5 text-right">Actions</th></tr></thead>
    <tbody>
      <?php foreach($orders as $o): $sum=$orderItemSummary[$o['id']]??['qty'=>0,'preview'=>'']; ?>
      <tr class="border-t border-line hover:bg-soft/30 transition-colors">
        <td class="p-3.5">
          <a class="font-bold text-[#C978A1] hover:underline" href="?view=<?=$o['id']?>"><?=e($o['order_no'])?></a>
          <div class="text-[11px] text-mute"><?=date('M j, g:i A',strtotime($o['created_at']))?></div>
        </td>
        <td>
          <div class="font-medium"><?=e(order_display_name($o))?><?php if(!$o['customer_id']): ?> <span class="text-[10px] text-mute">(Guest)</span><?php endif ?></div>
          <div class="text-[11px] text-mute capitalize"><?=e($o['order_type'])?><?php if($o['table_no']): ?> · <b><?=e($o['table_no'])?></b><?php endif ?></div>
        </td>
        <td>
          <div class="text-xs font-medium truncate max-w-[14rem]"><?=e($sum['preview']?:'—')?></div>
          <div class="text-[11px] text-mute"><?=$sum['qty']?> item<?=$sum['qty']===1?'':'s'?></div>
        </td>
        <td class="font-bold"><?=money($o['total'])?></td>
        <td><span class="rounded-full px-2.5 py-1 text-xs font-semibold <?=$statusBadge($o['status'])?>"><?=ucwords(str_replace('_',' ',e($o['status'])))?></span></td>
        <td>
          <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?=$payBadge($o['payment_status'])?>"><?=ucfirst(e($o['payment_status']))?></span>
          <div class="text-[11px] text-mute mt-0.5"><?=e($o['payment_method'])?></div>
        </td>
        <td class="p-3.5 text-right whitespace-nowrap">
          <div class="inline-flex items-center gap-1.5">
            <?php if($o['payment_status']==='unpaid' && $o['status']!=='cancelled'): ?>
            <form method="post" class="inline"><?=csrf()?><input type="hidden" name="order_id" value="<?=$o['id']?>"><input type="hidden" name="act" value="mark_paid"><button class="inline-flex items-center gap-1 rounded-lg bg-green-50 border border-green-300 px-2.5 py-1 text-xs font-semibold text-green-800 hover:bg-green-100"><?=icon('check','w-3 h-3')?> Paid</button></form>
            <?php endif ?>
            <a class="rounded-lg border border-line bg-white px-3 py-1 text-xs font-semibold hover:bg-soft" href="?view=<?=$o['id']?>">Manage</a>
            <a class="inline-flex items-center justify-center rounded-lg border border-line bg-white px-2.5 py-1 text-xs hover:bg-soft" title="Print receipt" href="<?=BASE?>/receipt.php?order=<?=rawurlencode($o['order_no'])?>"><?=icon('printer','w-3.5 h-3.5 text-[#C978A1]')?></a>
          </div>
        </td>
      </tr>
      <?php endforeach ?>
      <?php if(!$orders): ?><tr><td class="p-10 text-center text-mute" colspan="7">No orders match your filter.</td></tr><?php endif ?>
    </tbody>
  </table>
</div>
<?php if($totalPages>1):
  $baseQs=http_build_query(array_filter(['q'=>$q,'status'=>$status,'payment'=>$payment,'type'=>$otype,'from'=>$from,'to'=>$to]));
  $link=fn($p)=>'?'.($baseQs?$baseQs.'&':'').'page='.$p;
?>
<div class="mt-4 flex items-center justify-between text-sm">
  <span class="text-mute">Page <?=$page?> of <?=$totalPages?></span>
  <div class="flex gap-2">
    <?php if($page>1): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page-1))?>">← Previous</a><?php endif ?>
    <?php if($page<$totalPages): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page+1))?>">Next →</a><?php endif ?>
  </div>
</div>
<?php endif;
foot();
