<?php

namespace App\Domains\LegalOwnership\Exceptions;

use Exception;

class OwnershipAllocationExceededException extends Exception
{
    public function __construct(string $message = 'The requested allocation exceeds the 100% total recognized legal ownership limit for this property.')
    {
        parent::__construct($message);
    }
}
