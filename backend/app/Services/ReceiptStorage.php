<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

final class ReceiptStorage
{
    public static function name(): string
    {
        $name = config('numico.receipts.disk');
        if (! in_array($name, ['local', 's3'], true)) {
            throw new InvalidArgumentException('RECEIPTS_DISK must be local or s3.');
        }

        return $name;
    }

    /** @return array<string, string> */
    public static function writeOptions(): array
    {
        $options = ['visibility' => 'private'];
        if (self::name() === 's3' && config('numico.receipts.s3_bucket_owner_enforced')) {
            $options['ACL'] = 'bucket-owner-full-control';
        }

        return $options;
    }

    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(self::name());
    }
}
