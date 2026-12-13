<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $values=[
    'cafe_name'=>trim((string)($_POST['cafe_name']??'')),
    'tagline'=>trim((string)($_POST['tagline']??'')),
    'currency'=>strtoupper(trim((string)($_POST['currency']??'PHP'))),
    'payment_methods'=>trim((string)($_POST['payment_methods']??'')),
    'tax_rate'=>max(0,min(100,(float)($_POST['tax_rate']??0))),
    'service_rate'=>max(0,min(100,(float)($_POST['service_rate']??0))),
    'delivery_fee'=>max(0,(float)($_POST['delivery_fee']??50)),
    'table_count'=>max(1,min(50,(int)($_POST['table_count']??12))),
    'gcash_details'=>trim((string)($_POST['gcash_details']??'')),
    'store_hours'=>trim((string)($_POST['store_hours']??'')),
    'store_address'=>trim((string)($_POST['store_address']??'')),
    'contact_email'=>trim((string)($_POST['contact_email']??'')),
  ];
  $optionsRaw=trim((string)($_POST['drink_options_json']??''));
  $decodedOptions=$optionsRaw===''?default_drink_options():json_decode($optionsRaw,true);
  if(!is_array($decodedOptions)||json_last_error()!==JSON_ERROR_NONE){
    flash('Drink options must be valid JSON.','err');
    go('admin/settings.php');
  }
  $cleanOptions=[];
  foreach(['temp','size','sugar','addons'] as $group){
    $rows=$decodedOptions[$group]??[];
    if(!is_array($rows)){
      flash('Each drink option group must be a JSON object of option labels and prices.','err');
      go('admin/settings.php');
    }
    $cleanOptions[$group]=[];
    foreach($rows as $label=>$price){
      $label=trim((string)$label);
      if($label===''||strlen($label)>80||!is_numeric($price)||(float)$price<0||(float)$price>10000){
        flash('Drink option labels must be 1–80 characters and prices must be between 0 and 10000.','err');
        go('admin/settings.php');
      }
      $cleanOptions[$group][$label]=(float)$price;
    }
    if(!$cleanOptions[$group]){
      flash('Each drink option group needs at least one option.','err');
      go('admin/settings.php');
    }
  }
  $values['drink_options_json']=json_encode($cleanOptions,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  if(!$values['cafe_name']||!$values['payment_methods']){
    flash('Café name and payment methods are required.','err');
    go('admin/settings.php');
  }
  if(!empty($_FILES['logo']['tmp_name'])){
    $m=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['logo']['tmp_name']);
    if(!in_array($m,['image/jpeg','image/png','image/webp'],true) || $_FILES['logo']['size']>2*1024*1024){
      flash('Logo must be a JPG/PNG/WEBP image under 2MB.','err');
      go('admin/settings.php');
    }
    $logoTarget=dirname(__DIR__).'/assets/images/logo/logo.jpg';
    if(!move_uploaded_file($_FILES['logo']['tmp_name'],$logoTarget)){
      flash('Failed to update logo file.','err');
      go('admin/settings.php');
    }
  }
  foreach($values as $k=>$v){
    $d->prepare('INSERT INTO cafe_settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k,(string)$v]);
  }
  log_act('cafe settings updated');
  flash('Settings saved.');
  go('admin/settings.php');
}
$s=$d->query('SELECT k,v FROM cafe_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
$drinkOptionsJson=$s['drink_options_json']??json_encode(default_drink_options(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
head('Settings'); ?>
<div class="mb-4"><p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Configuration</p><h1 class="font-display text-3xl font-semibold mt-0.5">Café settings</h1><p class="text-sm text-mute mt-1">These values are used across the customer storefront, checkout, and receipts.</p></div>
<form method="post" enctype="multipart/form-data" class="<?=card('p-5 grid gap-4 sm:grid-cols-2')?>">
  <?=csrf()?>
  <div class="sm:col-span-2 flex items-center gap-4 rounded-2xl bg-light border border-line p-3">
    <img src="<?=BASE?>/assets/images/logo/logo.jpg?v=<?=time()?>" class="h-16 w-16 rounded-full object-cover ring-2 ring-soft shrink-0" alt="Café logo">
    <label class="text-sm flex-1">Replace café logo <span class="text-mute">(optional, JPG/PNG/WEBP max 2MB)</span><input class="<?=INP?> mt-1 !py-2 text-xs" type="file" name="logo" accept="image/jpeg,image/png,image/webp"></label>
  </div>
  <label class="text-sm">Café name<input class="<?=INP?> mt-1" name="cafe_name" value="<?=e($s['cafe_name']??'Galleta Café')?>" required></label>
  <label class="text-sm">Currency <span class="text-mute">(PHP, USD, EUR, GBP, JPY)</span><input class="<?=INP?> mt-1 uppercase" name="currency" value="<?=e($s['currency']??'PHP')?>"></label>
  <label class="text-sm sm:col-span-2">Tagline<input class="<?=INP?> mt-1" name="tagline" value="<?=e($s['tagline']??'')?>"></label>
  <label class="text-sm">Payment methods <span class="text-mute">(comma-separated)</span><input class="<?=INP?> mt-1" name="payment_methods" value="<?=e($s['payment_methods']??'Cash,GCash,Card')?>" required></label>
  <div class="grid grid-cols-3 gap-2">
    <label class="text-sm">Tax (%)<input class="<?=INP?> mt-1" name="tax_rate" type="number" min="0" max="100" step="0.01" value="<?=e($s['tax_rate']??0)?>"></label>
    <label class="text-sm">Service (%)<input class="<?=INP?> mt-1" name="service_rate" type="number" min="0" max="100" step="0.01" value="<?=e($s['service_rate']??0)?>"></label>
    <label class="text-sm">Delivery fee<input class="<?=INP?> mt-1" name="delivery_fee" type="number" min="0" step="0.01" value="<?=e($s['delivery_fee']??50)?>"></label>
  </div>
  <label class="text-sm">Number of dine-in tables<input class="<?=INP?> mt-1" name="table_count" type="number" min="1" max="50" value="<?=e($s['table_count']??12)?>"><span class="mt-1 block text-xs text-mute">Used by table selection and QR-code generation (1–50).</span></label>
  <label class="text-sm">Store hours<input class="<?=INP?> mt-1" name="store_hours" value="<?=e($s['store_hours']??'Mon–Sun · 8:00 AM–9:00 PM')?>" placeholder="Mon–Sun · 8:00 AM–9:00 PM"></label>
  <label class="text-sm">Contact email<input class="<?=INP?> mt-1" type="email" name="contact_email" value="<?=e($s['contact_email']??'hello@galleta.cafe')?>" placeholder="hello@galleta.cafe"></label>
  <label class="text-sm sm:col-span-2">Store address<input class="<?=INP?> mt-1" name="store_address" value="<?=e($s['store_address']??'Galleta Café, Philippines')?>" placeholder="Street, City, Philippines"></label>
  <label class="text-sm sm:col-span-2">GCash / E-wallet instructions <span class="text-mute">(shown at checkout)</span><textarea class="<?=INP?> mt-1" name="gcash_details" rows="2" placeholder="GCash number, account name, or counter payment note"><?=e($s['gcash_details']??'')?></textarea></label>
  <label class="text-sm sm:col-span-2">Drink options & prices <span class="text-mute">(JSON; prices are added to the base drink price)</span><textarea class="<?=INP?> mt-1 font-mono text-xs" name="drink_options_json" rows="14" spellcheck="false"><?=e($drinkOptionsJson)?></textarea><span class="mt-1 block text-xs text-mute">Keep the groups <code>temp</code>, <code>size</code>, <code>sugar</code>, and <code>addons</code>. Each maps option labels to extra prices.</span></label>
  <div class="sm:col-span-2"><button class="<?=BTN?>">Save settings</button></div>
</form>

<div class="<?=card('p-5 mt-5 flex flex-wrap items-center justify-between gap-4')?>">
  <div>
    <h2 class="font-semibold">Database backup</h2>
    <p class="text-xs text-mute mt-1">Download a full <code>.sql</code> snapshot of your products, orders, customers, promos, and settings.</p>
  </div>
  <form method="post" action="backup.php">
    <?=csrf()?>
    <button class="nav-action rounded-full border border-line bg-white px-5 py-2.5 text-sm font-semibold hover:bg-soft">⬇ Download SQL Backup</button>
  </form>
</div>
<?php foot();
