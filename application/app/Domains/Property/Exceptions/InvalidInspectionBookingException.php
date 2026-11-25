<?php

namespace App\Domains\Property\Exceptions;

use Exception;

class InvalidInspectionBookingException extends Exception
{
    public function __construct(string $message = 'Unable to schedule inspection.')
    {
        parent::__construct($message);
    }
}
