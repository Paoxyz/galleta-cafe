<?php require '../includes/layout.php'; require_role(['server','admin']);
$pdo=db();
$me=user();

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=(string)($_POST['act']??'');
  $table=trim((string)($_POST['table_no']??''));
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
        flash("$table cleared ($count order(s) completed & paid).");
      }
    }catch(PDOException $x){
      $pdo->rollBack();
      flash('Could not update table.','err');
    }
    go('server/tables.php');
  }
}

$active=$pdo->query("SELECT o.*,u.name cust FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_type='dine-in' AND o.status NOT IN('completed','cancelled') ORDER BY o.id ASC")->fetchAll();

// Build floor map: default Table 1..12 + any custom active table labels
$tableNames=[];
for($i=1;$i<=12;$i++) $tableNames[]='Table '.$i;
$byTable=[];
$unassigned=[];
foreach($active as $o){
  $tn=trim((string)($o['table_no']??''));
  if($tn===''){ $unassigned[]=$o; continue; }
  if(!in_array($tn,$tableNames,true)) $tableNames[]=$tn;
  $byTable[$tn][]=$o;
}
$occupiedCount=count($byTable);

head('Dine-in Tables'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Waiter floor view</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Dine-in tables</h1>
    <p class="text-sm text-mute mt-1"><?=$occupiedCount?> of <?=count($tableNames)?> tables currently occupied.</p>
  </div>
  <div class="flex gap-2">
    <a href="board.php" class="nav-action rounded-full border border-line bg-white px-4 py-2 text-sm hover:bg-soft">← Order Board</a>
    <a href="<?=BASE?>/admin/pos.php" class="<?=BTN?> !py-2 text-sm">+ New Counter Order</a>
  </div>
</div>

<?php if($unassigned): ?>
<div class="mb-5 rounded-3xl border border-amber-200 bg-amber-50 p-4">
  <h2 class="text-sm font-semibold text-amber-900 mb-2">Dine-in orders without a table number (<?=count($unassigned)?>)</h2>
  <div class="flex flex-wrap gap-2">
    <?php foreach($unassigned as $uo): ?>
    <a href="board.php?q=<?=rawurlencode($uo['order_no'])?>" class="rounded-full bg-white border border-amber-200 px-3 py-1 text-xs text-amber-900 hover:bg-amber-100">
      <b><?=e($uo['order_no'])?></b> · <?=e(order_display_name($uo))?> · <?=ucfirst(e($uo['status']))?> (<?=money($uo['total'])?>)
    </a>
    <?php endforeach ?>
  </div>
</div>
<?php endif ?>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
  <?php $ti=0; foreach($tableNames as $tn):
    $orders=$byTable[$tn]??[];
    $occupied=!empty($orders);
    $unpaidTotal=0.0; $billTotal=0.0; $hasReady=false;
    foreach($orders as $o){
      $billTotal+=(float)$o['total'];
      if($o['payment_status']==='unpaid') $unpaidTotal+=(float)$o['total'];
      if($o['status']==='ready') $hasReady=true;
    }
    $posUrl=BASE.'/admin/pos.php?table='.rawurlencode($tn);
  ?>
  <div data-reveal data-delay="<?=($ti++%4)*50?>" class="<?=card('cafe-card-hover p-4 flex flex-col justify-between '.($occupied ? ($hasReady?'ring-2 ring-green-400 bg-green-50/30':'ring-2 ring-brand/70 bg-soft/30') : ''))?>">
    <div>
      <div class="flex items-center justify-between gap-2 mb-2">
        <h2 class="font-display text-xl font-semibold"><?=e($tn)?></h2>
        <?php if(!$occupied): ?>
        <span class="rounded-full bg-green-100 text-green-800 px-2.5 py-0.5 text-xs font-semibold">Available</span>
        <?php elseif($hasReady): ?>
        <span class="inline-flex items-center gap-1 rounded-full bg-green-600 text-white px-2.5 py-0.5 text-xs font-semibold"><span class="live-dot"></span> Ready!</span>
        <?php else: ?>
        <span class="rounded-full bg-brand text-ink px-2.5 py-0.5 text-xs font-semibold">Occupied</span>
        <?php endif ?>
      </div>

      <?php if(!$occupied): ?>
      <p class="text-xs text-mute py-5 text-center">No active dine-in orders.</p>
      <?php else: ?>
      <div class="space-y-1.5 my-2 text-xs">
        <?php foreach($orders as $o): ?>
        <div class="rounded-2xl bg-white border border-line/80 px-2.5 py-2 flex items-center justify-between gap-2">
          <div class="min-w-0">
            <div class="font-semibold truncate"><?=e($o['order_no'])?> · <?=e(order_display_name($o))?></div>
            <div class="text-[11px] text-mute capitalize"><?=e($o['status'])?> · <?=e($o['payment_status'])?></div>
          </div>
          <div class="text-right shrink-0">
            <div class="font-semibold"><?=money($o['total'])?></div>
            <a href="<?=BASE?>/receipt.php?order=<?=rawurlencode($o['order_no'])?>" class="text-[11px] text-[#C978A1] underline">Bill</a>
          </div>
        </div>
        <?php endforeach ?>
      </div>
      <div class="flex items-center justify-between text-xs pt-2 border-t border-line">
        <span class="text-mute">Table total: <b><?=money($billTotal)?></b></span>
        <?php if($unpaidTotal>0): ?><span class="text-amber-800 font-semibold">Unpaid: <?=money($unpaidTotal)?></span><?php else: ?><span class="text-green-700 font-semibold">All paid ✓</span><?php endif ?>
      </div>
      <?php endif ?>
    </div>

    <div class="mt-3 pt-2.5 border-t border-line/70 flex flex-wrap gap-1.5">
      <a href="<?=$posUrl?>" class="<?=BTN?> !px-3 !py-1.5 text-xs flex-1 text-center"><?=$occupied?'+ Add items':'Take order'?></a>
      <?php if($occupied && $unpaidTotal>0): ?>
      <form method="post" class="flex-1"><?=csrf()?><input type="hidden" name="table_no" value="<?=e($tn)?>"><button name="act" value="pay_table" class="w-full rounded-full border border-green-300 bg-green-50 px-3 py-1.5 text-xs font-semibold text-green-800 hover:bg-green-100">Mark paid</button></form>
      <?php endif ?>
      <?php if($occupied): ?>
      <form method="post" class="w-full" onsubmit="return confirm('Complete all active orders and clear <?=e($tn)?>?')"><?=csrf()?><input type="hidden" name="table_no" value="<?=e($tn)?>"><button name="act" value="clear_table" class="w-full rounded-full border border-line bg-white px-3 py-1.5 text-xs font-medium text-mute hover:bg-soft hover:text-ink">Serve & Clear Table</button></form>
      <?php endif ?>
    </div>
  </div>
  <?php endforeach ?>
</div>
<?php foot();
