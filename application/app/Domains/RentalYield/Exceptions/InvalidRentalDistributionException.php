<?php

namespace App\Domains\RentalYield\Exceptions;

use Exception;

class InvalidRentalDistributionException extends Exception
{
    public function __construct(string $message = 'Invalid rental distribution parameters or operational state.')
    {
        parent::__construct($message);
    }
}
