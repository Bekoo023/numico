<?php

namespace App\Services;

use RuntimeException;

/**
 * A failed AI call with a machine-readable reason.
 *
 * The message is always safe to show to the user; provider details are never included.
 * Only "temporary" reasons may be retried. An exhausted quota is never temporary:
 * retrying it costs money and cannot succeed until an administrator tops up the balance.
 */
class AiException extends RuntimeException
{
    public const QUOTA = 'quota';
    public const RATE_LIMIT = 'rate_limit';
    public const TIMEOUT = 'timeout';
    public const PROVIDER = 'provider';
    public const AUTH = 'auth';
    public const NOT_CONFIGURED = 'not_configured';
    public const INVALID_OUTPUT = 'invalid_output';
    public const FILE_MISSING = 'file_missing';

    private const TEMPORARY = [self::RATE_LIMIT, self::TIMEOUT, self::PROVIDER];

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public function isTemporary(): bool
    {
        return in_array($this->reason, self::TEMPORARY, true);
    }

    /** Problems an administrator must fix; the document itself is fine and should wait. */
    public function isConfiguration(): bool
    {
        return in_array($this->reason, [self::QUOTA, self::AUTH, self::NOT_CONFIGURED], true);
    }
}
