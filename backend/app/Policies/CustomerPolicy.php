<?php

namespace App\Policies;

/**
 * customers.* permissions (Cashier: view + create at the till; Manager/Owner: all). Other company → 404.
 */
class CustomerPolicy extends CompanyCatalogPolicy
{
    protected string $permission = 'customers';
}
