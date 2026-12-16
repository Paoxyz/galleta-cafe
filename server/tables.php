<?php require '../includes/layout.php'; require_role(['server','admin']);
$pdo=db();
$me=user();

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=(string)($_POST['act']??'');
  $table=trim((string)($_POST['table_no']??''));

  if($act==='assign_table'){
    $oid=(int)($_POST['order_id']??0);
    if($oid>0 && $table!==''){
      $pdo->prepare("UPDATE orders SET table_no=? WHERE id=? AND order_type='dine-in'")->execute([substr($table,0,20),$oid]);
      log_act("assigned order #$oid to $table");
      flash("Order assigned to $table.");
    }
    go('server/tables.php');
  }

  if($table!=='' && in_array($act,['pay_table','clear_table'],true)){
    $pdo->beginTransaction();
    try{
      $sel=$pdo->prepare("SELECT id,order_no,payment_status FROM orders WHERE order_type='dine-in' AND table_no=? AND status NOT IN('completed','cancelled') FOR UPDATE");
      $sel->execute([$table]);
      $rows=$sel->fetchAll();
      $count=0;
      foreach($rows as $r){
        if($act==='pay_table'){
          if(record_order_paid($pdo,(int)$r['id'])) $count++;
        } elseif($act==='clear_table'){
          record_order_paid($pdo,(int)$r['id']);
          $pdo->prepare("UPDATE orders SET status='completed', server_id=? WHERE id=?")->execute([$me['id'],(int)$r['id']]);
          $count++;
        }
      }
      $pdo->commit();
      if($act==='pay_table'){
        log_act("table $table: marked $count order(s) paid");
        flash($count ? "Marked $count order(s) on $table as paid." : "All orders on $table are already paid.");
      } else {
        log_act("table $table: cleared ($count order(s) completed)");
        flash("$table cleared ($count order(s) served & paid).");
      }
    }catch(PDOException $x){
      $pdo->rollBack();
      flash('Could not update table.','err');
    }
    go('server/tables.php');
  }
}

$active=$pdo->query("SELECT o.*,u.name cust FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_type='dine-in' AND o.status NOT IN('completed','cancelled') ORDER BY o.id ASC")->fetchAll();
$itStmt=$pdo->prepare('SELECT product_name, qty FROM order_items WHERE order_id=?');
$itemsByOrder=[];
foreach($active as $o){
  $itStmt->execute([$o['id']]);
  $itemsByOrder[$o['id']]=$itStmt->fetchAll();
}

$tableNames=cafe_tables();
$byTable=[];
$unassigned=[];
foreach($active as $o){
  $tn=trim((string)($o['table_no']??''));
  if($tn===''){ $unassigned[]=$o; continue; }
  if(!in_array($tn,$tableNames,true)) $tableNames[]=$tn;
  $byTable[$tn][]=$o;
}

$totalTables=count($tableNames);
$occupiedCount=count($byTable);
$availableCount=$totalTables-$occupiedCount;
$readyTables=0;
foreach($byTable as $orders){
  foreach($orders as $o){ if($o['status']==='ready'){ $readyTables++; break; } }
}

