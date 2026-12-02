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
  if($type==='percent') $value=min(100,$value);
  $minSub=max(0,(float)($_POST['min_subtotal']??0));
  $exp=trim((string)($_POST['expires_at']??''));
  $expires=preg_match('/^\d{4}-\d{2}-\d{2}$/',$exp)?$exp:null;
  $active=isset($_POST['active'])?1:0;

  if(!$code || !$label || $value<=0){
    flash('Enter a promo code, description, and discount value greater than 0.','err');
    go('admin/promos.php'.($id?'?edit='.$id:''));
  }
  try{
    if($id){
      $d->prepare('UPDATE promos SET code=?,label=?,type=?,value=?,min_subtotal=?,active=?,expires_at=? WHERE id=?')
        ->execute([$code,$label,$type,$value,$minSub,$active,$expires,$id]);
    } else {
      $d->prepare('INSERT INTO promos(code,label,type,value,min_subtotal,active,expires_at) VALUES(?,?,?,?,?,?,?)')
        ->execute([$code,$label,$type,$value,$minSub,$active,$expires]);
    }
    log_act(($id?'promo updated: ':'promo created: ').$code);
    flash('Promo saved.');
  }catch(PDOException $x){
    flash('That promo code already exists.','err');
  }
  go('admin/promos.php');
}

$promos=$d->query('SELECT * FROM promos ORDER BY active DESC, id DESC')->fetchAll();
$ed=['id'=>0,'code'=>'','label'=>'','type'=>'percent','value'=>'10','min_subtotal'=>'0','active'=>1,'expires_at'=>''];
if(isset($_GET['edit'])) foreach($promos as $pr) if($pr['id']==(int)$_GET['edit']) $ed=$pr;

head('Promos'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
  <div><p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Discounts & vouchers</p><h1 class="text-2xl font-semibold mt-1">Promo codes</h1></div>
  <?php if($ed['id']): ?><a href="promos.php" class="text-sm text-[#C978A1] hover:underline">+ Add promo</a><?php endif ?>
</div>

<form method="post" class="<?=card('p-4 mb-5 grid gap-3 sm:grid-cols-3')?>">
  <?=csrf()?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?=$ed['id']?>">
  <label class="text-sm">Code<input class="<?=INP?> mt-1 uppercase" name="code" value="<?=e($ed['code'])?>" placeholder="e.g. WELCOME10" required></label>
  <label class="text-sm sm:col-span-2">Description<input class="<?=INP?> mt-1" name="label" value="<?=e($ed['label'])?>" placeholder="10% off your order" required></label>
  <label class="text-sm">Discount type<select class="<?=INP?> mt-1" name="type"><option value="percent" <?=$ed['type']==='percent'?'selected':''?>>Percentage (%)</option><option value="fixed" <?=$ed['type']==='fixed'?'selected':''?>>Fixed amount (<?=e(currency_symbol())?>)</option></select></label>
  <label class="text-sm">Value<input class="<?=INP?> mt-1" type="number" step="0.01" min="0.01" name="value" value="<?=e($ed['value'])?>" required></label>
  <label class="text-sm">Min subtotal<input class="<?=INP?> mt-1" type="number" step="0.01" min="0" name="min_subtotal" value="<?=e($ed['min_subtotal'])?>"></label>
  <label class="text-sm">Expires <span class="text-mute">(optional)</span><input class="<?=INP?> mt-1" type="date" name="expires_at" value="<?=e($ed['expires_at']??'')?>"></label>
  <div class="sm:col-span-2 flex items-center gap-4 text-sm pt-5">
    <label><input type="checkbox" name="active" <?=$ed['active']?'checked':''?>> Active</label>
    <button class="<?=BTN?> ml-auto"><?=$ed['id']?'Update':'Add'?> promo</button>
  </div>
</form>

<div class="<?=card('overflow-x-auto')?>">
  <table class="w-full min-w-[44rem] text-sm">
    <thead><tr class="text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Code</th><th>Discount</th><th>Min order</th><th>Expires</th><th>Status</th><th class="p-3 text-right">Actions</th></tr></thead>
    <tbody>
      <?php foreach($promos as $pr): ?>
      <tr class="border-t border-line">
        <td class="p-3"><b><?=e($pr['code'])?></b><div class="text-xs text-mute"><?=e($pr['label'])?></div></td>
        <td><?=$pr['type']==='percent' ? rtrim(rtrim((string)$pr['value'],'0'),'.').'%' : money($pr['value'])?></td>
        <td><?=money($pr['min_subtotal'])?></td>
        <td><?=$pr['expires_at'] ? e($pr['expires_at']) : 'Never'?></td>
        <td><span class="rounded-full px-2 py-0.5 text-xs <?=$pr['active']?'bg-soft':'bg-red-100 text-red-700'?>"><?=$pr['active']?'Active':'Inactive'?></span></td>
        <td class="p-3 text-right whitespace-nowrap"><a class="mr-3 underline" href="?edit=<?=$pr['id']?>">Edit</a><form method="post" class="inline" onsubmit="return confirm('Delete this promo?')"><?=csrf()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$pr['id']?>"><button class="text-red-700 underline">Delete</button></form></td>
      </tr>
      <?php endforeach ?>
      <?php if(!$promos): ?><tr><td class="p-8 text-center text-mute" colspan="6">No promo codes yet.</td></tr><?php endif ?>
    </tbody>
  </table>
</div>
<?php foot();
