<?php
// Shared optimized Activity Logs UI & filtering for Admin and Server portals

function classify_log_entry(string $action): array {
  $a = strtolower($action);
  if (strpos($a, 'paid') !== false || strpos($a, 'refund') !== false) {
    return ['key' => 'payments', 'label' => 'Payment', 'icon' => 'credit-card', 'badge' => 'bg-green-50 text-green-800 border border-green-200'];
  }
  if (strpos($a, 'order') !== false || strpos($a, 'pos ') !== false || strpos($a, 'table ') !== false || strpos($a, 'assigned order') !== false) {
    return ['key' => 'orders', 'label' => 'Order', 'icon' => 'receipt', 'badge' => 'bg-soft text-[#C978A1] border border-line'];
  }
  if (strpos($a, 'stock') !== false || strpos($a, 'product') !== false || strpos($a, 'ingredient') !== false || strpos($a, 'availability') !== false || strpos($a, 'category') !== false) {
    return ['key' => 'stock', 'label' => 'Menu/Stock', 'icon' => 'package', 'badge' => 'bg-amber-50 text-amber-800 border border-amber-200'];
  }
  if (strpos($a, 'clocked') !== false || strpos($a, 'shift') !== false) {
    return ['key' => 'shifts', 'label' => 'Shift', 'icon' => 'clock', 'badge' => 'bg-sky-50 text-sky-800 border border-sky-200'];
  }
  if (strpos($a, 'login') !== false || strpos($a, 'logout') !== false || strpos($a, 'password') !== false || strpos($a, 'profile') !== false) {
    return ['key' => 'auth', 'label' => 'Account', 'icon' => 'shield', 'badge' => 'bg-purple-50 text-purple-800 border border-purple-200'];
  }
  return ['key' => 'admin', 'label' => 'Admin', 'icon' => 'settings', 'badge' => 'bg-stone-50 text-stone-700 border border-stone-200'];
}

function log_relative_time(string $ts): string {
  $diff = time() - strtotime($ts);
  if ($diff < 60) return 'Just now';
  if ($diff < 3600) return floor($diff / 60).'m ago';
  if ($diff < 86400) return floor($diff / 3600).'h ago';
  if ($diff < 604800) return floor($diff / 86400).'d ago';
  return date('M j', strtotime($ts));
}

function log_category_sql(string $cat): string {
  return match ($cat) {
    'payments' => "(l.action LIKE '%paid%' OR l.action LIKE '%refund%')",
    'orders' => "(l.action LIKE '%order%' OR l.action LIKE '%POS %' OR l.action LIKE '%table %')",
    'stock' => "(l.action LIKE '%stock%' OR l.action LIKE '%product%' OR l.action LIKE '%ingredient%' OR l.action LIKE '%availability%' OR l.action LIKE '%category%')",
    'shifts' => "(l.action LIKE '%clocked%' OR l.action LIKE '%shift%')",
    'auth' => "(l.action LIKE '%login%' OR l.action LIKE '%logout%' OR l.action LIKE '%password%' OR l.action LIKE '%profile%')",
    'admin' => "(l.action LIKE '%settings%' OR l.action LIKE '%employee%' OR l.action LIKE '%customer%' OR l.action LIKE '%promo%' OR l.action LIKE '%expense%' OR l.action LIKE '%backup%' OR l.action LIKE '%pruned%')",
    default => '',
  };
}

