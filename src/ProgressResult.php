<?php

declare(strict_types=1);

namespace App;

enum ProgressResult: string
{
    case Updated = 'updated';
    case Duplicate = 'duplicate';
    case OperationNotFound = 'operation_not_found';
}
