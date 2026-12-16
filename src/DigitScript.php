<?php

declare(strict_types=1);

namespace Eram\Daynum;

/**
 * Unicode numeral scripts supported for formatting and digit transliteration.
 */
enum DigitScript: string
{
    case Latin   = 'latn';
    case Persian = 'persian';
    case Arabic  = 'arab';
}
