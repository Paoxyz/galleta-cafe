<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=$_POST['act']??'';
  if(isset($_POST['del'])){
    try{
      $d->prepare('DELETE FROM products WHERE id=?')->execute([(int)$_POST['del']]);
      log_act('product deleted');
      flash('Product deleted.');
    }catch(PDOException $x){
      flash('Product has past orders; untick Available instead.','err');
    }
    go('admin/products.php');
  }
  if($act==='toggle_avail'){
    $pid=(int)($_POST['pid']??0);
    $d->prepare('UPDATE products SET available=IF(available=1,0,1) WHERE id=?')->execute([$pid]);
    log_act("product $pid availability toggled");
    flash('Product availability updated.');
    go('admin/products.php');
  }
  if($act==='restock'){
    $pid=(int)($_POST['pid']??0);
    $add=max(1,(int)($_POST['add_qty']??5));
    $d->prepare('UPDATE products SET stock_qty=COALESCE(stock_qty,0)+?, available=1 WHERE id=?')->execute([$add,$pid]);
    log_act("product $pid restocked +$add");
    flash("Added +$add to stock.");
    go('admin/products.php');
  }

  $id=(int)($_POST['id']??0);
  $stockRaw=trim((string)($_POST['stock_qty']??''));
  $stockQty=$stockRaw==='' ? null : max(0,(int)$stockRaw);
  $lowThresh=max(0,(int)($_POST['low_stock_threshold']??5));
  $f=[
    trim((string)($_POST['name']??'')),
    (int)($_POST['category_id']??0),
    trim((string)($_POST['description']??'')),
    max(0,(float)($_POST['price']??0)),
    max(0,(float)($_POST['cost_price']??0)),
    isset($_POST['available'])?1:0,
    isset($_POST['featured'])?1:0,
    isset($_POST['best_seller'])?1:0,
    isset($_POST['has_options'])?1:0,
    $stockQty,
    $lowThresh,
  ];
  $clearImg=isset($_POST['clear_image']);
  $image=null;
  if(!empty($_FILES['image']['tmp_name'])){
    $m=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['image']['tmp_name']);
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$m]??null;
    if(!$ext || $_FILES['image']['size']>2*1024*1024){
      flash('Image must be JPG/PNG/WEBP under 2MB.','err');
      go('admin/products.php'.($id?'?edit='.$id:''));
    }
    $uploadDir=dirname(__DIR__).'/assets/uploads';
    if(!is_dir($uploadDir) && !mkdir($uploadDir,0755,true)){
      flash('Could not create uploads directory.','err');
      go('admin/products.php'.($id?'?edit='.$id:''));
    }
    $image=bin2hex(random_bytes(8)).'.'.$ext;
    if(!move_uploaded_file($_FILES['image']['tmp_name'],$uploadDir.'/'.$image)){
      flash('Failed to save uploaded image. Check folder permissions.','err');
      go('admin/products.php'.($id?'?edit='.$id:''));
    }
  }
  if($id){
    $imgSql=$image ? ',image=?' : ($clearImg ? ',image=NULL' : '');
    $d->prepare('UPDATE products SET name=?,category_id=?,description=?,price=?,cost_price=?,available=?,featured=?,best_seller=?,has_options=?,stock_qty=?,low_stock_threshold=?'.$imgSql.' WHERE id=?')
      ->execute(array_merge($f,$image?[$image]:[],[$id]));
  } else {
    $d->prepare('INSERT INTO products(name,category_id,description,price,cost_price,available,featured,best_seller,has_options,stock_qty,low_stock_threshold,image) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
      ->execute(array_merge($f,[$image]));
  }
  log_act('product saved: '.$f[0]);
  flash('Product saved.');
  go('admin/products.php');
}

$cats=$d->query('SELECT * FROM categories ORDER BY sort_order')->fetchAll();
$q=trim((string)($_GET['q']??''));
$catFilter=(int)($_GET['cat']??0);
$stockFilter=(string)($_GET['stock']??'');

