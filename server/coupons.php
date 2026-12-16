<?php require '../includes/layout.php'; require_role(['server','admin']); $d=db();

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=$_POST['act']??'issue';

  if($act==='revoke'){
    $pid=(int)($_POST['id']??0);
    $st=$d->prepare('SELECT code, customer_id FROM promos WHERE id=? AND customer_id IS NOT NULL LIMIT 1');
    $st->execute([$pid]);
    $row=$st->fetch();
    if($row){
      $d->prepare('UPDATE promos SET active=0 WHERE id=?')->execute([$pid]);
      log_act("revoked personal coupon {$row['code']} (customer #{$row['customer_id']})");
      flash("Coupon {$row['code']} has been deactivated.");
    }
    go('server/coupons.php');
  }

  $customerId=(int)($_POST['customer_id']??0);
  $type=in_array($_POST['type']??'',['percent','fixed'],true)?$_POST['type']:'percent';
  $value=max(0,(float)($_POST['value']??0));
  if($type==='percent' && $value>20){
    flash('Cashier-issued percentage coupons are capped at 20% max (10% max for orders under '.money(200).').','err');
    go('server/coupons.php');
  }
  if($type==='fixed' && $value>100){
    flash('Cashier-issued fixed coupons are capped at '.money(100).' max.','err');
    go('server/coupons.php');
  }
  $minSub=max(0,(float)($_POST['min_subtotal']??0));
  $maxUses=max(1, min(10, (int)($_POST['max_uses']??1)));
  $label=trim((string)($_POST['label']??''));
  $exp=trim((string)($_POST['expires_at']??''));
  $expires=preg_match('/^\d{4}-\d{2}-\d{2}$/',$exp)?$exp:null;
  $codeInput=strtoupper(preg_replace('/[^A-Za-z0-9_-]/','',trim((string)($_POST['code']??''))));

  $cStmt=$d->prepare("SELECT id,name,email FROM users WHERE id=? AND role='customer' AND active=1 LIMIT 1");
  $cStmt->execute([$customerId]);
  $cust=$cStmt->fetch();

  if(!$cust){
    flash('Please select a valid registered customer.','err');
    go('server/coupons.php');
  }
  if($value<=0){
    flash('Enter a discount value greater than 0.','err');
    go('server/coupons.php');
  }
  if($label===''){
    $valStr=$type==='percent' ? rtrim(rtrim((string)$value,'0'),'.').'% off' : money($value).' off';
    $label="Personal voucher ($valStr) for {$cust['name']}";
  }
  if($codeInput===''){
    $first=strtoupper(preg_replace('/[^A-Za-z0-9]/','',explode(' ',$cust['name'])[0]??'VIP'));
    $codeInput='GIFT-'.substr($first ?: 'VIP',0,6).'-'.random_int(100,999);
  }

  try{
    $d->prepare('INSERT INTO promos(code,label,type,value,min_subtotal,active,customer_id,max_uses,expires_at) VALUES(?,?,?,?,?,1,?,?,?)')
      ->execute([$codeInput,$label,$type,$value,$minSub,$customerId,$maxUses,$expires]);
    log_act("issued personal coupon $codeInput for {$cust['name']} (#$customerId)");
    flash("Coupon $codeInput issued to {$cust['name']}! It will appear immediately in their Menu Hub.");
  }catch(PDOException $x){
    flash('That coupon code already exists. Leave blank to auto-generate a unique code.','err');
  }
  go('server/coupons.php');
}

$customers=$d->query("SELECT id,name,email,loyalty_points FROM users WHERE role='customer' AND active=1 ORDER BY name")->fetchAll();
$issued=$d->query("SELECT p.*, u.name customer_name, u.email customer_email FROM promos p JOIN users u ON u.id=p.customer_id ORDER BY p.id DESC LIMIT 50")->fetchAll();
$defaultExpiry=date('Y-m-d', strtotime('+30 days'));

