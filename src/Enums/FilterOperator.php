<?php

declare(strict_types=1);

namespace JG\LaravelAutomaticCrud\Enums;

enum FilterOperator: string
{
    case Eq = 'eq';
    case Neq = 'neq';
    case Gt = 'gt';
    case Gte = 'gte';
    case Lt = 'lt';
    case Lte = 'lte';
    case Like = 'like';
    case In = 'in';
    case Null = 'null';
}
