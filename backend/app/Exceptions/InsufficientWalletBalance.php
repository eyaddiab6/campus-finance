<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientWalletBalance extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Your wallet balance is too low for this order.');
    }
}
