<?php require '../includes/layout.php'; require_role(['server','admin']);
$pdo=db();

if(isset($_GET['poll'])){
  $rows=$pdo->query("SELECT id,order_no,status FROM orders WHERE status IN('confirmed','preparing','ready') ORDER BY id")->fetchAll();
  $readyIds=[];
  foreach($rows as $r) if($r['status']==='ready') $readyIds[]=(int)$r['id'];
  header('Content-Type: application/json');
  echo json_encode([
    'hash'=>md5(json_encode($rows)),
    'maxReadyId'=>$readyIds ? max($readyIds) : 0,
  ]);
  exit;
}

$os=$pdo->query("SELECT o.*,u.name cust FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.status IN('confirmed','preparing','ready') ORDER BY o.id ASC")->fetchAll();
$prep=[]; $ready=[]; $readyIds=[];
foreach($os as $o){
  if($o['status']==='ready'){ $ready[]=$o; $readyIds[]=(int)$o['id']; }
  else { $prep[]=$o; }
}
$initialHash=md5(json_encode(array_map(fn($o)=>['id'=>$o['id'],'order_no'=>$o['order_no'],'status'=>$o['status']],$os)));
$initialMaxReady=$readyIds ? max($readyIds) : 0;
$cafeName=setting('cafe_name','Galleta Café');

head('Now Serving', true); ?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
  <div class="flex items-center gap-3">
    <div class="-my-2"><?=cafe_mascot_svg('happy',64)?></div>
    <div>
      <p class="text-xs font-semibold uppercase tracking-[.22em] text-mute"><?=e($cafeName)?> · Counter Display</p>
      <h1 class="font-display text-3xl sm:text-4xl font-semibold">Now Serving</h1>
    </div>
  </div>
  <div class="flex items-center gap-2">
    <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 border border-green-200 px-3 py-1 text-xs font-semibold text-green-800"><span class="live-dot"></span> Live updates</span>
    <button type="button" id="pickup-sound" class="nav-action inline-flex items-center gap-1.5 rounded-xl border border-line bg-white px-3.5 py-1.5 text-xs font-medium hover:bg-soft">Chime: On</button>
    <a href="board.php" class="nav-action rounded-full border border-line bg-white px-3.5 py-1.5 text-xs font-medium hover:bg-soft">← Board</a>
  </div>
</div>

<div class="grid md:grid-cols-2 gap-6">
  <!-- Preparing Column -->
  <section class="<?=card('p-5 sm:p-6 bg-white/95')?>">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-line">
      <h2 class="font-display text-2xl font-semibold text-ink flex items-center gap-2"><?=icon('coffee','w-5 h-5 text-[#C978A1]')?> Preparing</h2>
      <span class="rounded-full bg-soft px-3 py-1 text-sm font-bold text-[#C978A1]"><?=count($prep)?></span>
    </div>
    <?php if(!$prep): ?>
    <p class="text-center text-mute py-16 text-sm">No orders currently being prepared.</p>
    <?php else: ?>
    <div class="grid grid-cols-2 gap-3">
      <?php foreach($prep as $o): ?>
      <div class="rounded-2xl bg-light border border-line p-4 text-center">
        <div class="text-xl sm:text-2xl font-bold tracking-wide text-ink"><?=e($o['order_no'])?></div>
        <div class="text-sm text-mute mt-1 truncate"><?=e(order_display_name($o))?></div>
      </div>
      <?php endforeach ?>
    </div>
    <?php endif ?>
  </section>

  <!-- Ready for Pickup Column -->
  <section class="<?=card('p-5 sm:p-6 bg-gradient-to-br from-soft/70 via-white to-green-50/40 border-2 border-brand')?>">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-brand/40">
      <h2 class="font-display text-2xl font-semibold text-[#C978A1] flex items-center gap-2"><?=icon('sparkles','w-5 h-5')?> Ready for Pickup</h2>
      <span class="rounded-full bg-[#C978A1] text-white px-3 py-1 text-sm font-bold"><?=count($ready)?></span>
    </div>
    <?php if(!$ready): ?>
    <p class="text-center text-mute py-16 text-sm">Fresh cups will appear here when ready!</p>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
      <?php foreach($ready as $o): ?>
      <div class="pending-glow rounded-3xl bg-white border-2 border-[#C978A1] p-5 text-center shadow-md">
        <div class="text-2xl sm:text-3xl font-extrabold tracking-wide text-[#C978A1]"><?=e($o['order_no'])?></div>
        <div class="text-base font-semibold text-ink mt-1 truncate"><?=e(order_display_name($o))?></div>
        <div class="text-xs text-mute mt-1"><?=e($o['order_type'])?><?php if(!empty($o['table_no'])): ?> · <?=e($o['table_no'])?><?php endif ?></div>
      </div>
      <?php endforeach ?>
    </div>
    <?php endif ?>
  </section>
</div>

<script>
(function(){
  var hash=<?=json_encode($initialHash)?>;
  var maxReady=<?=json_encode($initialMaxReady)?>;
  var btn=document.getElementById('pickup-sound');
  var soundOn=localStorage.getItem('galleta_pickup_sound')!=='off';
  function renderBtn(){ btn.innerHTML=soundOn?'<i data-lucide="bell" class="w-3.5 h-3.5 text-[#C978A1]"></i> Chime: On':'<i data-lucide="bell-off" class="w-3.5 h-3.5 text-mute"></i> Chime: Muted'; if(window.refreshCafeIcons)window.refreshCafeIcons(); }
  renderBtn();
  function chime(){
    if(!soundOn) return;
    try{
      var ctx=new (window.AudioContext||window.webkitAudioContext)();
      [659.25, 880, 1046.5].forEach(function(freq, i){
        var osc=ctx.createOscillator(), g=ctx.createGain();
        osc.type='sine'; osc.frequency.value=freq;
        g.gain.setValueAtTime(0.001, ctx.currentTime+i*0.12);
        g.gain.exponentialRampToValueAtTime(0.2, ctx.currentTime+i*0.12+0.02);
        g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime+i*0.12+0.35);
        osc.connect(g); g.connect(ctx.destination);
        osc.start(ctx.currentTime+i*0.12); osc.stop(ctx.currentTime+i*0.12+0.38);
      });
    }catch(e){}
  }
  btn.addEventListener('click',function(){ soundOn=!soundOn; localStorage.setItem('galleta_pickup_sound',soundOn?'on':'off'); renderBtn(); if(soundOn) chime(); });
  setInterval(function(){
    fetch('pickup.php?poll=1',{cache:'no-store'})
      .then(function(r){ return r.ok?r.json():null; })
      .then(function(d){
        if(!d) return;
        if(d.maxReadyId > maxReady){ maxReady=d.maxReadyId; chime(); setTimeout(function(){ window.location.reload(); }, 650); }
        else if(d.hash !== hash){ window.location.reload(); }
      }).catch(function(){});
  }, 8000);
})();
</script>
<?php foot();
