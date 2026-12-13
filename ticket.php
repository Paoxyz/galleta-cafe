<?php
require 'config/app.php';
$order=trim((string)($_GET['order']??''));
$token=trim((string)($_GET['token']??''));
if(!$order){ http_response_code(400); exit('Order ID is required.'); }
$s=db()->prepare('SELECT o.*,u.name customer FROM orders o LEFT JOIN users u ON u.id=o.customer_id WHERE o.order_no=? LIMIT 1');
$s->execute([$order]);
$o=$s->fetch();
if(!$o){ http_response_code(404); exit('Order not found.'); }

$u=user();
$allowed=false;
if($u && (in_array($u['role'],['admin','server'],true) || (int)$o['customer_id']===(int)$u['id'])) $allowed=true;
elseif($token && $o['lookup_token'] && hash_equals($o['lookup_token'],$token)) $allowed=true;
elseif(!empty($_SESSION['guest_orders'][$o['order_no']]) && $o['lookup_token'] && hash_equals($o['lookup_token'],$_SESSION['guest_orders'][$o['order_no']])) $allowed=true;

if(!$allowed){ http_response_code(403); exit('Valid order tracking link or account login required.'); }

$i=db()->prepare('SELECT * FROM order_items WHERE order_id=?');
$i->execute([$o['id']]);
$items=$i->fetchAll();
$nickname=order_display_name($o);
$cafeName=strtoupper((string)setting('cafe_name','Galleta Café'));
$safe=preg_replace('/[^A-Za-z0-9_-]/','',$o['order_no']);

header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="galleta-ticket-'.$safe.'.txt"');
echo $cafeName."\n";
echo "ORDER TICKET\n\n";
echo "Order ID: ".$o['order_no']."\n";
echo "Nickname: ".$nickname."\n";
echo "Status: ".ucwords(str_replace('_',' ',$o['status']))."\n";
echo "Order type: ".$o['order_type'].(!empty($o['table_no']) ? ' ('.$o['table_no'].')' : '')."\n";
if(!empty($o['delivery_address'])) echo "Delivery address: ".$o['delivery_address']."\n";
if(!empty($o['rider_name'])) echo "Rider: ".$o['rider_name']."\n";
if(!empty($o['pickup_time'])) echo "Requested time: ".$o['pickup_time']."\n";
echo "Payment: ".$o['payment_method']." (".$o['payment_status'].")".(!empty($o['payment_ref']) ? ' · Ref: '.$o['payment_ref'] : '')."\n";
echo "Date: ".date('M j, Y g:i A',strtotime($o['created_at']))."\n\n";
echo "ITEMS\n";
foreach($items as $x){
  echo $x['qty']." x ".$x['product_name']." - ".money($x['price']*$x['qty'])."\n";
  if(!empty($x['options_text'])) echo "   (".$x['options_text'].")\n";
}
echo "\nSubtotal: ".money($o['subtotal'])."\n";
if((float)$o['discount']>0) echo "Discount (".($o['promo_code']?:'Promo').(!empty($o['points_redeemed'])?' + '.$o['points_redeemed'].' pts':'')."): -".money($o['discount'])."\n";
if((float)$o['service_charge']>0) echo "Service charge: ".money($o['service_charge'])."\n";
if((float)$o['tax']>0) echo "Tax: ".money($o['tax'])."\n";
if((float)($o['delivery_fee']??0)>0) echo "Delivery fee: ".money($o['delivery_fee'])."\n";
echo "TOTAL: ".money($o['total'])."\n";
$cleanNotes=order_clean_notes($o);
if($cleanNotes!=='') echo "\nNotes: ".$cleanNotes."\n";
echo "\nPresent this ticket or provide the Order ID at the counter.\n";
