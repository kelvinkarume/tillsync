<?php

return [
    'environment' => env('DARAJA_ENVIRONMENT', 'sandbox'),
    'consumer_key' => env('DARAJA_CONSUMER_KEY'),
    'consumer_secret' => env('DARAJA_CONSUMER_SECRET'),
    'c2b_register_path' => env('DARAJA_C2B_REGISTER_PATH', '/mpesa/c2b/v2/registerurl'),
    'response_type' => env('DARAJA_C2B_RESPONSE_TYPE', 'Completed'),
];
