<?php

namespace App\Services\Inbound;

use RuntimeException;

/** Resend answered with a client error: retrying the same request will not help. */
class ResendRefused extends RuntimeException
{
}
