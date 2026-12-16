<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $action=$_POST['action']??'save';
  $id=(int)($_POST['id']??0);
  if($action==='delete'){
    $d->prepare('DELETE FROM promos WHERE id=?')->execute([$id]);
    log_act("promo $id deleted");
    flash('Promo deleted.');
    go('admin/promos.php');
  }
  $code=strtoupper(preg_replace('/[^A-Za-z0-9_-]/','',trim((string)($_POST['code']??''))));
  $label=trim((string)($_POST['label']??''));
  $type=in_array($_POST['type']??'',['percent','fixed'],true)?$_POST['type']:'percent';
  $value=max(0,(float)($_POST['value']??0));
  if($type==='percent' && $value>20){
    flash('Percentage promos are capped at 20% max (10% max for orders under '.money(200).').','err');
    go('admin/promos.php'.($id?'?edit='.$id:''));
  }
  $minSub=max(0,(float)($_POST['min_subtotal']??0));
  $exp=trim((string)($_POST['expires_at']??''));
  $expires=preg_match('/^\d{4}-\d{2}-\d{2}$/',$exp)?$exp:null;
  $active=isset($_POST['active'])?1:0;
  $customerId=(int)($_POST['customer_id']??0);
  $customerId=$customerId>0 ? $customerId : null;
  $maxUsesRaw=trim((string)($_POST['max_uses']??''));
  $maxUses=$maxUsesRaw!=='' ? max(1,(int)$maxUsesRaw) : null;

  if(!$code || !$label || $value<=0){
    flash('Enter a promo code, description, and discount value greater than 0.','err');
    go('admin/promos.php'.($id?'?edit='.$id:''));
  }
  try{
    if($id){
      $d->prepare('UPDATE promos SET code=?,label=?,type=?,value=?,min_subtotal=?,active=?,customer_id=?,max_uses=?,expires_at=? WHERE id=?')
        ->execute([$code,$label,$type,$value,$minSub,$active,$customerId,$maxUses,$expires,$id]);
    } else {
      $d->prepare('INSERT INTO promos(code,label,type,value,min_subtotal,active,customer_id,max_uses,expires_at) VALUES(?,?,?,?,?,?,?,?,?)')
        ->execute([$code,$label,$type,$value,$minSub,$active,$customerId,$maxUses,$expires]);
    }
    $targetNote=$customerId ? " (customer #$customerId)" : ' (public)';
    log_act(($id?'promo updated: ':'promo created: ').$code.$targetNote);
    flash($customerId ? "Personal coupon $code saved for customer!" : 'Promo saved.');
  }catch(PDOException $x){
    flash('That promo code already exists.','err');
  }
  go('admin/promos.php');
}

$customers=$d->query("SELECT id,name,email FROM users WHERE role='customer' AND active=1 ORDER BY name")->fetchAll();
$promos=$d->query('SELECT p.*, u.name customer_name, u.email customer_email FROM promos p LEFT JOIN users u ON u.id=p.customer_id ORDER BY p.active DESC, p.id DESC')->fetchAll();

$prefillCust=(int)($_GET['customer_id']??0);
$ed=['id'=>0,'code'=>'','label'=>'','type'=>'percent','value'=>'10','min_subtotal'=>'0','active'=>1,'customer_id'=>$prefillCust?:null,'max_uses'=>$prefillCust?1:null,'expires_at'=>''];
if($prefillCust){
  foreach($customers as $cu){
    if((int)$cu['id']===$prefillCust){
      $first=strtoupper(preg_replace('/[^A-Za-z0-9]/','',explode(' ',$cu['name'])[0]??'VIP'));
      $ed['code']='GIFT-'.substr($first,0,6).'-'.random_int(100,999);
      $ed['label']='Special reward for '.$cu['name'];
      break;
    }
  }
}
if(isset($_GET['edit'])) foreach($promos as $pr) if($pr['id']==(int)$_GET['edit']) $ed=$pr;

