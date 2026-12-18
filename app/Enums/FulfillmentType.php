<?php

namespace App\Enums;

enum FulfillmentType: string
{
    case STANDARD = 'STANDARD';
    case KIRIM = 'KIRIM';
    case TITIP = 'TITIP';
}
