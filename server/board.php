<?php require '../includes/layout.php'; require_role(['server','admin']);
$pdo=db();
$me=user();
if (time() - (int)($_SESSION['last_expiry_run'] ?? 0) >= 60) {
  $_SESSION['last_expiry_run'] = time();
  expire_abandoned_online_orders($pdo, 30);
}

// Lightweight JSON polling endpoint for smart refresh & new-order chime
if(isset($_GET['poll'])){
  $rows=$pdo->query("SELECT id,status,payment_status FROM orders WHERE status<>'cancelled' AND (status<>'completed' OR DATE(created_at)=CURDATE()) ORDER BY id")->fetchAll();
  $pendingIds=[];
  foreach($rows as $r) if($r['status']==='pending') $pendingIds[]=(int)$r['id'];
  header('Content-Type: application/json');
  echo json_encode([
    'hash'=>md5(json_encode($rows)),
    'pendingCount'=>count($pendingIds),
    'maxPendingId'=>$pendingIds ? max($pendingIds) : 0,
  ]);
  exit;
}

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $id=(int)($_POST['id']??0);
  $a=(string)($_POST['act']??'');
  $allowedNext=[
    'confirm'=>['from'=>'pending','to'=>'confirmed'],
    'prepare'=>['from'=>'confirmed','to'=>'preparing'],
    'ready'=>['from'=>'preparing','to'=>'ready'],
    'dispatch'=>['from'=>'ready','to'=>'out_for_delivery'],
    'deliver'=>['from'=>'out_for_delivery','to'=>'completed'],
    'complete'=>['from'=>'ready','to'=>'completed'],
    'back_prepare'=>['from'=>'ready','to'=>'preparing'],
  ];

  $pdo->beginTransaction();
  try{
    $sel=$pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');
    $sel->execute([$id]);
    $ord=$sel->fetch();
    if(!$ord){
      $pdo->rollBack();
      flash('Order not found.','err');
      go('server/board.php');
    }

    if($a==='mark_paid'){
      if($ord['status']==='cancelled'){
        $pdo->rollBack();
        flash('Cannot mark a cancelled order as paid.','err');
      } elseif(record_order_paid($pdo,$id,$_POST['payment_ref']??null)){
        $ctRaw=trim((string)($_POST['cash_tendered']??''));
        if($ctRaw!==''){
          $ct=max(0.0,(float)$ctRaw);
          $cd=$ct>=(float)$ord['total'] ? round($ct-(float)$ord['total'],2) : null;
          $pdo->prepare('UPDATE orders SET cash_tendered=?, change_due=? WHERE id=?')->execute([$ct,$cd,$id]);
        }
        $pdo->commit();
        log_act("order {$ord['order_no']}: marked paid by {$me['name']}");
        $chgMsg=(isset($cd) && $cd!==null) ? ' Change due: '.money($cd) : '';
        flash("Order {$ord['order_no']} marked as paid.$chgMsg");
      } else {
        $pdo->rollBack();
        flash("Order {$ord['order_no']} is already paid.");
      }
      go('server/board.php');
    }

    if($a==='reject' || $a==='cancel_active'){
      if(!in_array($ord['status'],['pending','confirmed','preparing'],true)){
        $pdo->rollBack();
        flash('Only pending, confirmed, or preparing orders can be cancelled from the board.','err');
        go('server/board.php');
      }
      $r=trim((string)($_POST['reason']??'')) ?: ($a==='reject' ? 'Unavailable' : 'Cancelled by staff');
      $pdo->prepare("UPDATE orders SET status='cancelled', reject_reason=?, server_id=? WHERE id=?")
        ->execute([substr($r,0,200),$me['id'],$id]);
      restore_order_stock($pdo,$id);
      $pdo->commit();
      log_act("order {$ord['order_no']}: cancelled ($r)");
      flash("Order {$ord['order_no']} cancelled & stock restored.");
      go('server/board.php');
    }

    if(isset($allowedNext[$a])){
      $rule=$allowedNext[$a];
      if($ord['status']!==$rule['from']){
        $pdo->rollBack();
        flash("Order {$ord['order_no']} was already updated.");
        go('server/board.php');
      }
      if($a==='dispatch'){
        $rider=substr(trim((string)($_POST['rider_name']??'')),0,80);
        $pdo->prepare('UPDATE orders SET status=?, rider_name=?, server_id=? WHERE id=?')->execute([$rule['to'],$rider?:null,$me['id'],$id]);
      } else {
        $pdo->prepare('UPDATE orders SET status=?, server_id=? WHERE id=?')->execute([$rule['to'],$me['id'],$id]);
      }
      if($a==='complete' || $a==='deliver'){
        record_order_paid($pdo,$id);
      }
      $pdo->commit();
      log_act("order {$ord['order_no']}: $a");
      go('server/board.php');
    }

    $pdo->rollBack();
  }catch(PDOException $x){
    $pdo->rollBack();
    flash('Could not update order. Please try again.','err');
  }
  go('server/board.php');
}

