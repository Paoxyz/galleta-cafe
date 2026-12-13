<?php
// Copy this file to config/env.php and adjust for your environment.
// config/env.php is loaded automatically if present.
return [
  'base' => '/galleta-cafe',
  'app_url' => '', // Public HTTPS origin + base path required for live email and PayMongo
  'db_host' => 'localhost',
  'db_name' => 'pink_cafe_db',
  'db_user' => 'root',
  'db_pass' => '',
  'env' => 'local', // set to 'production' on live servers

  // Optional SMTP email settings (used for password resets)
  'smtp_host' => '',
  'smtp_port' => 587,
  'smtp_encryption' => 'tls', // tls, ssl, or none
  'smtp_user' => '',
  'smtp_pass' => '',
  'smtp_from' => 'no-reply@galleta.cafe',
  'smtp_from_name' => 'Galleta Café',

  // Optional PayMongo Checkout API (leave empty to use manual reference verification)
  'paymongo_secret_key' => '',
  'paymongo_webhook_secret' => '',
  'paymongo_payment_method_types' => ['gcash', 'card', 'qrph'],
];
