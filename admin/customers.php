<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $action=$_POST['action']??'save';
  $id=(int)($_POST['id']??0);
  if($action==='delete'){
    try{
      $d->prepare("DELETE FROM users WHERE id=? AND role='customer'")->execute([$id]);
      log_act("customer $id deleted");
      flash('Customer deleted.');
    }catch(PDOException $x){
      flash('This customer has orders. Deactivate the account instead.','err');
    }
    go('admin/customers.php');
  }
  if($action==='toggle'){
    $d->prepare("UPDATE users SET active=IF(active=1,0,1) WHERE id=? AND role='customer'")->execute([$id]);
    log_act("customer $id status toggled");
    flash('Customer status updated.');
    go('admin/customers.php');
  }
  $name=trim((string)($_POST['name']??''));
  $email=filter_var(trim((string)($_POST['email']??'')),FILTER_VALIDATE_EMAIL);
  $phone=trim((string)($_POST['phone']??''));
  $password=(string)($_POST['password']??'');
  $active=isset($_POST['active'])?1:0;
  if(!$name||!$email||($id===0&&strlen($password)<6)||($id>0&&$password!==''&&strlen($password)<6)){
    flash('Enter valid customer details.','err');
    go($id?'admin/customers.php?edit='.$id:'admin/customers.php');
  }
  try{
    if($id){
      $params=[$name,$email,$phone,$active];
      $sql='UPDATE users SET name=?,email=?,phone=?,active=?';
      if($password!==''){ $sql.=',password=?'; $params[]=password_hash($password,PASSWORD_DEFAULT); }
      $sql.=" WHERE id=? AND role='customer'";
      $params[]=$id;
      $d->prepare($sql)->execute($params);
    } else {
      $d->prepare("INSERT INTO users(name,email,phone,password,role,active) VALUES(?,?,?,?,'customer',?)")
        ->execute([$name,$email,$phone,password_hash($password,PASSWORD_DEFAULT),$active]);
    }
    log_act($id?'customer updated':'customer created');
    flash('Customer saved.');
  }catch(PDOException $x){
    flash('That email is already in use.','err');
  }
  go('admin/customers.php');
}

