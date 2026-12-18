<?php

namespace App\Enums;

enum StockMovementType: string
{
    case OPENING = 'OPENING';
    case PURCHASE = 'PURCHASE';
    case SALE = 'SALE';
    case SALE_REVERSAL = 'SALE_REVERSAL';
    case ADJUSTMENT = 'ADJUSTMENT';
}
