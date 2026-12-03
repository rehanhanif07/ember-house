<?php

namespace App\Customers;

use RuntimeException;

/** Something that can't be done to a customer account. The message is shown as it is. */
class CustomerException extends RuntimeException {}
