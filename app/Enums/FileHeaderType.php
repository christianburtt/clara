<?php

namespace App\Enums;

enum FileHeaderType: string
{
    case OTHER = 'other';
    case STRING = 'string';
    case NUMBER = 'number';
    case DATE = 'date';

}
