<?php

namespace App\Team;

use RuntimeException;

/** A team change that isn't allowed. The message is shown to the owner. */
class TeamException extends RuntimeException {}