$where=[]; $params=[];
if($q){ $where[]='(p.name LIKE ? OR p.description LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; }
if($catFilter>0){ $where[]='p.category_id=?'; $params[]=$catFilter; }
if($stockFilter==='low'){ $where[]='p.stock_qty IS NOT NULL AND p.stock_qty<=p.low_stock_threshold'; }
elseif($stockFilter==='out'){ $where[]='(p.available=0 OR (p.stock_qty IS NOT NULL AND p.stock_qty<=0))'; }

$sql='SELECT p.*,c.name cat FROM products p JOIN categories c ON c.id=p.category_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY c.sort_order,p.name';
$stmt=$d->prepare($sql); $stmt->execute($params); $ps=$stmt->fetchAll();

$ed=['id'=>0,'name'=>'','category_id'=>$cats[0]['id']??0,'description'=>'','price'=>'','cost_price'=>'0','image'=>null,'available'=>1,'featured'=>0,'best_seller'=>0,'has_options'=>0,'stock_qty'=>'','low_stock_threshold'=>5];
if(isset($_GET['edit'])){
  $es=$d->prepare('SELECT * FROM products WHERE id=? LIMIT 1'); $es->execute([(int)$_GET['edit']]);
  if($row=$es->fetch()) $ed=$row;
}

head('Products'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
  <div><p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Catalog & inventory</p><h1 class="font-display text-3xl font-semibold mt-0.5">Products</h1></div>
  <?php if($ed['id']): ?><a href="products.php" class="text-sm font-semibold text-[#C978A1] hover:underline">+ Add new product</a><?php endif ?>
</div>

<form method="post" enctype="multipart/form-data" class="<?=card('p-5 mb-5 grid sm:grid-cols-2 gap-3')?>">
  <?=csrf()?>
  <input type="hidden" name="id" value="<?=$ed['id']?>">
  <label class="text-sm">Name<input class="<?=INP?> mt-1" name="name" value="<?=e($ed['name'])?>" placeholder="Name" required></label>
  <label class="text-sm">Category<select class="<?=INP?> mt-1" name="category_id"><?php foreach($cats as $c): ?><option value="<?=$c['id']?>" <?=$c['id']==$ed['category_id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach ?></select></label>
  <div class="grid grid-cols-2 gap-2">
    <label class="text-sm">Sell price (<?=e(currency_symbol())?>)<input class="<?=INP?> mt-1" name="price" type="number" min="0" step="0.01" value="<?=e($ed['price'])?>" placeholder="0.00" required></label>
    <label class="text-sm">Unit cost / COGS<input class="<?=INP?> mt-1" name="cost_price" type="number" min="0" step="0.01" value="<?=e($ed['cost_price']??0)?>" placeholder="0.00"></label>
  </div>
  <label class="text-sm">Photo <span class="text-mute">(JPG/PNG/WEBP, max 2MB)</span><input class="<?=INP?> mt-1" type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
  <?php if(!empty($ed['image'])): ?>
  <div class="sm:col-span-2 flex items-center gap-3 rounded-2xl bg-light p-2.5 border border-line">
    <div class="h-14 w-14 rounded-xl overflow-hidden shrink-0"><?=img($ed,'h-full w-full object-cover')?></div>
    <div class="text-xs text-mute flex-1">Current uploaded photo: <code><?=e($ed['image'])?></code></div>
    <label class="text-xs text-red-700"><input type="checkbox" name="clear_image"> Remove photo</label>
  </div>
  <?php endif ?>
  <label class="text-sm">Stock quantity <span class="text-mute">(blank = unlimited)</span><input class="<?=INP?> mt-1" name="stock_qty" type="number" min="0" value="<?=e($ed['stock_qty']===null?'':$ed['stock_qty'])?>" placeholder="Unlimited"></label>
  <label class="text-sm">Low-stock alert threshold<input class="<?=INP?> mt-1" name="low_stock_threshold" type="number" min="0" value="<?=e($ed['low_stock_threshold'])?>"></label>
  <label class="text-sm sm:col-span-2">Description<textarea class="<?=INP?> mt-1" name="description" placeholder="Description"><?=e($ed['description'])?></textarea></label>
  <div class="flex gap-4 text-sm flex-wrap items-center sm:col-span-2">
    <label><input type="checkbox" name="available" <?=$ed['available']?'checked':''?>> Available</label>
    <label><input type="checkbox" name="featured" <?=$ed['featured']?'checked':''?>> Featured</label>
    <label><input type="checkbox" name="best_seller" <?=$ed['best_seller']?'checked':''?>> Best seller</label>
    <label><input type="checkbox" name="has_options" <?=!empty($ed['has_options'])?'checked':''?>> Drink customization</label>
    <button class="<?=BTN?> ml-auto"><?=$ed['id']?'Update':'Add'?> product</button>
  </div>
</form>

<form method="get" class="<?=card('p-4 mb-4 grid gap-3 sm:grid-cols-[1fr_12rem_11rem_auto] items-end')?>">
  <label class="text-sm">Search<input class="<?=INP?> mt-1" name="q" value="<?=e($q)?>" placeholder="Search product name or description"></label>
  <label class="text-sm">Category<select class="<?=INP?> mt-1" name="cat"><option value="0">All categories</option><?php foreach($cats as $c): ?><option value="<?=$c['id']?>" <?=$catFilter==$c['id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach ?></select></label>
  <label class="text-sm">Stock<select class="<?=INP?> mt-1" name="stock"><option value="">All stock</option><option value="low" <?=$stockFilter==='low'?'selected':''?>>Low stock</option><option value="out" <?=$stockFilter==='out'?'selected':''?>>Hidden / Out</option></select></label>
  <button class="<?=BTN?>">Filter</button>
</form>

<div class="<?=card('overflow-x-auto')?>">
  <table class="w-full text-sm min-w-[50rem]">
    <thead><tr class="text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Product</th><th>Price</th><th>Stock</th><th>Status</th><th class="p-3 text-right">Actions</th></tr></thead>
    <tbody>
    <?php foreach($ps as $p):
      $sq=$p['stock_qty'];
      if($sq===null) $stockBadge='<span class="text-xs text-mute">Unlimited</span>';
      elseif((int)$sq<=0) $stockBadge='<span class="rounded-full bg-red-100 text-red-700 px-2 py-0.5 text-xs font-medium">Out (0)</span>';
      elseif((int)$sq<=(int)$p['low_stock_threshold']) $stockBadge='<span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs font-medium">Low ('.(int)$sq.')</span>';
      else $stockBadge='<span class="text-xs">'.(int)$sq.' left</span>';
    ?>
    <tr class="border-t border-line">
      <td class="p-3">
        <div class="flex items-center gap-3">
          <div class="h-11 w-11 rounded-xl overflow-hidden shrink-0 border border-line"><?=img($p,'h-full w-full object-cover')?></div>
          <div>
            <b><?=e($p['name'])?></b>
            <div class="text-xs text-mute"><?=e($p['cat'])?><?=!empty($p['has_options'])?' · Customizable':''?></div>
          </div>
        </div>
      </td>
      <td><?=money($p['price'])?></td>
      <td>
        <div class="flex items-center gap-2">
          <?=$stockBadge?>
          <?php if($sq!==null): ?>
          <form method="post" class="inline"><?=csrf()?><input type="hidden" name="act" value="restock"><input type="hidden" name="pid" value="<?=$p['id']?>"><input type="hidden" name="add_qty" value="5"><button class="rounded-full border border-line px-2 py-0.5 text-[11px] hover:bg-soft" title="Quick restock +5">+5</button></form>
          <?php endif ?>
        </div>
      </td>
      <td>
        <form method="post" class="inline"><?=csrf()?><input type="hidden" name="act" value="toggle_avail"><input type="hidden" name="pid" value="<?=$p['id']?>"><button class="rounded-full px-2.5 py-0.5 text-xs font-medium transition <?=$p['available']?'bg-soft text-ink hover:bg-brand/50':'bg-red-100 text-red-700 hover:bg-red-200'?>"><?=$p['available']?'Available':'Hidden'?></button></form>
      </td>
      <td class="text-right p-3 whitespace-nowrap"><a class="underline mr-3" href="?edit=<?=$p['id']?>">Edit</a><form method="post" class="inline" onsubmit="return confirm('Delete?')"><?=csrf()?><button name="del" value="<?=$p['id']?>" class="text-red-700 underline">Delete</button></form></td>
    </tr>
    <?php endforeach ?>
    <?php if(!$ps): ?><tr><td class="p-8 text-center text-mute" colspan="5">No products match your filter.</td></tr><?php endif ?>
    </tbody>
  </table>
</div>
<?php foot();
