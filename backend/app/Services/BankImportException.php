<?php

namespace App\Services;

use RuntimeException;

/** A bank file that cannot be imported. The message is shown to the user as is. */
class BankImportException extends RuntimeException {}
