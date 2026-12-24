<?php

return [
    // The store that receives every online order and whose stock is shown. Empty = the public shop is off.
    'store_id' => env('STOREFRONT_STORE_ID'),
    'max_quantity' => 99,
    'max_lines' => 30,
    // Orders one phone number may have waiting at once (spam brake).
    'max_pending_per_phone' => 3,

    // A waiting order holds its goods this long (POS and web cannot sell them); unpaid ones are then cancelled.
    'reservation_hours' => 24,

    // Home delivery: one fee, free from this goods total. VND.
    'delivery_fee' => (int) env('STOREFRONT_DELIVERY_FEE', 20000),
    'free_delivery_from' => (int) env('STOREFRONT_FREE_DELIVERY_FROM', 300000),

    // SePay webhook (automatic confirmation of transfers). Empty = transfers are confirmed by staff only.
    'sepay' => ['api_key' => env('SEPAY_API_KEY')],

    // Bank account for VietQR transfers. Transfer is offered only when bin and account are set.
    'bank' => [
        'bin' => env('STOREFRONT_BANK_BIN'), // 6-digit NAPAS bank code
        'account' => env('STOREFRONT_BANK_ACCOUNT'),
        'name' => env('STOREFRONT_BANK_ACCOUNT_NAME'),
    ],
];
