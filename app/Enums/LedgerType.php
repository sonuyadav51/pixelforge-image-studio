<?php

namespace App\Enums;

enum LedgerType: string
{
    case Welcome = 'welcome';   // free starting credit
    case Purchase = 'purchase'; // "Buy credits" (fake payment)
    case Hold = 'hold';         // reserve the maximum estimate on submit
    case Release = 'release';   // give the hold back when the generation ends
    case Charge = 'charge';     // the actual cost of a succeeded generation
}
