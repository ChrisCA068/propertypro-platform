<?php

namespace App\Domains\LegalOwnership\Exceptions;

use Exception;

class OwnershipNotTransferableException extends Exception
{
    public function __construct(string $message = 'The target ownership record is not in a legally confirmed status and cannot be transferred.')
    {
        parent::__construct($message);
    }
}
