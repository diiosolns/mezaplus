<?php

namespace App\Enums;

enum ContactInquiryStatus: string
{
    case New = 'new';
    case Handled = 'handled';
}