$filterType=(string)($_GET['type']??'');
$filterPay=(string)($_GET['pay']??'');
$filterStation=(string)($_GET['station']??'');
$search=trim((string)($_GET['q']??''));

$cols=['pending'=>'New','confirmed'=>'Confirmed','preparing'=>'Preparing','ready'=>'Ready','out_for_delivery'=>'Out for Delivery','completed'=>'Completed'];
$btn=['pending'=>['confirm','Accept'],'confirmed'=>['prepare','Start preparing'],'preparing'=>['ready','Mark ready'],'ready'=>['complete','Serve & Complete'],'out_for_delivery'=>['deliver','Delivered & Complete']];

$allOs=$pdo->query("SELECT o.*,u.name cust FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.status<>'cancelled' AND (o.status<>'completed' OR DATE(o.created_at)=CURDATE()) ORDER BY o.id")->fetchAll();
$it=$pdo->prepare('SELECT oi.*, COALESCE(p.has_options,0) is_drink FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?');
$itemsByOrder=[];
foreach($allOs as $o){
  $it->execute([$o['id']]);
  $itemsByOrder[$o['id']]=$it->fetchAll();
}

// Shift quick stats
$activeQueue=0; $readyCount=0; $completedToday=0; $unpaidActive=0; $myHandled=0;
foreach($allOs as $o){
  if($o['status']==='completed') $completedToday++;
  else {
    $activeQueue++;
    if($o['status']==='ready') $readyCount++;
    if($o['payment_status']==='unpaid') $unpaidActive++;
  }
  if((int)$o['server_id']===(int)$me['id'] && date('Y-m-d',strtotime($o['created_at']))===date('Y-m-d')) $myHandled++;
}

// Apply display filters (including Barista Drinks vs Kitchen Food station filter)
$os=array_values(array_filter($allOs,function($o)use($filterType,$filterPay,$filterStation,$search,$itemsByOrder){
  if($filterType && $o['order_type']!==$filterType) return false;
  if($filterPay && $o['payment_status']!==$filterPay) return false;
  if($filterStation==='barista' || $filterStation==='kitchen'){
    $wantDrink=$filterStation==='barista' ? 1 : 0;
    $hasMatch=false;
    foreach($itemsByOrder[$o['id']]??[] as $xi){ if((int)$xi['is_drink']===$wantDrink){ $hasMatch=true; break; } }
    if(!$hasMatch) return false;
  }
  if($search!==''){
    $hay=strtolower($o['order_no'].' '.order_display_name($o).' '.($o['table_no']??'').' '.($o['notes']??''));
    if(strpos($hay,strtolower($search))===false) return false;
  }
  return true;
}));

$cnt=array_count_values(array_column($os,'status'));

$initialRows=array_map(fn($o)=>['id'=>$o['id'],'status'=>$o['status'],'payment_status'=>$o['payment_status']],$allOs);
$initialHash=md5(json_encode($initialRows));
$pendingIds=[];
foreach($allOs as $o) if($o['status']==='pending') $pendingIds[]=(int)$o['id'];
$initialMaxPending=$pendingIds ? max($pendingIds) : 0;

head('Order Board'); ?>
<div class="flex flex-wrap justify-between items-center gap-3 mb-4">
  <div>
    <div class="flex items-center gap-2.5">
      <h1 class="font-display text-2xl sm:text-3xl font-semibold">Order board</h1>
      <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 border border-green-200 px-2.5 py-0.5 text-xs font-medium text-green-800"><span class="live-dot"></span> Live</span>
    </div>
    <span class="text-xs text-mute">Smart polling every 12s · won’t interrupt typing</span>
  </div>
  <div class="flex flex-wrap items-center gap-2">
    <a href="<?=BASE?>/admin/pos.php" class="<?=BTN?> !px-3.5 !py-1.5 text-xs"><?=icon('plus','w-3.5 h-3.5')?> Walk-in Order</a>
    <a href="tables.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-medium hover:bg-soft"><?=icon('utensils','w-3.5 h-3.5 text-[#C978A1]')?> Tables</a>
    <a href="stock.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-medium hover:bg-soft"><?=icon('package','w-3.5 h-3.5 text-[#C978A1]')?> Quick Stock</a>
    <a href="pickup.php" target="_blank" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-medium hover:bg-soft"><?=icon('tv','w-3.5 h-3.5 text-[#C978A1]')?> Now Serving</a>
    <a href="logs.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-medium hover:bg-soft"><?=icon('scroll-text','w-3.5 h-3.5 text-[#C978A1]')?> Logs</a>
    <button type="button" id="sound-toggle" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-medium hover:bg-soft">Sound: On</button>
    <button type="button" onclick="window.location.reload()" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-medium hover:bg-soft"><?=icon('refresh-cw','w-3.5 h-3.5 text-[#C978A1]')?> Refresh</button>
  </div>
