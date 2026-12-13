<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
$optionCatalog=drink_option_catalog();

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=(string)($_POST['act']??'');
  if($act==='save_ing'){
    $id=(int)($_POST['id']??0);
    $name=substr(trim((string)($_POST['name']??'')),0,100);
    $unit=substr(trim((string)($_POST['unit']??'g')) ?: 'g',0,20);
    $stock=max(0.0,(float)($_POST['stock_qty']??0));
    $low=max(0.0,(float)($_POST['low_stock_threshold']??0));
    $cost=max(0.0,(float)($_POST['cost_per_unit']??0));
    if(!$name){ flash('Ingredient name is required.','err'); go('admin/ingredients.php'); }
    try{
      if($id) $d->prepare('UPDATE ingredients SET name=?,unit=?,stock_qty=?,low_stock_threshold=?,cost_per_unit=? WHERE id=?')->execute([$name,$unit,$stock,$low,$cost,$id]);
      else $d->prepare('INSERT INTO ingredients(name,unit,stock_qty,low_stock_threshold,cost_per_unit) VALUES(?,?,?,?,?)')->execute([$name,$unit,$stock,$low,$cost]);
      log_act("ingredient saved: $name");
      flash('Ingredient saved.');
    }catch(PDOException $x){
      flash('An ingredient with that name already exists.','err');
    }
    go('admin/ingredients.php');
  }
  if($act==='restock'){
    $id=(int)($_POST['id']??0);
    $add=max(0.0,(float)($_POST['add_qty']??0));
    if($id>0 && $add>0){
      $d->prepare('UPDATE ingredients SET stock_qty=stock_qty+? WHERE id=?')->execute([$add,$id]);
      log_act("ingredient #$id restocked +$add");
      flash("Added +$add to ingredient stock.");
    }
    go('admin/ingredients.php');
  }
  if($act==='del_ing'){
    $id=(int)($_POST['id']??0);
    $d->prepare('DELETE FROM ingredients WHERE id=?')->execute([$id]);
    log_act("ingredient #$id deleted");
    flash('Ingredient deleted.');
    go('admin/ingredients.php');
  }
  if($act==='save_recipe'){
    $pid=(int)($_POST['product_id']??0);
    $iid=(int)($_POST['ingredient_id']??0);
    $qty=max(0.0,(float)($_POST['qty_needed']??0));
    if($pid>0 && $iid>0 && $qty>0){
      $d->prepare('INSERT INTO product_recipes(product_id,ingredient_id,qty_needed) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty_needed=VALUES(qty_needed)')
        ->execute([$pid,$iid,$qty]);
      log_act("recipe updated for product #$pid");
      flash('Recipe ingredient saved.');
    } else {
      flash('Select a product, ingredient, and quantity > 0.','err');
    }
    go('admin/ingredients.php');
  }
  if($act==='del_recipe'){
    $pid=(int)($_POST['product_id']??0);
    $iid=(int)($_POST['ingredient_id']??0);
    $d->prepare('DELETE FROM product_recipes WHERE product_id=? AND ingredient_id=?')->execute([$pid,$iid]);
    flash('Recipe link removed.');
    go('admin/ingredients.php');
  }
  if($act==='save_option_usage'){
    $pid=(int)($_POST['product_id']??0);
    $iid=(int)($_POST['ingredient_id']??0);
    $type=(string)($_POST['option_type']??'');
    $name=trim((string)($_POST['option_name']??''));
    $delta=(float)($_POST['qty_delta']??0);
    if(!in_array($type,['size','addons'],true)||!isset($optionCatalog[$type][$name])||$pid<1||$iid<1||$delta==0||abs($delta)>10000){
      flash('Choose a valid product, ingredient, configured size/add-on, and non-zero quantity change.','err');
      go('admin/ingredients.php');
    }
    $d->prepare('INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE qty_delta=VALUES(qty_delta)')
      ->execute([$pid,$type,$name,$iid,$delta]);
    log_act("recipe option usage updated: product #$pid $type $name");
    flash('Recipe option usage saved.');
    go('admin/ingredients.php');
  }
  if($act==='del_option_usage'){
    $pid=(int)($_POST['product_id']??0);
    $iid=(int)($_POST['ingredient_id']??0);
    $type=(string)($_POST['option_type']??'');
    $name=substr(trim((string)($_POST['option_name']??'')),0,80);
    if($pid>0&&$iid>0&&in_array($type,['size','addons'],true)&&$name!==''){
      $d->prepare('DELETE FROM product_recipe_option_usage WHERE product_id=? AND option_type=? AND option_name=? AND ingredient_id=?')->execute([$pid,$type,$name,$iid]);
      log_act("recipe option usage removed: product #$pid $type $name");
      flash('Recipe option usage removed.');
    }
    go('admin/ingredients.php');
  }
}

