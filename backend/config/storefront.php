<?php

return [
    // The store that receives every online order and whose stock is shown. Empty = the public shop is off.
    'store_id' => env('STOREFRONT_STORE_ID'),
    'max_quantity' => 99,
    'max_lines' => 30,
    // Orders one phone number may have waiting at once (spam brake).
    'max_pending_per_phone' => 3,
];
