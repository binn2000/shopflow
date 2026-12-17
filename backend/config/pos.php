<?php

/*
 * POS pricing rules (ADR-019). Shared with the app via GET /api/v1/pos/config.
 */
return [
    // VAT rates allowed on products, whole percent. Prices are VAT-inclusive.
    'vat_rates' => [0, 5, 8, 10],

    // Without orders.discount_override a discount may be at most this % of the discounted base
    // (line gross for a line discount, subtotal after line discounts for an order discount).
    'cashier_max_discount_percent' => (int) env('POS_CASHIER_MAX_DISCOUNT_PERCENT', 10),

    // When true, a sale with a cash payment needs an open cash shift at the store (ADR-031).
    'require_open_shift' => (bool) env('POS_REQUIRE_OPEN_SHIFT', false),

    // Manager approval for a larger discount is valid this many minutes.
    'discount_approval_ttl_minutes' => 30,
];