$ingredients=$d->query('SELECT * FROM ingredients ORDER BY name')->fetchAll();
$products=$d->query('SELECT id,name FROM products ORDER BY name')->fetchAll();
$recipes=$d->query('SELECT r.*, p.name prod_name, i.name ing_name, i.unit FROM product_recipes r JOIN products p ON p.id=r.product_id JOIN ingredients i ON i.id=r.ingredient_id ORDER BY p.name, i.name')->fetchAll();
$optionUsage=$d->query('SELECT x.*,p.name prod_name,i.name ing_name,i.unit FROM product_recipe_option_usage x JOIN products p ON p.id=x.product_id JOIN ingredients i ON i.id=x.ingredient_id ORDER BY p.name,x.option_type,x.option_name,i.name')->fetchAll();

$ed=['id'=>0,'name'=>'','unit'=>'g','stock_qty'=>'','low_stock_threshold'=>'100','cost_per_unit'=>'0'];
if(isset($_GET['edit'])){
  foreach($ingredients as $ing) if($ing['id']==(int)$_GET['edit']) $ed=$ing;
}

head('Ingredients & Recipes'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Raw inventory</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Ingredients & recipes</h1>
    <p class="text-sm text-mute mt-1">Stock is automatically deducted whenever linked products are ordered, and restored if cancelled.</p>
  </div>
  <?php if($ed['id']): ?><a href="ingredients.php" class="text-sm font-semibold text-[#C978A1] hover:underline">+ Add ingredient</a><?php endif ?>
</div>

<div class="grid lg:grid-cols-2 gap-4 mb-5">
  <form method="post" class="<?=card('p-5 grid sm:grid-cols-2 gap-3')?>">
    <?=csrf()?>
    <input type="hidden" name="act" value="save_ing">
    <input type="hidden" name="id" value="<?=$ed['id']?>">
    <h2 class="font-semibold sm:col-span-2"><?=$ed['id']?'Edit':'Add'?> ingredient</h2>
    <label class="text-sm">Name<input name="name" value="<?=e($ed['name'])?>" placeholder="e.g. Espresso Beans" class="<?=INP?> mt-1" required></label>
    <label class="text-sm">Unit<select name="unit" class="<?=INP?> mt-1"><?php foreach(['g','ml','pcs','kg','L','shots'] as $uOpt): ?><option value="<?=$uOpt?>" <?=$ed['unit']===$uOpt?'selected':''?>><?=$uOpt?></option><?php endforeach ?></select></label>
    <label class="text-sm">Stock quantity<input name="stock_qty" type="number" step="0.01" min="0" value="<?=e($ed['stock_qty'])?>" class="<?=INP?> mt-1" required></label>
    <label class="text-sm">Low-stock alert at<input name="low_stock_threshold" type="number" step="0.01" min="0" value="<?=e($ed['low_stock_threshold'])?>" class="<?=INP?> mt-1"></label>
    <label class="text-sm sm:col-span-2">Cost per unit (<?=e(currency_symbol())?>)<input name="cost_per_unit" type="number" step="0.0001" min="0" value="<?=e($ed['cost_per_unit'])?>" class="<?=INP?> mt-1"></label>
    <div class="sm:col-span-2 flex justify-end"><button class="<?=BTN?>"><?=$ed['id']?'Update':'Add'?> ingredient</button></div>
  </form>

  <form method="post" class="<?=card('p-5 grid sm:grid-cols-2 gap-3 content-start')?>">
    <?=csrf()?>
    <input type="hidden" name="act" value="save_recipe">
    <h2 class="font-semibold sm:col-span-2">Link recipe to product</h2>
    <label class="text-sm sm:col-span-2">Product<select name="product_id" class="<?=INP?> mt-1"><?php foreach($products as $p): ?><option value="<?=$p['id']?>"><?=e($p['name'])?></option><?php endforeach ?></select></label>
    <label class="text-sm">Ingredient<select name="ingredient_id" class="<?=INP?> mt-1"><?php foreach($ingredients as $ing): ?><option value="<?=$ing['id']?>"><?=e($ing['name'])?> (<?=e($ing['unit'])?>)</option><?php endforeach ?></select></label>
    <label class="text-sm">Qty per item<input name="qty_needed" type="number" step="0.01" min="0.01" placeholder="e.g. 18" class="<?=INP?> mt-1" required></label>
    <div class="sm:col-span-2 flex justify-end"><button class="<?=BTN?>">Save recipe link</button></div>
  </form>
</div>

<div class="grid lg:grid-cols-[1fr_1.2fr] gap-4 mb-5">
  <form method="post" class="<?=card('p-5 grid sm:grid-cols-2 gap-3 content-start')?>">
    <?=csrf()?>
    <input type="hidden" name="act" value="save_option_usage">
    <h2 class="font-semibold sm:col-span-2">Ingredient adjustments by drink option</h2>
    <p class="sm:col-span-2 text-xs leading-5 text-mute">Add a quantity change for a selected size or add-on. Negative values replace/reduce the base recipe; positive values add usage. For example, Large can replace one 16oz cup with one 20oz cup.</p>
    <label class="text-sm sm:col-span-2">Product<select name="product_id" class="<?=INP?> mt-1" required><?php foreach($products as $p): ?><option value="<?=$p['id']?>"><?=e($p['name'])?></option><?php endforeach ?></select></label>
    <label class="text-sm">Option type<select name="option_type" id="recipe-option-type" class="<?=INP?> mt-1"><option value="size">Size</option><option value="addons">Add-on</option></select></label>
    <label class="text-sm">Option<select name="option_name" id="recipe-option-name" class="<?=INP?> mt-1"><?php foreach($optionCatalog['size'] as $label=>$price): ?><option data-type="size" value="<?=e($label)?>"><?=e($label)?></option><?php endforeach ?><?php foreach($optionCatalog['addons'] as $label=>$price): ?><option data-type="addons" value="<?=e($label)?>"><?=e($label)?></option><?php endforeach ?></select></label>
    <label class="text-sm">Ingredient<select name="ingredient_id" class="<?=INP?> mt-1" required><?php foreach($ingredients as $ing): ?><option value="<?=$ing['id']?>"><?=e($ing['name'])?> (<?=e($ing['unit'])?>)</option><?php endforeach ?></select></label>
    <label class="text-sm">Quantity change per item<input name="qty_delta" type="number" step="0.01" min="-10000" max="10000" placeholder="e.g. 60 or -1" class="<?=INP?> mt-1" required></label>
    <div class="sm:col-span-2 flex justify-end"><button class="<?=BTN?>">Save option usage</button></div>
  </form>

  <div class="<?=card('overflow-x-auto')?>"><h2 class="p-4 font-semibold">Option-specific recipe usage</h2>
    <table class="w-full text-sm"><thead><tr class="border-t border-line text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Product / option</th><th>Ingredient adjustment</th><th class="p-3 text-right">Action</th></tr></thead><tbody>
      <?php foreach($optionUsage as $ou): ?><tr class="border-t border-line"><td class="p-3"><b><?=e($ou['prod_name'])?></b><div class="text-xs text-mute"><?=e(ucfirst($ou['option_type']))?>: <?=e($ou['option_name'])?></div></td><td><?=$ou['qty_delta']>0?'+':''?><?=rtrim(rtrim((string)$ou['qty_delta'],'0'),'.')?> <?=e($ou['unit'])?></td><td class="p-3 text-right"><form method="post"><?=csrf()?><input type="hidden" name="act" value="del_option_usage"><input type="hidden" name="product_id" value="<?=$ou['product_id']?>"><input type="hidden" name="option_type" value="<?=e($ou['option_type'])?>"><input type="hidden" name="option_name" value="<?=e($ou['option_name'])?>"><input type="hidden" name="ingredient_id" value="<?=$ou['ingredient_id']?>"><button class="text-xs text-red-700 underline">Remove</button></form></td></tr><?php endforeach ?>
      <?php if(!$optionUsage): ?><tr><td class="p-6 text-center text-mute" colspan="3">No option-specific usage configured.</td></tr><?php endif ?>
    </tbody></table>
  </div>
</div>
<script>
(function(){var type=document.getElementById('recipe-option-type'),name=document.getElementById('recipe-option-name');function filter(){var first=null;Array.prototype.forEach.call(name.options,function(option){var show=option.dataset.type===type.value;option.hidden=!show;if(show&&!first)first=option;});if(first)first.selected=true;}type.addEventListener('change',filter);filter();})();
</script>

<div class="grid lg:grid-cols-2 gap-4">
  <div class="<?=card('overflow-x-auto')?>">
    <h2 class="p-4 font-semibold">Ingredient stock</h2>
    <table class="w-full text-sm">
      <thead><tr class="border-t border-line text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Ingredient</th><th>Stock</th><th>Cost/unit</th><th class="p-3 text-right">Actions</th></tr></thead>
      <tbody>
        <?php foreach($ingredients as $ing): $isLow=(float)$ing['stock_qty']<=(float)$ing['low_stock_threshold']; ?>
        <tr class="border-t border-line">
          <td class="p-3 font-medium"><?=e($ing['name'])?></td>
          <td>
            <div class="flex items-center gap-2">
              <span class="<?=$isLow?'rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs font-semibold':''?>"><?=rtrim(rtrim((string)$ing['stock_qty'],'0'),'.')?> <?=e($ing['unit'])?></span>
              <form method="post" class="inline"><?=csrf()?><input type="hidden" name="act" value="restock"><input type="hidden" name="id" value="<?=$ing['id']?>"><input type="hidden" name="add_qty" value="100"><button class="rounded-full border border-line px-2 py-0.5 text-[11px] hover:bg-soft">+100</button></form>
            </div>
          </td>
          <td class="text-xs text-mute"><?=money($ing['cost_per_unit'])?></td>
          <td class="p-3 text-right whitespace-nowrap"><a class="underline mr-2" href="?edit=<?=$ing['id']?>">Edit</a><form method="post" class="inline" onsubmit="return confirm('Delete ingredient?')"><?=csrf()?><input type="hidden" name="act" value="del_ing"><input type="hidden" name="id" value="<?=$ing['id']?>"><button class="text-red-700 underline">Delete</button></form></td>
        </tr>
        <?php endforeach ?>
        <?php if(!$ingredients): ?><tr><td class="p-6 text-center text-mute" colspan="4">No ingredients yet.</td></tr><?php endif ?>
      </tbody>
    </table>
  </div>

  <div class="<?=card('overflow-x-auto')?>">
    <h2 class="p-4 font-semibold">Product recipes</h2>
    <table class="w-full text-sm">
      <thead><tr class="border-t border-line text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Product</th><th>Ingredient</th><th>Uses</th><th class="p-3 text-right">Action</th></tr></thead>
      <tbody>
        <?php foreach($recipes as $rc): ?>
        <tr class="border-t border-line">
          <td class="p-3 font-medium"><?=e($rc['prod_name'])?></td>
          <td><?=e($rc['ing_name'])?></td>
          <td><?=rtrim(rtrim((string)$rc['qty_needed'],'0'),'.')?> <?=e($rc['unit'])?></td>
          <td class="p-3 text-right"><form method="post"><?=csrf()?><input type="hidden" name="act" value="del_recipe"><input type="hidden" name="product_id" value="<?=$rc['product_id']?>"><input type="hidden" name="ingredient_id" value="<?=$rc['ingredient_id']?>"><button class="text-xs text-red-700 underline">Remove</button></form></td>
        </tr>
        <?php endforeach ?>
        <?php if(!$recipes): ?><tr><td class="p-6 text-center text-mute" colspan="4">No product recipes linked yet.</td></tr><?php endif ?>
      </tbody>
    </table>
  </div>
</div>
<?php foot();
