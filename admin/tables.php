<?php require '../includes/layout.php'; require_role(['admin']);
$defaultCount=max(1,min(50,(int)setting('table_count',12)));
$count=max(1,min(50,(int)($_GET['count']??$defaultCount)));
$prefix=trim((string)($_GET['prefix']??'Table')) ?: 'Table';
$scheme=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') ? 'https' : 'http';
$defaultHost=$scheme.'://'.($_SERVER['HTTP_HOST']??'localhost').BASE;
$baseUrl=rtrim(trim((string)($_GET['base']??$defaultHost)),'/');
$cafeName=setting('cafe_name','Galleta Café');

head('Table QR Codes'); ?>
<style>
@media print{
  .no-print, header{display:none!important}
  main{max-width:none!important;padding:0!important}
  .qr-grid{display:grid!important;grid-template-columns:repeat(2,1fr)!important;gap:14px!important}
  .qr-card{break-inside:avoid!important;box-shadow:none!important}
}
</style>
<div class="no-print flex flex-wrap items-end justify-between gap-3 mb-4">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Dine-in ordering</p>
    <h1 class="font-display text-3xl font-semibold mt-0.5">Table QR codes</h1>
    <p class="text-sm text-mute mt-1">Generated locally (works 100% offline). Scanning opens the menu with the table pre-filled.</p>
  </div>
  <button type="button" onclick="window.print()" class="<?=BTN?>"><?=icon('printer','w-4 h-4')?> Print QR cards</button>
</div>

<form method="get" class="no-print <?=card('p-4 mb-5 grid gap-3 sm:grid-cols-[1fr_9rem_7rem_auto] items-end')?>">
  <label class="text-sm">Base URL <span class="text-mute">(use your LAN IP for phones on Wi-Fi)</span><input class="<?=INP?> mt-1" name="base" value="<?=e($baseUrl)?>"></label>
  <label class="text-sm">Label prefix<input class="<?=INP?> mt-1" name="prefix" value="<?=e($prefix)?>"></label>
  <label class="text-sm">Tables<input class="<?=INP?> mt-1" type="number" min="1" max="50" name="count" value="<?=$count?>"></label>
  <button class="<?=BTN?>">Generate</button>
</form>

<div class="qr-grid grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
  <?php for($i=1;$i<=$count;$i++):
    $label=$prefix.' '.$i;
    $targetUrl=$baseUrl.'/menu.php?table='.rawurlencode($label);
  ?>
  <div data-reveal data-delay="<?=($i%4)*50?>" class="qr-card <?=card('p-5 text-center flex flex-col items-center')?>">
    <img src="<?=BASE?>/assets/images/logo/logo.jpg" class="h-10 w-10 rounded-full object-cover mb-2" alt="">
    <div class="font-display text-lg font-semibold"><?=e($cafeName)?></div>
    <div class="mt-1 rounded-full bg-soft px-3 py-0.5 text-xs font-bold text-[#C978A1]"><?=e($label)?></div>
    <div class="my-4 p-2.5 rounded-2xl bg-white border border-line">
      <div class="qr-box flex items-center justify-center" data-qr="<?=e($targetUrl)?>"></div>
    </div>
    <p class="text-xs font-medium text-ink">Scan to view menu & order</p>
    <p class="text-[10px] text-mute mt-1 break-all"><?=e($targetUrl)?></p>
  </div>
  <?php endfor ?>
</div>

<script src="<?=BASE?>/assets/vendor/qrcode.min.js"></script>
<script>
(function(){
  if(!window.QRCode) return;
  document.querySelectorAll('.qr-box').forEach(function(el){
    new QRCode(el, {
      text: el.dataset.qr,
      width: 164,
      height: 164,
      colorDark: '#352B32',
      colorLight: '#FFFFFF',
      correctLevel: QRCode.CorrectLevel.M
    });
  });
})();
</script>
<?php foot();
