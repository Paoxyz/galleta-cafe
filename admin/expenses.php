<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
$cats=['Ingredients','Packaging','Utilities','Supplies','Rent','Payroll','Maintenance','Misc'];

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=$_POST['act']??'add';
  if($act==='del'){
    $id=(int)($_POST['id']??0);
    $d->prepare('DELETE FROM expenses WHERE id=?')->execute([$id]);
    log_act("expense #$id deleted");
    flash('Expense deleted.');
    go('admin/expenses.php');
  }
  $cat=in_array($_POST['category']??'',$cats,true)?$_POST['category']:'Misc';
  $desc=substr(trim((string)($_POST['description']??'')),0,255);
  $amt=max(0.0,(float)($_POST['amount']??0));
  $dt=(string)($_POST['expense_date']??date('Y-m-d'));
  if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$dt)) $dt=date('Y-m-d');
  if(!$desc || $amt<=0){
    flash('Enter a description and an amount greater than 0.','err');
  } else {
    $d->prepare('INSERT INTO expenses(category,description,amount,expense_date,created_by) VALUES(?,?,?,?,?)')
      ->execute([$cat,$desc,$amt,$dt,user()['id']]);
    log_act("expense added: $cat ".money($amt));
    flash('Expense recorded.');
  }
  go('admin/expenses.php');
}

$from=$_GET['from']??date('Y-m-01');
$to=$_GET['to']??date('Y-m-d');
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)) $from=date('Y-m-01');
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)) $to=date('Y-m-d');

$stmt=$d->prepare('SELECT e.*, u.name added_by FROM expenses e LEFT JOIN users u ON u.id=e.created_by WHERE e.expense_date>=? AND e.expense_date<=? ORDER BY e.expense_date DESC, e.id DESC');
$stmt->execute([$from,$to]);
$rows=$stmt->fetchAll();
$totalExp=array_sum(array_map(fn($r)=>(float)$r['amount'],$rows));

$byCat=$d->prepare('SELECT category, SUM(amount) total FROM expenses WHERE expense_date>=? AND expense_date<=? GROUP BY category ORDER BY total DESC');
$byCat->execute([$from,$to]);
$byCat=$byCat->fetchAll();

head('Expenses'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Cost tracking</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Café expenses</h1>
    <p class="text-sm text-mute mt-1">Track ingredients, utilities, packaging, and shop costs for accurate net profit reports.</p>
  </div>
  <a href="reports.php?from=<?=e($from)?>&to=<?=e($to)?>" class="nav-action rounded-full border border-line bg-white px-4 py-2 text-sm hover:bg-soft">View Profit Report →</a>
</div>

<form method="post" class="<?=card('p-5 mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end')?>">
  <?=csrf()?>
  <label class="text-sm">Category<select name="category" class="<?=INP?> mt-1"><?php foreach($cats as $c): ?><option><?=e($c)?></option><?php endforeach ?></select></label>
  <label class="text-sm lg:col-span-2">Description<input name="description" class="<?=INP?> mt-1" placeholder="e.g. Fresh milk 12L, coffee beans 2kg" required></label>
  <label class="text-sm">Amount (<?=e(currency_symbol())?>)<input name="amount" type="number" step="0.01" min="0.01" class="<?=INP?> mt-1" placeholder="0.00" required></label>
  <label class="text-sm">Date<input name="expense_date" type="date" value="<?=date('Y-m-d')?>" class="<?=INP?> mt-1"></label>
  <div class="sm:col-span-2 lg:col-span-5 flex justify-end"><button class="<?=BTN?>">+ Add expense</button></div>
</form>

<form method="get" class="<?=card('p-4 mb-5 flex flex-wrap items-end gap-3')?>">
  <label class="text-sm">From<input type="date" name="from" value="<?=e($from)?>" class="<?=INP?> mt-1"></label>
  <label class="text-sm">To<input type="date" name="to" value="<?=e($to)?>" class="<?=INP?> mt-1"></label>
  <button class="<?=BTN?>">Filter</button>
  <div class="sm:ml-auto text-right">
    <div class="text-xs text-mute">Total expenses in range</div>
    <b class="text-2xl text-red-700"><?=money($totalExp)?></b>
  </div>
</form>

<div class="grid lg:grid-cols-3 gap-4">
  <div class="<?=card('overflow-x-auto lg:col-span-2')?>">
    <table class="w-full min-w-[36rem] text-sm">
      <thead><tr class="text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Date</th><th>Category</th><th>Description</th><th class="text-right">Amount</th><th class="p-3 text-right">Action</th></tr></thead>
      <tbody>
        <?php foreach($rows as $r): ?>
        <tr class="border-t border-line">
          <td class="p-3 whitespace-nowrap"><?=date('M j, Y',strtotime($r['expense_date']))?></td>
          <td><span class="rounded-full bg-soft px-2.5 py-0.5 text-xs font-medium"><?=e($r['category'])?></span></td>
          <td><?=e($r['description'])?><?php if($r['added_by']): ?><div class="text-[11px] text-mute">By <?=e($r['added_by'])?></div><?php endif ?></td>
          <td class="text-right font-semibold"><?=money($r['amount'])?></td>
          <td class="p-3 text-right"><form method="post" onsubmit="return confirm('Delete this expense?')"><?=csrf()?><input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="text-xs text-red-700 underline">Delete</button></form></td>
        </tr>
        <?php endforeach ?>
        <?php if(!$rows): ?><tr><td class="p-8 text-center text-mute" colspan="5">No expenses recorded in this date range.</td></tr><?php endif ?>
      </tbody>
    </table>
  </div>
  <div class="<?=card('p-5')?>">
    <h2 class="font-semibold mb-3">By category</h2>
    <?php if(!$byCat): ?><p class="text-sm text-mute">No data.</p><?php else: ?>
    <div class="space-y-2 text-sm">
      <?php foreach($byCat as $bc): ?><div class="flex justify-between"><span><?=e($bc['category'])?></span><b><?=money($bc['total'])?></b></div><?php endforeach ?>
    </div>
    <?php endif ?>
  </div>
</div>
<?php foot();
