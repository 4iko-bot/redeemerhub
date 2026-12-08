<?php
// includes/hitpay_config.php - HitPay settings. Keep OUT of git (add to .gitignore).
return [
    'api_key'  => getenv('HITPAY_API_KEY') ?: 'test_f2011cc5ba816b1ba2461b46f5f2330c59e095d5e44426dc12280ae09a2ea9ee',
    'salt'     => getenv('HITPAY_SALT')    ?: 'nsjCzH4HR7DpNf9YCUQBnRc1B9rNIkjLhlXFOX6xuPB7NLCJIS3iofJnZ3LGPVE8',
    'base_url' => 'https://api.sandbox.hit-pay.com/v1', // production: https://api.hit-pay.com/v1
    // Public URL of your project (your ngrok URL + project folder). No trailing slash.
    'site_url' => 'https://matron-equation-symphony.ngrok-free.dev/redeemerhub_fromGIT/redeemerhub',
];