head('Promos'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="eyebrow">Discounts &amp; Vouchers</p>
    <h1 class="editorial-display text-3xl text-ink mt-1">Promo Codes &amp; Personal Coupons</h1>
    <p class="text-xs text-mute mt-1">Create public store promos or assign private vouchers directly to a specific customer.</p>
  </div>
  <?php if($ed['id'] || $prefillCust): ?><a href="promos.php" class="text-sm font-semibold text-[#C978A1] hover:underline">+ New public promo</a><?php endif ?>
</div>

<form method="post" class="<?=card('p-5 mb-6 grid gap-3.5 sm:grid-cols-3')?>">
  <?=csrf()?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?=$ed['id']?>">
  <label class="text-sm">Code
    <input class="<?=INP?> mt-1 uppercase" name="code" value="<?=e($ed['code'])?>" placeholder="e.g. WELCOME10" required>
  </label>
  <label class="text-sm sm:col-span-2">Description
    <input class="<?=INP?> mt-1" name="label" value="<?=e($ed['label'])?>" placeholder="10% off your order" required>
  </label>
  <label class="text-sm">Assigned to customer
    <select class="<?=INP?> mt-1" name="customer_id">
      <option value="">All customers (Public)</option>
      <?php foreach($customers as $cu): ?>
      <option value="<?=$cu['id']?>" <?=(int)($ed['customer_id']??0)===(int)$cu['id']?'selected':''?>><?=e($cu['name'])?> (<?=e($cu['email'])?>)</option>
      <?php endforeach ?>
    </select>
  </label>
  <label class="text-sm">Discount type
    <select class="<?=INP?> mt-1" name="type">
      <option value="percent" <?=$ed['type']==='percent'?'selected':''?>>Percentage (%)</option>
      <option value="fixed" <?=$ed['type']==='fixed'?'selected':''?>>Fixed amount (<?=e(currency_symbol())?>)</option>
    </select>
  </label>
  <label class="text-sm">Value <span class="text-mute">(max 20% for %)</span>
    <input class="<?=INP?> mt-1" type="number" step="0.01" min="0.01" name="value" value="<?=e($ed['value'])?>" required>
  </label>
  <label class="text-sm">Min subtotal
    <input class="<?=INP?> mt-1" type="number" step="0.01" min="0" name="min_subtotal" value="<?=e($ed['min_subtotal'])?>">
  </label>
  <label class="text-sm">Usage limit <span class="text-mute">(blank = unlimited)</span>
    <input class="<?=INP?> mt-1" type="number" min="1" name="max_uses" value="<?=e($ed['max_uses']??'')?>" placeholder="e.g. 1 for one-time">
  </label>
  <label class="text-sm">Expires <span class="text-mute">(optional)</span>
    <input class="<?=INP?> mt-1" type="date" name="expires_at" value="<?=e($ed['expires_at']??'')?>">
  </label>
  <div class="sm:col-span-3 flex items-center gap-4 text-sm pt-2 border-t border-line/70">
    <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" name="active" <?=$ed['active']?'checked':''?>> Active</label>
    <button class="<?=BTN?> ml-auto"><?=icon('ticket-percent','w-4 h-4')?> <?=$ed['id']?'Update':'Save'?> promo</button>
  </div>
</form>

<div class="<?=card('overflow-x-auto')?>">
  <table class="w-full min-w-[52rem] text-sm">
    <thead><tr class="text-left text-xs uppercase tracking-wide text-mute bg-light/70"><th class="p-3.5">Code</th><th>Recipient</th><th>Discount</th><th>Min order</th><th>Uses</th><th>Expires</th><th>Status</th><th class="p-3.5 text-right">Actions</th></tr></thead>
    <tbody>
      <?php foreach($promos as $pr):
        $used=(int)($pr['uses_count']??0);
        $maxU=$pr['max_uses']!==null ? (int)$pr['max_uses'] : null;
        $exhausted=$maxU!==null && $used>=$maxU;
      ?>
      <tr class="border-t border-line hover:bg-soft/25 transition-colors">
        <td class="p-3.5"><b><?=e($pr['code'])?></b><div class="text-xs text-mute"><?=e($pr['label'])?></div></td>
        <td>
          <?php if(!empty($pr['customer_id'])): ?>
          <span class="inline-flex items-center gap-1 rounded-lg bg-soft border border-line px-2.5 py-0.5 text-xs font-semibold text-[#C978A1]"><?=icon('user','w-3 h-3')?> <?=e($pr['customer_name'] ?: 'Customer #'.$pr['customer_id'])?></span>
          <?php else: ?>
          <span class="text-xs text-mute">Public (All)</span>
          <?php endif ?>
        </td>
        <td class="font-semibold text-[#C978A1]"><?=$pr['type']==='percent' ? '-'.rtrim(rtrim((string)$pr['value'],'0'),'.').'%' : '-'.money($pr['value'])?></td>
        <td><?=money($pr['min_subtotal'])?></td>
        <td class="text-xs"><?=$used?><?=$maxU!==null?' / '.$maxU:' / ∞'?></td>
        <td class="text-xs"><?=$pr['expires_at'] ? e($pr['expires_at']) : 'Never'?></td>
        <td>
          <?php if($exhausted): ?>
          <span class="rounded-lg bg-stone-100 text-stone-700 px-2 py-0.5 text-xs font-medium">Redeemed</span>
          <?php else: ?>
          <span class="rounded-lg px-2 py-0.5 text-xs font-medium <?=$pr['active']?'bg-soft text-ink':'bg-red-100 text-red-700'?>"><?=$pr['active']?'Active':'Inactive'?></span>
          <?php endif ?>
        </td>
        <td class="p-3.5 text-right whitespace-nowrap"><a class="mr-3 text-xs font-semibold text-[#C978A1] hover:underline" href="?edit=<?=$pr['id']?>">Edit</a><form method="post" class="inline" onsubmit="return confirm('Delete this promo?')"><?=csrf()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$pr['id']?>"><button class="text-xs font-semibold text-red-700 hover:underline">Delete</button></form></td>
      </tr>
      <?php endforeach ?>
      <?php if(!$promos): ?><tr><td class="p-8 text-center text-mute" colspan="8">No promo codes yet.</td></tr><?php endif ?>
    </tbody>
  </table>
</div>
<?php foot();