</div>

<!-- Shift Live Summary Strip -->
<div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 mb-4">
  <div class="<?=card('p-3 border-t-4 border-t-brand/80')?>"><div class="text-[11px] text-mute">Active queue</div><b class="text-xl"><?=$activeQueue?></b></div>
  <div class="<?=card('p-3 border-t-4 border-t-green-400')?>"><div class="text-[11px] text-mute">Ready to serve</div><b class="text-xl text-green-700"><?=$readyCount?></b></div>
  <div class="<?=card('p-3 border-t-4 border-t-amber-400')?>"><div class="text-[11px] text-mute">Unpaid active</div><b class="text-xl text-amber-700"><?=$unpaidActive?></b></div>
  <div class="<?=card('p-3 border-t-4 border-t-brand/50')?>"><div class="text-[11px] text-mute">Completed today</div><b class="text-xl"><?=$completedToday?></b></div>
  <div class="<?=card('p-3 border-t-4 border-t-[#C978A1]')?>"><div class="text-[11px] text-mute">Handled by you</div><div class="flex items-baseline justify-between"><b class="text-xl text-[#C978A1]"><?=$myHandled?></b><a href="shift.php" class="text-[11px] underline text-mute hover:text-ink">Shift →</a></div></div>
</div>

<!-- Board Filter Bar -->
<form method="get" class="<?=card('p-3 mb-4 flex flex-wrap items-center gap-2 text-xs')?>">
  <input data-clearable class="<?=INP?> !py-1.5 !px-3 text-xs sm:max-w-xs" name="q" value="<?=e($search)?>" placeholder="Search order #, nickname, table…">
  <select name="type" class="<?=INP?> !py-1.5 !px-3 text-xs w-auto">
    <option value="">All types</option>
    <option value="dine-in" <?=$filterType==='dine-in'?'selected':''?>>Dine-in</option>
    <option value="takeaway" <?=$filterType==='takeaway'?'selected':''?>>Takeaway</option>
    <option value="delivery" <?=$filterType==='delivery'?'selected':''?>>Delivery</option>
  </select>
  <select name="pay" class="<?=INP?> !py-1.5 !px-3 text-xs w-auto">
    <option value="">All payments</option>
    <option value="unpaid" <?=$filterPay==='unpaid'?'selected':''?>>Unpaid only</option>
    <option value="paid" <?=$filterPay==='paid'?'selected':''?>>Paid only</option>
  </select>
  <select name="station" class="<?=INP?> !py-1.5 !px-3 text-xs w-auto">
    <option value="">All stations</option>
    <option value="barista" <?=$filterStation==='barista'?'selected':''?>>Barista (Drinks)</option>
    <option value="kitchen" <?=$filterStation==='kitchen'?'selected':''?>>Kitchen (Food)</option>
  </select>
  <button class="<?=BTN?> !py-1.5 !px-4 text-xs">Filter</button>
  <?php if($search||$filterType||$filterPay||$filterStation): ?><a href="board.php" class="text-mute underline ml-1">Reset</a><?php endif ?>
</form>

<div id="update-banner" class="flash-banner hidden mb-4 flex items-center justify-between gap-3 rounded-2xl bg-brand/30 border border-brand px-4 py-3 text-sm">
  <span><b>New order activity detected.</b> Finish typing or refresh to see the latest board.</span>
  <button type="button" onclick="window.location.reload()" class="<?=BTN?> !py-1.5 !px-4 text-xs">Refresh now</button>
</div>

