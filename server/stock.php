<?php require '../includes/layout.php'; require_role(['server','admin']);
$d=db();
$me=user();

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $pid=(int)($_POST['pid']??0);
  $act=(string)($_POST['act']??'');
  if($pid>0){
    if($act==='toggle'){
      $d->prepare('UPDATE products SET available=IF(available=1,0,1) WHERE id=?')->execute([$pid]);
      log_act("staff {$me['name']} toggled availability on product #$pid");
      flash('Item availability updated.');
    } elseif($act==='adj'){
      $delta=(int)($_POST['delta']??0);
      if($delta!==0){
        $d->prepare('UPDATE products SET stock_qty=GREATEST(0, COALESCE(stock_qty,0)+?), available=IF(GREATEST(0, COALESCE(stock_qty,0)+?)<=0,0,1) WHERE id=? AND stock_qty IS NOT NULL')
          ->execute([$delta,$delta,$pid]);
        log_act("staff {$me['name']} adjusted stock on product #$pid by $delta");
        flash('Stock count updated.');
      }
    }
  }
  $qs=http_build_query(array_filter(['q'=>$_POST['q']??'','cat'=>$_POST['cat']??'']));
  go('server/stock.php'.($qs?'?'.$qs:''));
}

$q=trim((string)($_GET['q']??''));
$cat=(int)($_GET['cat']??0);
$cats=$d->query('SELECT * FROM categories ORDER BY sort_order')->fetchAll();
$where=[]; $params=[];
if($q){ $where[]='p.name LIKE ?'; $params[]="%$q%"; }
if($cat>0){ $where[]='p.category_id=?'; $params[]=$cat; }
$stmt=$d->prepare('SELECT p.*,c.name cat FROM products p JOIN categories c ON c.id=p.category_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY p.available ASC, c.sort_order, p.name');
$stmt->execute($params);
$prods=$stmt->fetchAll();

head('Quick Stock'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Shift controls</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Quick stock & 86 list</h1>
    <p class="text-sm text-mute mt-1">Instantly mark sold-out items unavailable (86) or adjust stock counts during service.</p>
  </div>
  <a href="board.php" class="nav-action rounded-full border border-line bg-white px-4 py-2 text-sm hover:bg-soft">← Order Board</a>
</div>

<form method="get" class="<?=card('p-4 mb-4 flex flex-wrap gap-2 items-center')?>">
  <input class="<?=INP?> !py-2 text-sm sm:max-w-xs" name="q" value="<?=e($q)?>" placeholder="Search menu item…">
  <select name="cat" class="<?=INP?> !py-2 text-sm w-auto">
    <option value="0">All categories</option>
    <?php foreach($cats as $c): ?><option value="<?=$c['id']?>" <?=$cat==$c['id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach ?>
  </select>
  <button class="<?=BTN?> !py-2 text-sm">Filter</button>
</form>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
  <?php foreach($prods as $p):
    $sq=$p['stock_qty'];
    $isAvail=(bool)$p['available'] && ($sq===null || (int)$sq>0);
  ?>
  <div class="<?=card('p-3.5 flex items-center justify-between gap-3 '.(!$isAvail?'bg-red-50/60 border-red-200':''))?>">
    <div class="flex items-center gap-3 min-w-0">
      <div class="h-12 w-12 rounded-2xl overflow-hidden shrink-0 border border-line"><?=img($p,'h-full w-full object-cover '.(!$isAvail?'grayscale opacity-60':''))?></div>
      <div class="min-w-0">
        <div class="font-semibold text-sm truncate"><?=e($p['name'])?></div>
        <div class="text-xs text-mute"><?=e($p['cat'])?> · <?=money($p['price'])?></div>
        <?php if($sq!==null): ?>
        <div class="text-[11px] mt-0.5 <?=(int)$sq<=(int)$p['low_stock_threshold']?'text-amber-800 font-semibold':'text-mute'?>">Stock: <?=(int)$sq?> left</div>
        <?php endif ?>
      </div>
    </div>
    <div class="flex flex-col items-end gap-1.5 shrink-0">
      <form method="post">
        <?=csrf()?>
        <input type="hidden" name="pid" value="<?=$p['id']?>">
        <input type="hidden" name="act" value="toggle">
        <input type="hidden" name="q" value="<?=e($q)?>">
        <input type="hidden" name="cat" value="<?=$cat?>">
        <button class="rounded-full px-3 py-1 text-xs font-semibold transition <?=$isAvail?'bg-green-100 text-green-800 hover:bg-red-100 hover:text-red-800':'bg-red-600 text-white hover:bg-green-600'?>"><?=$isAvail?'Available':'86’d · Sold Out'?></button>
      </form>
      <?php if($sq!==null): ?>
      <div class="flex gap-1">
        <form method="post"><?=csrf()?><input type="hidden" name="pid" value="<?=$p['id']?>"><input type="hidden" name="act" value="adj"><input type="hidden" name="delta" value="-1"><input type="hidden" name="q" value="<?=e($q)?>"><input type="hidden" name="cat" value="<?=$cat?>"><button class="rounded-full border border-line bg-white px-2 py-0.5 text-[11px] hover:bg-soft">−1</button></form>
        <form method="post"><?=csrf()?><input type="hidden" name="pid" value="<?=$p['id']?>"><input type="hidden" name="act" value="adj"><input type="hidden" name="delta" value="5"><input type="hidden" name="q" value="<?=e($q)?>"><input type="hidden" name="cat" value="<?=$cat?>"><button class="rounded-full border border-line bg-white px-2 py-0.5 text-[11px] hover:bg-soft">+5</button></form>
      </div>
      <?php endif ?>
    </div>
  </div>
  <?php endforeach ?>
</div>
<?php foot();
