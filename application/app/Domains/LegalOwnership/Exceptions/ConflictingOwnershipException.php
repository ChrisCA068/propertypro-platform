<?php

namespace App\Domains\LegalOwnership\Exceptions;

use Exception;

class ConflictingOwnershipException extends Exception
{
    public function __construct(string $message = 'A conflicting ownership record or duplicate certificate allocation was detected.')
    {
        parent::__construct($message);
    }
}
