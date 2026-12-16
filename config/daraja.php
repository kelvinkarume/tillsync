<?php

return [
    'environment' => env('DARAJA_ENVIRONMENT', 'sandbox'),
    'consumer_key' => env('DARAJA_CONSUMER_KEY'),
    'consumer_secret' => env('DARAJA_CONSUMER_SECRET'),
    'stk_shortcode' => env('DARAJA_STK_SHORTCODE'),
    'stk_passkey' => env('DARAJA_STK_PASSKEY'),
    'stk_transaction_type' => env('DARAJA_STK_TRANSACTION_TYPE', 'CustomerPayBillOnline'),
    'stk_process_path' => env('DARAJA_STK_PROCESS_PATH', '/mpesa/stkpush/v1/processrequest'),
    'c2b_register_path' => env('DARAJA_C2B_REGISTER_PATH', '/mpesa/c2b/v2/registerurl'),
    'response_type' => env('DARAJA_C2B_RESPONSE_TYPE', 'Completed'),
];