function render_activity_logs_page(bool $isAdmin): void {
  $d = db();

  if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'prune') {
    check_csrf();
    $del = $d->prepare('DELETE FROM activity_logs WHERE created_at < NOW() - INTERVAL 90 DAY');
    $del->execute();
    $n = $del->rowCount();
    log_act("pruned $n old activity logs");
    flash("Removed $n log entries older than 90 days.");
    go('admin/activity.php');
  }

  $q = trim((string)($_GET['q'] ?? ''));
  $cat = (string)($_GET['cat'] ?? '');
  $uid = (int)($_GET['uid'] ?? 0);
  $from = (string)($_GET['from'] ?? ($isAdmin ? '' : date('Y-m-d', strtotime('-7 days'))));
  $to = (string)($_GET['to'] ?? '');
  $page = max(1, (int)($_GET['page'] ?? 1));
  $perPage = 35;

  $where = [];
  $params = [];

  // Server portal shows floor & shift operational logs (excludes admin-only config/finance/HR actions)
  if (!$isAdmin) {
    $where[] = "(u.role IN ('server','admin') OR l.user_id IS NULL)";
    $where[] = "l.action NOT LIKE '%settings%' AND l.action NOT LIKE '%backup%' AND l.action NOT LIKE '%employee%' AND l.action NOT LIKE '%customer%' AND l.action NOT LIKE '%promo%' AND l.action NOT LIKE '%expense%' AND l.action NOT LIKE '%pruned%'";
  }

  if ($q !== '') {
    $where[] = '(l.action LIKE ? OR u.name LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
  }
  if ($uid > 0) {
    $where[] = 'l.user_id = ?';
    $params[] = $uid;
  }
  if ($catSql = log_category_sql($cat)) {
    $where[] = $catSql;
  }
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[] = 'l.created_at >= ?';
    $params[] = $from.' 00:00:00';
  } else {
    $from = '';
  }
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[] = 'l.created_at <= ?';
    $params[] = $to.' 23:59:59';
  } else {
    $to = '';
  }

  $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';

  if ($isAdmin && ($_GET['format'] ?? '') === 'csv') {
    $exp = $d->prepare("SELECT l.created_at, COALESCE(u.name,'System/Guest') user_name, COALESCE(u.role,'system') user_role, l.action FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $whereSql ORDER BY l.id DESC LIMIT 2000");
    $exp->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="galleta-activity-'.date('Ymd').'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'User', 'Role', 'Action']);
    foreach ($exp->fetchAll() as $row) fputcsv($out, [$row['created_at'], $row['user_name'], $row['user_role'], $row['action']]);
    fclose($out);
    exit;
  }

  $cnt = $d->prepare("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $whereSql");
  $cnt->execute($params);
  $totalRows = (int)$cnt->fetchColumn();
  $totalPages = max(1, (int)ceil($totalRows / $perPage));
  $page = min($page, $totalPages);
  $offset = ($page - 1) * $perPage;

  $s = $d->prepare("SELECT l.*, u.name user_name, u.role user_role FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $whereSql ORDER BY l.id DESC LIMIT $perPage OFFSET $offset");
  $s->execute($params);
  $logs = $s->fetchAll();

  // Quick KPI stats
  $scopeWhere = $isAdmin ? '1=1' : "(u.role IN ('server','admin') OR l.user_id IS NULL) AND l.action NOT LIKE '%settings%' AND l.action NOT LIKE '%backup%' AND l.action NOT LIKE '%employee%' AND l.action NOT LIKE '%customer%' AND l.action NOT LIKE '%promo%' AND l.action NOT LIKE '%expense%' AND l.action NOT LIKE '%pruned%'";
  $todayCount = (int)$d->query("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id WHERE $scopeWhere AND DATE(l.created_at)=CURDATE()")->fetchColumn();
  $orderEventsToday = (int)$d->query("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id WHERE $scopeWhere AND DATE(l.created_at)=CURDATE() AND (l.action LIKE '%order%' OR l.action LIKE '%POS %' OR l.action LIKE '%table %')")->fetchColumn();
  $paymentEventsToday = (int)$d->query("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id WHERE $scopeWhere AND DATE(l.created_at)=CURDATE() AND (l.action LIKE '%paid%' OR l.action LIKE '%refund%')")->fetchColumn();

  $staffList = $d->query($isAdmin
    ? "SELECT id, name, role FROM users WHERE role IN ('admin','server','customer') AND active=1 ORDER BY role='customer', name LIMIT 60"
    : "SELECT id, name, role FROM users WHERE role IN ('admin','server') AND active=1 ORDER BY name"
  )->fetchAll();

  $cats = [
    '' => ['All events', 'list'],
    'orders' => ['Orders & Tables', 'receipt'],
    'payments' => ['Payments', 'credit-card'],
    'stock' => ['Menu & Stock', 'package'],
    'shifts' => ['Shifts', 'clock'],
    'auth' => ['Accounts', 'shield'],
  ];
  if ($isAdmin) $cats['admin'] = ['Admin & Config', 'settings'];

  $baseUrl = $isAdmin ? 'activity.php' : 'logs.php';
  $exportQs = http_build_query(array_filter(['q' => $q, 'cat' => $cat, 'uid' => $uid ?: null, 'from' => $from, 'to' => $to, 'format' => 'csv']));
  $today = date('Y-m-d');

  head($isAdmin ? 'Activity Log' : 'Shift Activity'); ?>
  <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
      <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute"><?=$isAdmin ? 'System audit trail' : 'Floor & kitchen timeline'?></p>
      <h1 class="font-display text-2xl sm:text-3xl font-semibold mt-0.5"><?=$isAdmin ? 'Activity Logs' : 'Server Activity Feed'?></h1>
      <p class="text-xs text-mute mt-1"><?=$totalRows?> event<?=$totalRows===1?'':'s'?> matching current view.</p>
    </div>
    <div class="flex flex-wrap gap-2 text-xs font-semibold">
      <?php if (!$isAdmin): ?>
      <a href="board.php" class="nav-action rounded-full border border-line bg-white px-4 py-2 hover:bg-soft">← Order Board</a>
      <?php endif ?>
      <button type="button" onclick="window.location.reload()" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 hover:bg-soft"><?=icon('refresh-cw','w-3.5 h-3.5 text-[#C978A1]')?> Refresh</button>
      <?php if ($isAdmin): ?>
      <a href="?<?=e($exportQs)?>" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-4 py-2 hover:bg-soft"><?=icon('download','w-3.5 h-3.5 text-[#C978A1]')?> Export CSV</a>
      <form method="post" onsubmit="return confirm('Delete activity logs older than 90 days?')"><?=csrf()?><input type="hidden" name="act" value="prune"><button class="nav-action rounded-full border border-red-200 bg-red-50 px-4 py-2 text-red-700 hover:bg-red-100">Prune 90d+</button></form>
      <?php endif ?>
    </div>
  </div>

  <!-- Summary Strip -->
  <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
    <div data-reveal class="<?=card('p-3.5 border-t-4 border-t-brand/80')?>"><div class="text-[11px] text-mute">Events today</div><b class="text-xl"><?=$todayCount?></b></div>
    <div data-reveal data-delay="50" class="<?=card('p-3.5 border-t-4 border-t-[#C978A1]')?>"><div class="text-[11px] text-mute">Orders & tables today</div><b class="text-xl text-[#C978A1]"><?=$orderEventsToday?></b></div>
    <div data-reveal data-delay="100" class="<?=card('p-3.5 border-t-4 border-t-green-400')?>"><div class="text-[11px] text-mute">Payments today</div><b class="text-xl text-green-700"><?=$paymentEventsToday?></b></div>
    <div data-reveal data-delay="150" class="<?=card('p-3.5 border-t-4 border-t-sky-300')?>"><div class="text-[11px] text-mute">Showing results</div><b class="text-xl"><?=$totalRows?></b></div>
  </div>

  <!-- Category Quick Pills -->
  <div class="flex gap-1.5 overflow-x-auto pb-2 mb-3 text-xs">
    <?php foreach ($cats as $ck => $cl):
      $pillUrl = $baseUrl.'?'.http_build_query(array_filter(['q' => $q, 'cat' => $ck, 'uid' => $uid ?: null, 'from' => $from, 'to' => $to]));
      $isOn = ($cat === $ck);
    ?>
    <a href="<?=e($pillUrl)?>" class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 border whitespace-nowrap transition <?=$isOn?'bg-brand border-[#C978A1] font-bold text-ink':'bg-white border-line hover:bg-soft'?>"><?=icon($cl[1],'w-3.5 h-3.5')?> <?=e($cl[0])?></a>
    <?php endforeach ?>
  </div>

  <!-- Filter Bar -->
  <form method="get" class="<?=card('p-3.5 mb-5 grid gap-2.5 sm:grid-cols-2 lg:grid-cols-[1fr_11rem_9.5rem_9.5rem_auto] items-end')?>">
    <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?=e($cat)?>"><?php endif ?>
    <label class="text-xs font-medium text-mute">Search
      <input data-clearable class="<?=INP?> !py-2 mt-1 text-sm text-ink" name="q" value="<?=e($q)?>" placeholder="Order #, action, staff name…">
    </label>
    <label class="text-xs font-medium text-mute">User
      <select name="uid" class="<?=INP?> !py-2 mt-1 text-sm text-ink">
        <option value="0">All users</option>
        <?php foreach ($staffList as $st): ?>
        <option value="<?=$st['id']?>" <?=$uid===(int)$st['id']?'selected':''?>><?=e($st['name'])?> (<?=e($st['role'])?>)</option>
        <?php endforeach ?>
      </select>
    </label>
    <label class="text-xs font-medium text-mute">From
      <input class="<?=INP?> !py-2 mt-1 text-sm text-ink" type="date" name="from" value="<?=e($from)?>">
    </label>
    <label class="text-xs font-medium text-mute">To
      <input class="<?=INP?> !py-2 mt-1 text-sm text-ink" type="date" name="to" value="<?=e($to)?>">
    </label>
    <div class="flex gap-2">
      <button class="<?=BTN?> !py-2 !px-4 text-sm">Filter</button>
      <a href="<?=$baseUrl?>?from=<?=$today?>&to=<?=$today?>" class="nav-action rounded-full border border-line bg-white px-3 py-2 text-xs font-semibold hover:bg-soft flex items-center">Today</a>
    </div>
  </form>

  <!-- Timeline List -->
  <div class="<?=card('divide-y divide-line overflow-hidden')?>">
    <?php if (!$logs): ?>
    <div class="p-10 text-center text-mute text-sm">No matching activity events found.</div>
    <?php else: ?>
    <?php foreach ($logs as $log):
      $meta = classify_log_entry((string)$log['action']);
      $uname = $log['user_name'] ?: 'System / Guest';
      $urole = $log['user_role'] ?: 'system';
      $initial = strtoupper(substr($uname, 0, 1));
      $roleBadge = match ($urole) {
        'admin' => 'bg-[#352B32] text-white',
        'server' => 'bg-soft text-[#C978A1]',
        'customer' => 'bg-sky-50 text-sky-800',
        default => 'bg-stone-100 text-stone-600',
      };
    ?>
    <div class="p-3.5 sm:px-5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 hover:bg-soft/30 transition-colors">
      <div class="flex items-center gap-3 min-w-0 flex-1">
        <div class="h-9 w-9 rounded-xl flex items-center justify-center shrink-0 <?=$meta['badge']?>"><?=icon($meta['icon'],'w-4 h-4')?></div>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-1.5">
            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide <?=$meta['badge']?>"><?=e($meta['label'])?></span>
            <span class="text-sm font-medium text-ink break-words"><?=e($log['action'])?></span>
          </div>
          <div class="flex items-center gap-2 mt-1 text-xs text-mute">
            <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-light border border-line text-[10px] font-bold text-ink"><?=e($initial)?></span>
            <span class="font-medium text-ink/80"><?=e($uname)?></span>
            <span class="rounded-full px-1.5 py-0 text-[10px] font-semibold capitalize <?=$roleBadge?>"><?=e($urole)?></span>
          </div>
        </div>
      </div>
      <div class="text-right shrink-0 pl-12 sm:pl-0">
        <div class="text-xs font-semibold text-ink"><?=e(log_relative_time($log['created_at']))?></div>
        <div class="text-[11px] text-mute"><?=date('M j, g:i A', strtotime($log['created_at']))?></div>
      </div>
    </div>
    <?php endforeach ?>
    <?php endif ?>
  </div>

  <?php if ($totalPages > 1):
    $link = fn($p) => $baseUrl.'?'.http_build_query(array_filter(['q' => $q, 'cat' => $cat, 'uid' => $uid ?: null, 'from' => $from, 'to' => $to, 'page' => $p]));
  ?>
  <div class="mt-4 flex items-center justify-between text-sm">
    <span class="text-mute">Page <?=$page?> of <?=$totalPages?></span>
    <div class="flex gap-2">
      <?php if ($page > 1): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page - 1))?>">← Previous</a><?php endif ?>
      <?php if ($page < $totalPages): ?><a class="rounded-full border border-line px-4 py-1.5 hover:bg-soft" href="<?=e($link($page + 1))?>">Next →</a><?php endif ?>
    </div>
  </div>
  <?php endif;
  foot();
}
