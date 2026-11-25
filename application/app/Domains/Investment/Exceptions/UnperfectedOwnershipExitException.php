<?php

namespace App\Domains\Investment\Exceptions;

use Exception;

class UnperfectedOwnershipExitException extends Exception
{
    public function __construct(string $message = 'Cannot execute property exit liquidation: unperfected or pending ownership allocations exist.')
    {
        parent::__construct($message);
    }
}
