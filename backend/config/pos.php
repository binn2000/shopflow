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

    // Offline sales (ADR-035): the till limits itself (see GET /pos/config); the server only refuses a sale
    // older than this many days, which no till should still be holding.
    'offline_max_age_days' => (int) env('POS_OFFLINE_MAX_AGE_DAYS', 7),
    'offline_max_hours' => 72,
    'offline_max_orders' => 200,

    // Manager approval for a larger discount is valid this many minutes.
    'discount_approval_ttl_minutes' => 30,
];
