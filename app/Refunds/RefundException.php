<?php

namespace App\Refunds;

use RuntimeException;

/** A refund that can't be made. The message is shown to the team. */
class RefundException extends RuntimeException {}