<div class="flex lg:grid lg:grid-cols-6 gap-3 overflow-x-auto pb-3">
<?php foreach($cols as $st=>$label): ?>
  <section class="min-w-[17rem] lg:min-w-0 flex-1">
    <h2 class="font-semibold mb-2.5 flex items-center justify-between"><span><?=$label?></span><span class="text-xs bg-soft text-[#C978A1] font-semibold rounded-full px-2.5 py-0.5"><?=$cnt[$st]??0?></span></h2>
    <?php foreach($os as $o) if($o['status']===$st):
      $orderItems=$itemsByOrder[$o['id']]??[];
      $cleanNotes=order_clean_notes($o);
      $minsAgo=max(0,(int)floor((time()-strtotime($o['created_at']))/60));
      $timeClass=$st==='completed' ? 'text-mute' : ($minsAgo>=20 ? 'bg-red-100 text-red-700 px-1.5 py-0.5 rounded-full font-semibold' : ($minsAgo>=10 ? 'bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded-full font-semibold' : 'text-mute'));
    ?>
    <div data-reveal class="<?=card('cafe-card-hover p-3.5 mb-3 '.($st==='pending'?'pending-glow ring-2 ring-brand':($st==='ready'?'ring-2 ring-green-300':'')))?>">
      <div class="flex justify-between items-center gap-2">
        <b><?=e($o['order_no'])?></b>
        <span class="text-[11px] <?=$timeClass?>"><?=$st==='completed' ? date('g:i A',strtotime($o['created_at'])) : ($minsAgo<1?'Just now':$minsAgo.'m ago')?></span>
      </div>
      <div class="flex items-center justify-between gap-2 text-sm mt-0.5">
        <span class="truncate font-medium"><?=e(order_display_name($o))?> · <span class="text-xs font-normal text-mute"><?=e($o['order_type'])?><?php if(!empty($o['table_no'])): ?> (<?=e($o['table_no'])?>)<?php endif ?></span></span>
        <a href="<?=BASE?>/receipt.php?order=<?=rawurlencode($o['order_no'])?>" class="text-xs font-semibold text-[#C978A1] hover:underline shrink-0">Receipt</a>
      </div>
      <?php if(!empty($o['pickup_time'])): ?><div class="mt-1 inline-flex items-center gap-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 px-2 py-0.5 text-[10px] font-semibold"><?=icon('clock','w-3 h-3')?> <?=e($o['pickup_time'])?></div><?php endif ?>
      <?php if(!empty($o['delivery_address'])): ?><p class="text-[11px] bg-sky-50 border border-sky-200 text-sky-900 rounded-xl p-2 mt-1.5 flex items-start gap-1.5"><?=icon('bike','w-3.5 h-3.5 mt-0.5')?><span><?=e($o['delivery_address'])?><?php if(!empty($o['rider_name'])): ?><br><b>Rider:</b> <?=e($o['rider_name'])?><?php endif ?></span></p><?php endif ?>
      <ul class="text-sm my-2 space-y-1">
        <?php foreach($orderItems as $x):
          $dim=($filterStation==='barista' && !(int)$x['is_drink']) || ($filterStation==='kitchen' && (int)$x['is_drink']);
        ?>
        <li class="<?=$dim?'opacity-40':''?>">
          <span><?=$x['qty']?> × <?=e($x['product_name'])?></span>
          <?php if(!empty($x['options_text'])): ?><div class="text-xs text-[#C978A1] pl-3"><?=e($x['options_text'])?></div><?php endif ?>
        </li>
        <?php endforeach ?>
      </ul>
      <?php if($cleanNotes!==''): ?><p class="text-xs bg-soft rounded-xl p-2 mb-2 flex items-start gap-1.5"><?=icon('sticky-note','w-3.5 h-3.5 text-[#C978A1] mt-0.5')?><span><?=e($cleanNotes)?></span></p><?php endif ?>
      <div class="text-xs text-mute mb-2 flex items-center justify-between gap-2">
        <span><b><?=money($o['total'])?></b> · <?=e($o['payment_method'])?></span>
        <span class="rounded-full px-2 py-0.5 font-medium <?=$o['payment_status']==='paid'?'bg-green-100 text-green-800':'bg-amber-100 text-amber-800'?>"><?=ucfirst(e($o['payment_status']))?></span>
      </div>
      <?php if(!empty($o['payment_ref'])): ?><div class="text-[11px] text-mute mb-2 truncate">Ref: <?=e($o['payment_ref'])?></div><?php endif ?>

      <?php if($o['payment_status']==='unpaid' && $st!=='completed'): ?>
      <form method="post" class="mb-2 space-y-1.5">
        <?=csrf()?>
        <input type="hidden" name="id" value="<?=$o['id']?>">
        <?php if(strtolower((string)$o['payment_method'])==='cash'): ?>
        <input name="cash_tendered" type="number" step="0.01" min="0" class="<?=INP?> !py-1.5 !px-2.5 text-xs" placeholder="Cash received (optional)">
        <?php elseif(empty($o['payment_ref'])): ?>
        <input name="payment_ref" class="<?=INP?> !py-1.5 !px-2.5 text-xs" placeholder="GCash/Card Ref # (optional)">
        <?php endif ?>
        <button name="act" value="mark_paid" class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl border border-green-300 bg-green-50 px-3 py-1.5 text-xs font-semibold text-green-800 hover:bg-green-100 transition"><?=icon('check','w-3.5 h-3.5')?> Mark paid</button>
      </form>
      <?php endif ?>

      <?php if(isset($btn[$st])): ?>
      <form method="post" class="space-y-2">
        <?=csrf()?>
        <input type="hidden" name="id" value="<?=$o['id']?>">
        <?php if($st==='ready' && $o['order_type']==='delivery'): ?>
        <input class="<?=INP?> !py-1.5 !px-2.5 text-xs" name="rider_name" placeholder="Rider name (optional)">
        <button name="act" value="dispatch" class="<?=BTN?> w-full !py-2.5 text-sm"><?=icon('bike','w-4 h-4')?> Dispatch Delivery</button>
        <?php else: ?>
        <button name="act" value="<?=$btn[$st][0]?>" class="<?=BTN?> w-full !py-2.5 text-sm"><?=$btn[$st][1]?></button>
        <?php endif ?>
        <?php if($st==='ready'): ?>
        <button name="act" value="back_prepare" class="w-full text-[11px] text-mute hover:text-ink underline">← Move back to preparing</button>
        <?php endif ?>
        <?php if($st==='pending'): ?>
        <input class="<?=INP?> !py-1.5 !px-2.5 text-xs" name="reason" placeholder="Reject reason (optional)">
        <button name="act" value="reject" class="w-full text-xs text-red-700 underline">Reject order</button>
        <?php elseif(in_array($st,['confirmed','preparing'],true)): ?>
        <button name="act" value="cancel_active" onclick="return confirm('Cancel this active order and restore stock?')" class="w-full text-[11px] text-red-700/80 hover:text-red-700 underline">Cancel order</button>
        <?php endif ?>
      </form>
      <?php endif ?>
    </div>
    <?php endif ?>
  </section>
