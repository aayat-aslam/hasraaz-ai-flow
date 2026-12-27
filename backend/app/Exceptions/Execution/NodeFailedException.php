<?php

namespace App\Exceptions\Execution;

use RuntimeException;

/**
 * A permanent node failure. The message is shown to the user, so it
 * must not contain internal details.
 */
class NodeFailedException extends RuntimeException
{
}
