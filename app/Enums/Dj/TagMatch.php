<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * How many of the chosen tags a song needs
 */
enum TagMatch: string
{
    use HasLabels;

    case Any = 'any';

    /** One from each category that has any chosen, e.g. (Afro House or Amapiano) and Beach Club */
    case EachKind = 'each_kind';
    case All = 'all';
}
