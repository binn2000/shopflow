<?php

namespace App\Enums;

/** Cash put into the drawer (pay in: e.g. extra change) or taken out of it (pay out: e.g. a bank deposit). */
enum CashMovementType: string
{
    case PayIn = 'pay_in';
    case PayOut = 'pay_out';
}