$q=trim((string)($_GET['q']??''));
$page=max(1,(int)($_GET['page']??1));
$perPage=25;
$where=["u.role='customer'"]; $params=[];
if($q){ $where[]='(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; $params[]="%$q%"; }
$whereSql=' WHERE '.implode(' AND ',$where);

$cntStmt=$d->prepare('SELECT COUNT(*) FROM users u'.$whereSql); $cntStmt->execute($params);
$totalRows=(int)$cntStmt->fetchColumn();
$totalPages=max(1,(int)ceil($totalRows/$perPage));
$page=min($page,$totalPages);
$offset=($page-1)*$perPage;

$sql="SELECT u.id,u.name,u.email,u.phone,u.active,u.created_at, COUNT(o.id) order_count, COALESCE(SUM(CASE WHEN o.status<>'cancelled' AND o.payment_status='paid' THEN o.total ELSE 0 END),0) total_spent FROM users u LEFT JOIN orders o ON o.customer_id=u.id $whereSql GROUP BY u.id ORDER BY u.name LIMIT $perPage OFFSET $offset";
$stmt=$d->prepare($sql); $stmt->execute($params); $customers=$stmt->fetchAll();

$ed=['id'=>0,'name'=>'','email'=>'','phone'=>'','active'=>1];
if(isset($_GET['edit'])){
  $es=$d->prepare("SELECT id,name,email,phone,active FROM users WHERE id=? AND role='customer' LIMIT 1");
  $es->execute([(int)$_GET['edit']]);
  if($row=$es->fetch()) $ed=$row;
}

head('Customers'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
  <div><p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Customer accounts</p><h1 class="font-display text-3xl font-semibold mt-0.5">Customers</h1><p class="text-sm text-mute mt-1"><?=$totalRows?> registered customer<?=$totalRows!==1?'s':''?>.</p></div>
  <?php if($ed['id']): ?><a href="customers.php" class="text-sm font-semibold text-[#C978A1] hover:underline">+ Add customer</a><?php endif ?>
</div>

<form method="post" class="<?=card('p-4 mb-5 grid gap-3 sm:grid-cols-2')?>">
  <?=csrf()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$ed['id']?>">
  <label class="text-sm">Name<input class="<?=INP?> mt-1" name="name" value="<?=e($ed['name'])?>" required></label>
  <label class="text-sm">Email<input class="<?=INP?> mt-1" type="email" name="email" value="<?=e($ed['email'])?>" required></label>
  <label class="text-sm">Phone<input class="<?=INP?> mt-1" name="phone" value="<?=e($ed['phone']??'')?>"></label>
  <label class="text-sm">Password <span class="text-mute">(<?=$ed['id']?'optional':'6+ characters'?>)</span><input class="<?=INP?> mt-1" type="password" name="password" minlength="6" <?=$ed['id']?'':'required'?>></label>
  <div class="flex flex-wrap items-center gap-4 text-sm sm:col-span-2">
    <label><input type="checkbox" name="active" <?=$ed['active']?'checked':''?>> Active account</label>
    <button class="<?=BTN?> sm:ml-auto"><?=$ed['id']?'Update':'Add'?> customer</button>
  </div>
</form>

<form method="get" class="<?=card('p-4 mb-4 flex gap-2')?>">
  <input class="<?=INP?>" name="q" value="<?=e($q)?>" placeholder="Search customer name, email, or phone">
  <button class="<?=BTN?>">Search</button>
</form>

<div class="<?=card('overflow-x-auto')?>">
  <table class="w-full min-w-[48rem] text-sm">
    <thead><tr class="text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Customer</th><th>Phone</th><th>Orders</th><th>Paid spent</th><th>Status</th><th class="p-3 text-right">Actions</th></tr></thead>
    <tbody>
      <?php foreach($customers as $customer): ?>
      <tr class="border-t border-line">
        <td class="p-3"><b><?=e($customer['name'])?></b><div class="text-xs text-mute"><?=e($customer['email'])?> · Joined <?=date('M j, Y',strtotime($customer['created_at']))?></div></td>
        <td><?=e($customer['phone']?:'—')?></td>
        <td><a class="text-[#C978A1] font-medium hover:underline" href="orders.php?q=<?=rawurlencode($customer['name'])?>"><?=$customer['order_count']?></a></td>
        <td class="font-medium"><?=money($customer['total_spent'])?></td>
        <td>
          <form method="post" class="inline"><?=csrf()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=$customer['id']?>"><button class="rounded-full px-2.5 py-0.5 text-xs font-medium <?=$customer['active']?'bg-soft text-ink':'bg-red-100 text-red-700'?>"><?=$customer['active']?'Active':'Inactive'?></button></form>
        </td>
        <td class="p-3 text-right whitespace-nowrap"><a class="mr-3 inline-flex items-center gap-1 rounded-lg bg-soft px-2.5 py-1 text-xs font-semibold text-[#C978A1] hover:bg-brand hover:text-ink transition" href="promos.php?customer_id=<?=$customer['id']?>"><?=icon('gift','w-3.5 h-3.5')?> Gift Coupon</a><a class="mr-3 underline text-xs" href="?edit=<?=$customer['id']?>">Edit</a><form method="post" class="inline" onsubmit="return confirm('Delete this customer?')"><?=csrf()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$customer['id']?>"><button class="text-red-700 underline text-xs">Delete</button></form></td>
      </tr>
      <?php endforeach ?>
      <?php if(!$customers): ?><tr><td class="p-8 text-center text-mute" colspan="6">No customers found.</td></tr><?php endif ?>
    </tbody>
  </table>
</div>
<?php if($totalPages>1): $link=fn($p)=>'?'.http_build_query(array_filter(['q'=>$q,'page'=>$p])); ?>
<div class="mt-4 flex items-center justify-between text-sm">
  <span class="text-mute">Page <?=$page?> of <?=$totalPages?></span>
  <div class="flex gap-2">
    <?php if($page>1): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page-1))?>">← Previous</a><?php endif ?>
    <?php if($page<$totalPages): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page+1))?>">Next →</a><?php endif ?>
  </div>
</div>
<?php endif;
foot();
