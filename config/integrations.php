<?php

function absolute_app_url(string $path): string {
  $configured=trim((string)env_cfg('app_url',''));
  if($configured!=='') return rtrim($configured,'/').'/'.ltrim($path,'/');
  if(APP_ENV!=='local') throw new RuntimeException('Set app_url to the public HTTPS address of the café site.');
  $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
  $host=(string)($_SERVER['HTTP_HOST']??'localhost');
  return $scheme.'://'.$host.rtrim(BASE,'/').'/'.ltrim($path,'/');
}

function send_password_reset_email(string $email,string $resetUrl): void {
  $host=trim((string)env_cfg('smtp_host',''));
  if($host==='') throw new RuntimeException('SMTP is not configured.');
  if(strpos($resetUrl,'https://')!==0) throw new RuntimeException('Password reset email requires a public HTTPS app_url.');
  $autoload=dirname(__DIR__).'/vendor/autoload.php';
  if(!is_file($autoload)) throw new RuntimeException('PHPMailer is not installed; run composer install.');
  require_once $autoload;
  if(!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) throw new RuntimeException('PHPMailer autoloader is unavailable.');

  $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
  $encryption=strtolower(trim((string)env_cfg('smtp_encryption','tls')));
  if(!in_array($encryption,['tls','ssl','none'],true)) throw new RuntimeException('SMTP encryption must be tls, ssl, or none.');
  $mail->isSMTP();
  $mail->Host=$host;
  $mail->Port=(int)env_cfg('smtp_port',587);
  $mail->SMTPAuth=trim((string)env_cfg('smtp_user',''))!=='';
  if($mail->SMTPAuth){
    $mail->Username=(string)env_cfg('smtp_user','');
    $mail->Password=(string)env_cfg('smtp_pass','');
  }
  $mail->SMTPSecure=$encryption==='ssl'
    ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
    : ($encryption==='tls' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
  $mail->SMTPAutoTLS=$encryption==='tls';
  $mail->Timeout=15;
  $mail->CharSet='UTF-8';
  $mail->setFrom((string)env_cfg('smtp_from','no-reply@galleta.cafe'),(string)env_cfg('smtp_from_name','Galleta Café'));
  $mail->addAddress($email);
  $mail->isHTML(true);
  $mail->Subject='Reset your Galleta Café password';
  $safeUrl=htmlspecialchars($resetUrl,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $mail->Body='<p>We received a request to reset your Galleta Café password.</p><p><a href="'.$safeUrl.'">Reset your password</a></p><p>This link expires in 30 minutes. If you did not request a reset, you can ignore this email.</p>';
  $mail->AltBody="Reset your Galleta Café password using this link (valid for 30 minutes):\n".$resetUrl."\n\nIf you did not request a reset, ignore this email.";
  $mail->send();
}

function paymongo_is_configured(): bool {
  $secret=trim((string)env_cfg('paymongo_secret_key',''));
  $webhook=trim((string)env_cfg('paymongo_webhook_secret',''));
  $appUrl=trim((string)env_cfg('app_url',''));
  $parts=$appUrl!==''?parse_url($appUrl):false;
  $validAppUrl=is_array($parts)
    &&strtolower((string)($parts['scheme']??''))==='https'
    &&!empty($parts['host'])
    &&!isset($parts['user'])
    &&!isset($parts['pass'])
    &&!isset($parts['query'])
    &&!isset($parts['fragment']);
  return ($secret!==''&&$webhook!==''&&$validAppUrl
    &&(strpos($secret,'sk_test_')===0||strpos($secret,'sk_live_')===0)
    &&function_exists('curl_init'));
}

function paymongo_method_types(string $method): array {
  $selected=strtolower(trim($method));
  $configured=env_cfg('paymongo_payment_method_types',['gcash','card','qrph']);
  if(!is_array($configured)) return [];
  $configured=array_values(array_intersect($configured,['gcash','card','qrph']));
  foreach(['gcash','card','qrph'] as $type){
    if(strpos($selected,$type)!==false) return in_array($type,$configured,true)?[$type]:[];
  }
  return [];
}

function paymongo_create_checkout(PDO $pdo,int $orderId): array {
  $secret=trim((string)env_cfg('paymongo_secret_key',''));
  if(!paymongo_is_configured()) throw new RuntimeException('PayMongo requires API and webhook keys, cURL, and a public HTTPS app_url.');
  if(strtoupper((string)setting('currency','PHP'))!=='PHP') throw new RuntimeException('PayMongo Checkout currently requires PHP as the store currency.');

  $s=$pdo->prepare('SELECT order_no,total,payment_method FROM orders WHERE id=? LIMIT 1');
  $s->execute([$orderId]);
  $order=$s->fetch();
  if(!$order) throw new RuntimeException('Order not found for PayMongo Checkout.');
  $methodTypes=paymongo_method_types((string)$order['payment_method']);
  if(!$methodTypes) throw new RuntimeException('No supported PayMongo payment method is configured for this order.');
  $amount=(int)round((float)$order['total']*100);
  if($amount<100) throw new RuntimeException('PayMongo Checkout requires an order total of at least PHP 1.00.');

  $query='order='.rawurlencode((string)$order['order_no']);
  $successUrl=absolute_app_url('/payment-return.php?'.$query);
  $cancelUrl=absolute_app_url('/payment-return.php?'.$query.'&cancel=1');
  if(strpos($successUrl,'https://')!==0) throw new RuntimeException('PayMongo Checkout requires app_url to use public HTTPS.');
  $payload=['data'=>['attributes'=>[
    'line_items'=>[['name'=>'Galleta Café order '.$order['order_no'],'amount'=>$amount,'currency'=>'PHP','quantity'=>1]],
    'payment_method_types'=>$methodTypes,
    'success_url'=>$successUrl,
    'cancel_url'=>$cancelUrl,
    'reference_number'=>(string)$order['order_no'],
    'metadata'=>['order_no'=>(string)$order['order_no']],
  ]]];
  try{$encodedPayload=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}catch(JsonException $e){
    throw new RuntimeException('Could not prepare the online payment request. Please retry or choose another payment method.');
  }
  $ch=curl_init('https://api.paymongo.com/v2/checkout_sessions');
  if($ch===false) throw new RuntimeException('Could not initialize the online payment request.');
  curl_setopt_array($ch,[
    CURLOPT_POST=>true,
    CURLOPT_RETURNTRANSFER=>true,
    CURLOPT_CONNECTTIMEOUT=>8,
    CURLOPT_TIMEOUT=>20,
    CURLOPT_HTTPHEADER=>[
      'Authorization: Basic '.base64_encode($secret.':'),
      'Content-Type: application/json',
      'Accept: application/json',
    ],
    CURLOPT_POSTFIELDS=>$encodedPayload,
  ]);
  $body=curl_exec($ch);
  $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
  $curlError=curl_error($ch);
  curl_close($ch);
  if($body===false||$status<200||$status>=300){
    error_log('PayMongo Checkout request failed (HTTP '.$status.'): '.substr($curlError,0,300));
    throw new RuntimeException('Could not start online payment. Your order was not submitted; please retry or choose another payment method.');
  }
  try{$response=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);}catch(JsonException $e){
    error_log('PayMongo Checkout returned invalid JSON.');
    throw new RuntimeException('Could not start online payment. Please retry or choose another payment method.');
  }
  $sessionId=(string)($response['data']['id']??'');
  $checkoutUrl=(string)($response['data']['attributes']['checkout_url']??'');
  if($sessionId===''||!filter_var($checkoutUrl,FILTER_VALIDATE_URL)||strpos($checkoutUrl,'https://checkout.paymongo.com/')!==0){
    error_log('PayMongo Checkout response was missing a valid session ID or checkout URL.');
    throw new RuntimeException('Could not start online payment. Please retry or choose another payment method.');
  }
  $pdo->prepare('UPDATE orders SET gateway_session_id=? WHERE id=?')->execute([$sessionId,$orderId]);
  return ['id'=>$sessionId,'url'=>$checkoutUrl];
}

function verify_paymongo_signature(string $rawBody,string $header,string $secret,bool $testMode): bool {
  $parts=[];
  foreach(preg_split('/[;,\\s]+/',$header) as $part){
    if(strpos($part,'=')!==false){[$key,$value]=explode('=',$part,2);$parts[trim($key)]=trim($value);}
  }
  $timestamp=$parts['t']??'';
  $provided=$parts[$testMode?'te':'li']??'';
  if($timestamp===''||$provided===''||!ctype_digit($timestamp)) return false;
  if(abs(time()-(int)$timestamp)>300) return false;
  $expected=hash_hmac('sha256',$timestamp.'.'.$rawBody,$secret);
  return hash_equals($expected,$provided);
}

function paymongo_checkout_session_event(array $payload): ?array {
  $event=$payload['data']['attributes']??null;
  if(!is_array($event)||($event['type']??'')!=='checkout_session.payment.paid') return null;
  $session=$event['data']??null;
  if(!is_array($session)) return null;
  $attributes=$session['attributes']??[];
  if(!is_array($attributes)) return null;
  return [
    'id'=>(string)($session['id']??''),
    'reference_number'=>(string)($attributes['reference_number']??''),
    'livemode'=>(bool)($event['livemode']??false),
    'payments'=>is_array($attributes['payments']??null)?$attributes['payments']:[],
  ];
}
