<?php

namespace App\Exceptions\Execution;

use RuntimeException;

/**
 * A temporary failure: the node's action certainly did not happen. The
 * message is shown to the user, so it must not contain internal details.
 */
class RetryableNodeException extends RuntimeException
{
    /**
     * @param  int|null  $retryAfter  Wait at least this many seconds.
     * @param  bool  $countsAsAttempt  False when nothing was tried, such as
     *                                 when waiting for our own rate limit.
     */
    public function __construct(
        string $message,
        public readonly ?int $retryAfter = null,
        public readonly bool $countsAsAttempt = true
    ) {
        parent::__construct($message);
    }
}