head('Dine-in Tables'); ?>
<style>
.tbl-filter{transition:all .18s ease}
.tbl-filter.is-on{background:#EFA1C4;border-color:#C978A1;color:#352B32;font-weight:700}
</style>

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
  <div>
    <h1 class="font-display text-2xl sm:text-3xl font-semibold">Dine-in Tables</h1>
    <p class="text-xs text-mute mt-0.5">Tap an available table to take an order, or manage active bills below.</p>
  </div>
  <div class="flex flex-wrap gap-2 text-xs font-semibold">
    <a href="board.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 hover:bg-soft"><?=icon('clipboard-list','w-3.5 h-3.5 text-[#C978A1]')?> Order Board</a>
    <a href="<?=BASE?>/admin/pos.php" class="<?=BTN?> !px-4 !py-2 text-xs">+ Walk-in Order</a>
  </div>
</div>

<!-- Quick Status Filter Pills -->
<div class="flex flex-wrap items-center gap-2 mb-5 text-xs">
  <button type="button" data-tbl-filter="all" class="tbl-filter is-on inline-flex items-center gap-1.5 rounded-xl border border-line px-4 py-2">All (<?=$totalTables?>)</button>
  <button type="button" data-tbl-filter="available" class="tbl-filter inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 hover:bg-soft"><span class="h-2 w-2 rounded-full bg-emerald-500"></span> Available (<?=$availableCount?>)</button>
  <button type="button" data-tbl-filter="occupied" class="tbl-filter inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 hover:bg-soft"><span class="h-2 w-2 rounded-full bg-[#C978A1]"></span> Occupied (<?=$occupiedCount?>)</button>
  <button type="button" data-tbl-filter="ready" class="tbl-filter inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 hover:bg-soft"><?=icon('bell','w-3.5 h-3.5 text-[#C978A1]')?> Ready to Serve (<?=$readyTables?>)</button>
</div>

<?php if($unassigned): ?>
<div class="mb-5 rounded-3xl border border-amber-200 bg-amber-50/90 p-4">
  <h2 class="text-sm font-semibold text-amber-900 mb-2.5 flex items-center gap-1.5"><?=icon('alert-triangle','w-4 h-4 text-amber-700')?> Dine-in orders needing a table (<?=count($unassigned)?>)</h2>
  <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
    <?php foreach($unassigned as $uo): ?>
    <form method="post" class="rounded-2xl bg-white border border-amber-200 p-2.5 flex items-center justify-between gap-2 text-xs">
      <?=csrf()?>
      <input type="hidden" name="act" value="assign_table">
      <input type="hidden" name="order_id" value="<?=$uo['id']?>">
      <div class="min-w-0">
        <b class="block truncate"><?=e($uo['order_no'])?> · <?=e(order_display_name($uo))?></b>
        <span class="text-mute"><?=money($uo['total'])?> · <?=ucfirst(e($uo['status']))?></span>
      </div>
      <div class="flex items-center gap-1 shrink-0">
        <select name="table_no" class="border border-line rounded-xl px-2 py-1 text-xs bg-light">
          <?php foreach($tableNames as $tn): ?><option value="<?=e($tn)?>"><?=e($tn)?></option><?php endforeach ?>
        </select>
        <button class="rounded-xl bg-brand px-2.5 py-1 font-semibold text-ink hover:bg-[#E58EB7]">Assign</button>
      </div>
    </form>
    <?php endforeach ?>
  </div>
</div>
<?php endif ?>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
  <?php $ti=0; foreach($tableNames as $tn):
    $orders=$byTable[$tn]??[];
    $occupied=!empty($orders);
    $unpaidTotal=0.0; $billTotal=0.0; $hasReady=false; $oldestTs=null; $guests=[]; $itemCount=0;
    foreach($orders as $o){
      $billTotal+=(float)$o['total'];
      if($o['payment_status']==='unpaid') $unpaidTotal+=(float)$o['total'];
      if($o['status']==='ready') $hasReady=true;
      $ts=strtotime($o['created_at']);
      if($oldestTs===null || $ts<$oldestTs) $oldestTs=$ts;
      $g=order_display_name($o);
      if(!in_array($g,$guests,true)) $guests[]=$g;
      foreach($itemsByOrder[$o['id']]??[] as $xi) $itemCount+=(int)$xi['qty'];
    }
    $mins=$oldestTs ? max(0,(int)floor((time()-$oldestTs)/60)) : 0;
    $state=$hasReady ? 'ready' : ($occupied ? 'occupied' : 'available');
    $shortNum=preg_replace('/^Table\s*/i','T',$tn);
    $posUrl=BASE.'/admin/pos.php?table='.rawurlencode($tn);
    $topBar=$hasReady ? 'border-t-4 border-t-green-500 ring-2 ring-green-300' : ($occupied ? 'border-t-4 border-t-[#C978A1]' : 'border-t-4 border-t-emerald-300/70');
  ?>
  <div data-tbl-card data-state="<?=$state?>" data-occupied="<?=$occupied?1:0?>" class="<?=card('cafe-card-hover p-4 flex flex-col justify-between '.$topBar)?>">
    <div>
      <!-- Table Header -->
      <div class="flex items-center justify-between gap-2 mb-3">
        <div class="flex items-center gap-2.5">
          <div class="h-10 w-10 rounded-2xl flex items-center justify-center font-bold text-sm <?=$hasReady?'bg-green-100 text-green-800':($occupied?'bg-soft text-[#C978A1]':'bg-emerald-50 text-emerald-700')?>"><?=e($shortNum)?></div>
          <div>
            <h2 class="font-semibold text-base leading-tight"><?=e($tn)?></h2>
            <p class="text-[11px] text-mute"><?=$occupied ? ($mins<1?'Just seated':$mins.'m seated') : 'Ready for guests'?></p>
          </div>
        </div>
        <?php if(!$occupied): ?>
        <span class="rounded-full bg-emerald-50 text-emerald-700 px-2.5 py-1 text-[11px] font-semibold">Available</span>
        <?php elseif($hasReady): ?>
        <span class="inline-flex items-center gap-1 rounded-full bg-green-600 text-white px-2.5 py-1 text-[11px] font-semibold"><span class="live-dot"></span> Ready</span>
        <?php else: ?>
        <span class="rounded-full bg-soft text-[#C978A1] px-2.5 py-1 text-[11px] font-semibold">Occupied</span>
        <?php endif ?>
      </div>

      <?php if(!$occupied): ?>
      <div class="rounded-2xl bg-light/70 border border-dashed border-line py-6 text-center text-xs text-mute mb-3">
        Open table
      </div>
      <?php else: ?>
      <div class="rounded-2xl bg-light border border-line/70 p-3 mb-3 space-y-2">
        <div class="flex items-center justify-between text-xs">
          <b class="truncate"><?=e(implode(', ',$guests))?></b>
          <span class="text-mute shrink-0"><?=$itemCount?> item<?=$itemCount===1?'':'s'?></span>
        </div>
        <div class="space-y-1">
          <?php foreach($orders as $o): ?>
          <div class="flex items-center justify-between gap-2 text-xs">
            <a href="board.php?q=<?=rawurlencode($o['order_no'])?>" class="font-medium text-[#C978A1] hover:underline truncate"><?=e($o['order_no'])?></a>
            <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold capitalize <?=$o['status']==='ready'?'bg-green-100 text-green-800':'bg-white border border-line text-mute'?>"><?=e($o['status'])?></span>
          </div>
          <?php endforeach ?>
        </div>
        <div class="pt-2 border-t border-line flex items-center justify-between text-xs">
          <span class="font-bold text-sm text-ink"><?=money($billTotal)?></span>
          <?php if($unpaidTotal>0): ?>
          <span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[11px] font-semibold">Unpaid <?=money($unpaidTotal)?></span>
          <?php else: ?>
          <span class="inline-flex items-center gap-1 rounded-lg bg-green-50 border border-green-200 text-green-800 px-2 py-0.5 text-[11px] font-semibold"><?=icon('check','w-3 h-3')?> Paid</span>
          <?php endif ?>
        </div>
      </div>
      <?php endif ?>
    </div>

    <!-- Clean Touch Action Bar -->
    <?php if(!$occupied): ?>
    <a href="<?=$posUrl?>" class="<?=BTN?> w-full !py-2.5 text-sm text-center">+ Take Order</a>
    <?php else: ?>
    <div class="space-y-2">
      <div class="flex gap-1.5">
        <?php if($unpaidTotal>0): ?>
        <form method="post" class="flex-1"><?=csrf()?><input type="hidden" name="table_no" value="<?=e($tn)?>"><button name="act" value="pay_table" class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl bg-green-600 text-white py-2 text-xs font-semibold hover:bg-green-700 transition"><?=icon('check','w-3.5 h-3.5')?> Mark Paid</button></form>
        <?php else: ?>
        <form method="post" class="flex-1" onsubmit="return confirm('Serve & clear <?=e($tn)?>?')"><?=csrf()?><input type="hidden" name="table_no" value="<?=e($tn)?>"><button name="act" value="clear_table" class="<?=BTN?> w-full !py-2 text-xs">Serve & Clear</button></form>
        <?php endif ?>
        <a href="<?=$posUrl?>" title="Add items" class="nav-action rounded-full border border-line bg-white px-3 py-2 text-xs font-semibold hover:bg-soft">+ Add</a>
        <a href="<?=BASE?>/receipt.php?order=<?=rawurlencode($orders[0]['order_no'])?>" title="Print bill" class="nav-action inline-flex items-center justify-center rounded-xl border border-line bg-white px-3 py-2 text-xs hover:bg-soft"><?=icon('printer','w-3.5 h-3.5 text-[#C978A1]')?></a>
      </div>
      <?php if($unpaidTotal>0): ?>
      <form method="post" onsubmit="return confirm('Mark paid, complete all orders, and clear <?=e($tn)?>?')"><?=csrf()?><input type="hidden" name="table_no" value="<?=e($tn)?>"><button name="act" value="clear_table" class="w-full text-[11px] text-mute hover:text-ink underline">Pay & Clear Table</button></form>
      <?php endif ?>
    </div>
    <?php endif ?>
  </div>
  <?php endforeach ?>
</div>

<script>
(function(){
  document.querySelectorAll('[data-tbl-filter]').forEach(function(btn){
    btn.addEventListener('click',function(){
      var f=btn.dataset.tblFilter;
      document.querySelectorAll('[data-tbl-filter]').forEach(function(x){ x.classList.remove('is-on'); x.classList.add('bg-white'); });
      btn.classList.add('is-on'); btn.classList.remove('bg-white');
      document.querySelectorAll('[data-tbl-card]').forEach(function(card){
        var show=true;
        if(f==='available') show=card.dataset.occupied==='0';
        else if(f==='occupied') show=card.dataset.occupied==='1';
        else if(f==='ready') show=card.dataset.state==='ready';
        card.classList.toggle('hidden',!show);
      });
    });
  });
})();
</script>
<?php foot();
