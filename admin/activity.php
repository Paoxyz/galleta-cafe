<?php require '../includes/layout.php'; require_role(['admin']); $d=db();

if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['act']??'')==='prune'){
  check_csrf();
  $del=$d->prepare('DELETE FROM activity_logs WHERE created_at < NOW() - INTERVAL 90 DAY');
  $del->execute();
  $n=$del->rowCount();
  log_act("pruned $n old activity logs");
  flash("Removed $n log entries older than 90 days.");
  go('admin/activity.php');
}

$q=trim((string)($_GET['q']??''));
$from=(string)($_GET['from']??'');
$to=(string)($_GET['to']??'');
$page=max(1,(int)($_GET['page']??1));
$perPage=40;

$where=[]; $params=[];
if($q){ $where[]='(l.action LIKE ? OR u.name LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; }
if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)){ $where[]='l.created_at>=?'; $params[]=$from.' 00:00:00'; } else { $from=''; }
if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)){ $where[]='l.created_at<=?'; $params[]=$to.' 23:59:59'; } else { $to=''; }
$whereSql=$where ? ' WHERE '.implode(' AND ',$where) : '';

if(($_GET['format']??'')==='csv'){
  $exp=$d->prepare("SELECT l.created_at,COALESCE(u.name,'System/Guest') user_name,l.action FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $whereSql ORDER BY l.id DESC LIMIT 2000");
  $exp->execute($params);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="galleta-activity-'.date('Ymd').'.csv"');
  $out=fopen('php://output','w');
  fputcsv($out,['Date','User','Action']);
  foreach($exp->fetchAll() as $row) fputcsv($out,[$row['created_at'],$row['user_name'],$row['action']]);
  fclose($out);
  exit;
}

$cnt=$d->prepare("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $whereSql");
$cnt->execute($params);
$totalRows=(int)$cnt->fetchColumn();
$totalPages=max(1,(int)ceil($totalRows/$perPage));
$page=min($page,$totalPages);
$offset=($page-1)*$perPage;

$s=$d->prepare("SELECT l.*,u.name user_name FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $whereSql ORDER BY l.id DESC LIMIT $perPage OFFSET $offset");
$s->execute($params);
$logs=$s->fetchAll();
$exportQs=http_build_query(array_filter(['q'=>$q,'from'=>$from,'to'=>$to,'format'=>'csv']));

head('Activity'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
  <div><p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Audit trail</p><h1 class="font-display text-3xl font-semibold mt-0.5">Activity log</h1><p class="text-sm text-mute mt-1"><?=$totalRows?> log entr<?=$totalRows===1?'y':'ies'?> found.</p></div>
  <div class="flex flex-wrap gap-2">
    <a href="?<?=e($exportQs)?>" class="nav-action rounded-full border border-line bg-white px-4 py-2 text-sm hover:bg-soft">Export CSV</a>
    <form method="post" onsubmit="return confirm('Delete activity logs older than 90 days?')"><?=csrf()?><input type="hidden" name="act" value="prune"><button class="nav-action rounded-full border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700 hover:bg-red-100">Prune 90d+</button></form>
  </div>
</div>

<form method="get" class="<?=card('p-4 mb-5 grid gap-3 sm:grid-cols-[1fr_11rem_11rem_auto] items-end')?>">
  <label class="text-sm">Search<input class="<?=INP?> mt-1" name="q" value="<?=e($q)?>" placeholder="Search action or user"></label>
  <label class="text-sm">From<input class="<?=INP?> mt-1" type="date" name="from" value="<?=e($from)?>"></label>
  <label class="text-sm">To<input class="<?=INP?> mt-1" type="date" name="to" value="<?=e($to)?>"></label>
  <button class="<?=BTN?>">Filter</button>
</form>

<div class="<?=card('overflow-x-auto')?>">
  <table class="w-full min-w-[38rem] text-sm">
    <thead><tr class="text-left text-xs uppercase tracking-wide text-mute"><th class="p-3">Date</th><th>User</th><th class="p-3">Action</th></tr></thead>
    <tbody>
      <?php foreach($logs as $log): ?>
      <tr class="border-t border-line">
        <td class="p-3 whitespace-nowrap"><?=date('M j, Y g:i A',strtotime($log['created_at']))?></td>
        <td><?=e($log['user_name']?:'System/Guest')?></td>
        <td class="p-3"><?=e($log['action'])?></td>
      </tr>
      <?php endforeach ?>
      <?php if(!$logs): ?><tr><td class="p-8 text-center text-mute" colspan="3">No activity found.</td></tr><?php endif ?>
    </tbody>
  </table>
</div>
<?php if($totalPages>1): $link=fn($p)=>'?'.http_build_query(array_filter(['q'=>$q,'from'=>$from,'to'=>$to,'page'=>$p])); ?>
<div class="mt-4 flex items-center justify-between text-sm">
  <span class="text-mute">Page <?=$page?> of <?=$totalPages?></span>
  <div class="flex gap-2">
    <?php if($page>1): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page-1))?>">← Previous</a><?php endif ?>
    <?php if($page<$totalPages): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page+1))?>">Next →</a><?php endif ?>
  </div>
</div>
<?php endif;
foot();
