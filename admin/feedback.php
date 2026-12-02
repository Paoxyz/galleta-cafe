<?php require '../includes/layout.php'; require_role(['admin']); $d=db();
$ratingFilter=(int)($_GET['rating']??0);
$where=$ratingFilter>=1&&$ratingFilter<=5 ? 'WHERE f.rating=?' : '';
$params=$where ? [$ratingFilter] : [];

$stats=$d->query('SELECT COUNT(*) total, COALESCE(AVG(rating),0) avg_rating FROM order_feedback')->fetch();
$distRows=$d->query('SELECT rating, COUNT(*) cnt FROM order_feedback GROUP BY rating ORDER BY rating DESC')->fetchAll(PDO::FETCH_KEY_PAIR);

$stmt=$d->prepare("SELECT f.*, o.order_no, o.guest_name, u.name user_name FROM order_feedback f JOIN orders o ON o.id=f.order_id LEFT JOIN users u ON u.id=f.user_id $where ORDER BY f.id DESC LIMIT 200");
$stmt->execute($params);
$reviews=$stmt->fetchAll();

head('Customer Reviews'); ?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Customer satisfaction</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Order reviews</h1>
    <p class="text-sm text-mute mt-1"><?=$stats['total']?> review<?=$stats['total']!=1?'s':''?> submitted.</p>
  </div>
  <div class="flex gap-1.5 text-xs">
    <a href="feedback.php" class="rounded-full px-3 py-1.5 border <?=!$ratingFilter?'bg-brand border-brand font-semibold':'bg-white border-line hover:bg-soft'?>">All</a>
    <?php for($r=5;$r>=1;$r--): ?>
    <a href="?rating=<?=$r?>" class="rounded-full px-3 py-1.5 border <?=$ratingFilter===$r?'bg-brand border-brand font-semibold':'bg-white border-line hover:bg-soft'?>"><?=$r?>★ (<?=(int)($distRows[$r]??0)?>)</a>
    <?php endfor ?>
  </div>
</div>

<div class="grid sm:grid-cols-3 gap-4 mb-5">
  <div class="<?=card('p-5 text-center flex flex-col justify-center')?>">
    <div class="text-xs uppercase tracking-wider text-mute">Average rating</div>
    <div class="text-4xl font-bold text-[#C978A1] mt-1"><?=number_format((float)$stats['avg_rating'],1)?></div>
    <div class="text-amber-500 text-lg mt-1"><?=str_repeat('★',(int)round((float)$stats['avg_rating'])).str_repeat('☆',5-(int)round((float)$stats['avg_rating']))?></div>
  </div>
  <div class="<?=card('p-5 sm:col-span-2 space-y-2')?>">
    <div class="text-xs font-semibold uppercase tracking-wider text-mute mb-1">Rating breakdown</div>
    <?php $tot=max(1,(int)$stats['total']); for($r=5;$r>=1;$r--): $c=(int)($distRows[$r]??0); $pct=(int)round($c/$tot*100); ?>
    <div class="flex items-center gap-3 text-xs">
      <span class="w-8 font-semibold"><?=$r?>★</span>
      <div class="flex-1 h-2 rounded-full bg-soft overflow-hidden"><div class="h-full rounded-full bg-gradient-to-r from-brand to-[#C978A1]" style="width:<?=$pct?>%"></div></div>
      <span class="w-10 text-right text-mute"><?=$c?></span>
    </div>
    <?php endfor ?>
  </div>
</div>

<div class="space-y-3">
  <?php if(!$reviews): ?><div class="<?=card('p-10 text-center text-mute text-sm')?>">No customer reviews yet. Completed orders can be rated from My Orders.</div><?php endif ?>
  <?php foreach($reviews as $rv): ?>
  <article data-reveal class="<?=card('p-4 flex flex-wrap items-start justify-between gap-3')?>">
    <div class="min-w-0 flex-1">
      <div class="flex items-center gap-2">
        <span class="text-amber-500 font-semibold"><?=str_repeat('★',(int)$rv['rating']).str_repeat('☆',5-(int)$rv['rating'])?></span>
        <b class="text-sm"><?=e($rv['user_name'] ?: ($rv['guest_name'] ?: 'Guest'))?></b>
        <a href="orders.php?view=<?=$rv['order_id']?>" class="text-xs text-[#C978A1] hover:underline"><?=e($rv['order_no'])?></a>
      </div>
      <?php if(!empty($rv['comment'])): ?><p class="text-sm text-ink mt-1.5 leading-6">“<?=e($rv['comment'])?>”</p><?php endif ?>
    </div>
    <span class="text-xs text-mute shrink-0"><?=date('M j, Y g:i A',strtotime($rv['created_at']))?></span>
  </article>
  <?php endforeach ?>
</div>
<?php foot();
