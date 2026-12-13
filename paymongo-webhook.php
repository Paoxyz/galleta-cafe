<?php
require 'config/app.php';
header('Content-Type: text/plain; charset=utf-8');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit('Method not allowed.');}
$secret=trim((string)env_cfg('paymongo_webhook_secret',''));
$apiKey=trim((string)env_cfg('paymongo_secret_key',''));
if($secret===''||$apiKey===''){http_response_code(503);exit('Webhook is not configured.');}
$raw=file_get_contents('php://input');
if($raw===false||strlen($raw)>1048576){http_response_code(413);exit('Invalid webhook body.');}
$signature=(string)($_SERVER['HTTP_PAYMONGO_SIGNATURE']??'');
$isTest=strpos($apiKey,'sk_test_')===0;
if(!verify_paymongo_signature($raw,$signature,$secret,$isTest)){http_response_code(401);exit('Invalid webhook signature.');}
try{$payload=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(JsonException $e){http_response_code(400);exit('Invalid JSON payload.');}
$sessionEvent=paymongo_checkout_session_event($payload);
if($sessionEvent===null){http_response_code(200);exit('Event ignored.');}
$orderNo=trim($sessionEvent['reference_number']);
$sessionId=trim($sessionEvent['id']);
if($orderNo===''||$sessionId===''){http_response_code(400);exit('Missing checkout reference.');}
$eventIsTest=!$sessionEvent['livemode'];
if($eventIsTest!==$isTest){http_response_code(400);exit('Payment mode does not match configuration.');}
$paidPayment=null;
foreach($sessionEvent['payments'] as $payment){
  if(($payment['attributes']['status']??'')==='paid'){$paidPayment=$payment;break;}
}
if(!$paidPayment){http_response_code(400);exit('No paid checkout payment was included.');}
try{
  $pdo=db();
  $pdo->beginTransaction();
  $s=$pdo->prepare('SELECT id,gateway_session_id,payment_status,status,total FROM orders WHERE order_no=? FOR UPDATE');
  $s->execute([$orderNo]);
  $order=$s->fetch();
  if(!$order||!hash_equals((string)$order['gateway_session_id'],$sessionId)){
    $pdo->rollBack();http_response_code(200);exit('Unmatched checkout session ignored.');
  }
  if($order['payment_status']==='paid'){$pdo->commit();http_response_code(200);exit('Payment already recorded.');}
  if($order['payment_status']==='refunded'||$order['status']==='cancelled'){
    $pdo->rollBack();error_log('PayMongo payment arrived for cancelled order '.$orderNo.'; manual refund review required.');
    http_response_code(200);exit('Cancelled order payment requires review.');
  }
  $paidAttrs=$paidPayment['attributes']??[];
  $paidAmount=(int)($paidAttrs['amount']??0);
  $expectedAmount=(int)round((float)$order['total']*100);
  if(($paidAttrs['currency']??'')!=='PHP'||$paidAmount!==$expectedAmount){
    $pdo->rollBack();error_log('PayMongo paid amount mismatch for order '.$orderNo.'.');
    http_response_code(400);exit('Paid amount does not match the order.');
  }
  $paymentId=substr((string)($paidPayment['id']??''),0,80);
  if(!record_order_paid($pdo,(int)$order['id'],$paymentId?:null)) throw new RuntimeException('Could not record paid checkout session.');
  $pdo->commit();
  http_response_code(200);echo 'Payment recorded.';
}catch(Throwable $e){
  if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();
  error_log('PayMongo webhook processing failed: '.$e->getMessage());
  http_response_code(500);echo 'Webhook processing failed.';
}