head('Customer Coupons'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-6">
  <div>
    <p class="eyebrow">Server &amp; Cashier Rewards</p>
    <h1 class="editorial-display text-3xl text-ink mt-1">Gift a Personal Coupon</h1>
    <p class="text-xs text-mute mt-1">Issue a private discount voucher directly to a specific customer’s account. Only they can see and use it.</p>
  </div>
  <div class="flex flex-wrap gap-2 text-xs font-semibold">
    <a href="board.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3.5 py-2 hover:bg-soft"><?=icon('clipboard-list','w-3.5 h-3.5 text-[#C978A1]')?> Order Board</a>
    <a href="<?=BASE?>/admin/pos.php" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3.5 py-2 hover:bg-soft"><?=icon('calculator','w-3.5 h-3.5 text-[#C978A1]')?> Counter POS</a>
  </div>
</div>

<!-- Quick Gift Coupon Form -->
<form method="post" class="<?=card('p-5 sm:p-6 mb-7 space-y-4')?>">
  <?=csrf()?>
  <input type="hidden" name="act" value="issue">

  <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-line/70">
    <span class="text-xs font-semibold uppercase tracking-wider text-mute">Quick Presets</span>
    <div class="flex flex-wrap gap-1.5 text-xs">
      <button type="button" data-preset-type="percent" data-preset-val="10" data-preset-label="10% Thank-You Voucher" class="rounded-lg border border-line bg-light px-3 py-1.5 font-semibold text-ink hover:bg-brand transition">10% Off</button>
      <button type="button" data-preset-type="percent" data-preset-val="20" data-preset-label="20% VIP Reward" class="rounded-lg border border-line bg-light px-3 py-1.5 font-semibold text-ink hover:bg-brand transition">20% Off</button>
      <button type="button" data-preset-type="fixed" data-preset-val="20" data-preset-label="₱20 Sweet Treat Voucher" class="rounded-lg border border-line bg-light px-3 py-1.5 font-semibold text-ink hover:bg-brand transition">₱20 Off</button>
      <button type="button" data-preset-type="fixed" data-preset-val="50" data-preset-label="₱50 Special Gift Voucher" class="rounded-lg border border-line bg-light px-3 py-1.5 font-semibold text-ink hover:bg-brand transition">₱50 Off</button>
    </div>
  </div>

  <div class="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
    <label class="text-sm sm:col-span-2 lg:col-span-1">Select Customer
      <select name="customer_id" class="<?=INP?> mt-1" required>
        <option value="">Choose a registered customer…</option>
        <?php foreach($customers as $cu): ?>
        <option value="<?=$cu['id']?>"><?=e($cu['name'])?> · <?=e($cu['email'])?> (<?=(int)$cu['loyalty_points']?> pts)</option>
        <?php endforeach ?>
      </select>
    </label>
    <label class="text-sm">Discount Type
      <select id="sc-type" name="type" class="<?=INP?> mt-1">
        <option value="percent">Percentage (% · max 20%)</option>
        <option value="fixed">Fixed Amount (<?=e(currency_symbol())?> · max <?=e(money(100))?>)</option>
      </select>
    </label>
    <label class="text-sm">Discount Value
      <input id="sc-val" name="value" type="number" step="0.01" min="1" value="10" class="<?=INP?> mt-1" required>
    </label>
    <label class="text-sm sm:col-span-2">Note / Label shown to customer
      <input id="sc-label" name="label" maxlength="120" placeholder="e.g. Birthday treat, Loyal customer reward, Apology voucher…" class="<?=INP?> mt-1">
    </label>
    <label class="text-sm">Custom Code <span class="text-mute">(optional)</span>
      <input name="code" maxlength="40" placeholder="Auto-generated if blank" class="<?=INP?> mt-1 uppercase">
    </label>
    <label class="text-sm">Minimum Spend (<?=e(currency_symbol())?>)
      <input name="min_subtotal" type="number" step="0.01" min="0" value="0" class="<?=INP?> mt-1">
    </label>
    <label class="text-sm">Allowed Uses
      <input name="max_uses" type="number" min="1" max="10" value="1" class="<?=INP?> mt-1">
    </label>
    <label class="text-sm">Expires On
      <input name="expires_at" type="date" value="<?=e($defaultExpiry)?>" class="<?=INP?> mt-1">
    </label>
  </div>

  <div class="pt-2 flex items-center justify-end">
    <button class="<?=BTN?>"><?=icon('gift','w-4 h-4')?> Issue Personal Coupon</button>
  </div>
</form>

<!-- Recently Issued Personal Coupons -->
<div class="<?=card('overflow-x-auto')?>">
  <div class="px-5 py-4 border-b border-line/70 flex items-center justify-between">
    <h2 class="font-display text-xl text-ink">Issued Personal Coupons</h2>
    <span class="text-xs text-mute"><?=count($issued)?> recent voucher<?=count($issued)===1?'':'s'?></span>
  </div>
  <table class="w-full min-w-[48rem] text-sm">
    <thead><tr class="text-left text-xs uppercase tracking-wide text-mute bg-light/70"><th class="p-3.5">Customer</th><th>Code &amp; Note</th><th>Discount</th><th>Uses</th><th>Expires</th><th>Status</th><th class="p-3.5 text-right">Action</th></tr></thead>
    <tbody>
      <?php foreach($issued as $pr):
        $used=(int)($pr['uses_count']??0);
        $maxU=$pr['max_uses']!==null ? (int)$pr['max_uses'] : null;
        $exhausted=$maxU!==null && $used>=$maxU;
        $expired=!empty($pr['expires_at']) && $pr['expires_at'] < date('Y-m-d');
      ?>
      <tr class="border-t border-line hover:bg-soft/25 transition-colors">
        <td class="p-3.5"><b><?=e($pr['customer_name'])?></b><div class="text-xs text-mute"><?=e($pr['customer_email'])?></div></td>
        <td><b class="tracking-wide"><?=e($pr['code'])?></b><div class="text-xs text-mute"><?=e($pr['label'])?></div></td>
        <td class="font-semibold text-[#C978A1]"><?=$pr['type']==='percent' ? '-'.rtrim(rtrim((string)$pr['value'],'0'),'.').'%' : '-'.money($pr['value'])?></td>
        <td class="text-xs"><?=$used?><?=$maxU!==null?' / '.$maxU:' / ∞'?></td>
        <td class="text-xs"><?=$pr['expires_at'] ? e($pr['expires_at']) : 'Never'?></td>
        <td>
          <?php if($exhausted): ?>
          <span class="rounded-lg bg-green-50 border border-green-200 text-green-800 px-2 py-0.5 text-xs font-medium">Redeemed</span>
          <?php elseif(!$pr['active']): ?>
          <span class="rounded-lg bg-red-50 text-red-700 px-2 py-0.5 text-xs font-medium">Revoked</span>
          <?php elseif($expired): ?>
          <span class="rounded-lg bg-stone-100 text-stone-600 px-2 py-0.5 text-xs font-medium">Expired</span>
          <?php else: ?>
          <span class="rounded-lg bg-soft text-[#C978A1] px-2 py-0.5 text-xs font-semibold">Active</span>
          <?php endif ?>
        </td>
        <td class="p-3.5 text-right">
          <?php if($pr['active'] && !$exhausted && !$expired): ?>
          <form method="post" class="inline" onsubmit="return confirm('Deactivate coupon <?=e($pr['code'])?>?')">
            <?=csrf()?><input type="hidden" name="act" value="revoke"><input type="hidden" name="id" value="<?=$pr['id']?>">
            <button class="text-xs font-semibold text-red-700 hover:underline">Revoke</button>
          </form>
          <?php else: ?><span class="text-xs text-mute">—</span><?php endif ?>
        </td>
      </tr>
      <?php endforeach ?>
      <?php if(!$issued): ?><tr><td colspan="7" class="p-10 text-center text-mute">No personal customer coupons issued yet. Use the form above to gift one!</td></tr><?php endif ?>
    </tbody>
  </table>
</div>

<script>
document.querySelectorAll('[data-preset-type]').forEach(function(btn){
  btn.addEventListener('click',function(){
    document.getElementById('sc-type').value=btn.dataset.presetType;
    document.getElementById('sc-val').value=btn.dataset.presetVal;
    document.getElementById('sc-label').value=btn.dataset.presetLabel;
  });
});
</script>
<?php foot();