<?php endforeach ?>
</div>

<script>
(function(){
  var currentHash=<?=json_encode($initialHash)?>;
  var maxPending=<?=json_encode($initialMaxPending)?>;
  var banner=document.getElementById('update-banner');
  var soundBtn=document.getElementById('sound-toggle');
  var soundOn=localStorage.getItem('galleta_sound')!=='off';

  function renderSoundBtn(){
    soundBtn.innerHTML=(soundOn ? '<i data-lucide="bell" class="w-3.5 h-3.5 text-[#C978A1]"></i> Sound: On' : '<i data-lucide="bell-off" class="w-3.5 h-3.5 text-mute"></i> Sound: Muted');
    if(window.refreshCafeIcons) window.refreshCafeIcons();
  }
  renderSoundBtn();

  function playChime(){
    if(!soundOn) return;
    try{
      var ctx=new (window.AudioContext||window.webkitAudioContext)();
      [587.33, 880].forEach(function(freq, idx){
        var osc=ctx.createOscillator(), gain=ctx.createGain();
        osc.type='sine'; osc.frequency.value=freq;
        gain.gain.setValueAtTime(0.001, ctx.currentTime + idx*0.14);
        gain.gain.exponentialRampToValueAtTime(0.18, ctx.currentTime + idx*0.14 + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + idx*0.14 + 0.35);
        osc.connect(gain); gain.connect(ctx.destination);
        osc.start(ctx.currentTime + idx*0.14);
        osc.stop(ctx.currentTime + idx*0.14 + 0.38);
      });
    }catch(e){}
  }

  soundBtn.addEventListener('click',function(){
    soundOn=!soundOn;
    localStorage.setItem('galleta_sound', soundOn?'on':'off');
    renderSoundBtn();
    if(soundOn) playChime();
  });

  setInterval(function(){
    fetch('board.php?poll=1', {cache:'no-store'})
      .then(function(r){ return r.ok ? r.json() : null; })
      .then(function(data){
        if(!data) return;
        if(data.maxPendingId > maxPending){
          maxPending=data.maxPendingId;
          playChime();
        }
        if(data.hash !== currentHash){
          var active=document.activeElement;
          var isTyping=active && (active.tagName==='INPUT'||active.tagName==='TEXTAREA'||active.tagName==='SELECT');
          if(isTyping){
            banner.classList.remove('hidden');
          } else {
            window.location.reload();
          }
        }
      })
      .catch(function(){});
  }, 12000);
})();
</script>
<?php foot();
