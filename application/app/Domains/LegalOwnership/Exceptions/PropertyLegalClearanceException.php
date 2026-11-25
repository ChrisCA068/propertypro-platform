<?php

namespace App\Domains\LegalOwnership\Exceptions;

use Exception;

class PropertyLegalClearanceException extends Exception
{
    public function __construct(string $message = 'The property has not completed legal due diligence and is not cleared for fractional sale.')
    {
        parent::__construct($message);
    }
}
