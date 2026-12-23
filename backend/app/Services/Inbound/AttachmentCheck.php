<?php

namespace App\Services\Inbound;

/**
 * Checks a mailed attachment before it may become a receipt. The type comes from the file's own
 * bytes, never from its name or the sender's claim. PDFs with scripts, launch actions or embedded
 * files are refused; Numico only needs the printed receipt.
 */
class AttachmentCheck
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Images this small are logos and icons in a mail signature, not photos of receipts. */
    public const MIN_IMAGE_BYTES = 5 * 1024;

    public const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @return array{0: ?string, 1: ?string} [mime, null] when allowed, [null, reason] when not */
    public static function inspect(string $bytes): array
    {
        $size = strlen($bytes);
        if ($size === 0) {
            return [null, 'empty'];
        }
        if ($size > self::MAX_BYTES) {
            return [null, 'too_large'];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if (! isset(self::TYPES[$mime])) {
            return [null, 'type'];
        }
        if ($mime === 'application/pdf') {
            if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)\b#', $bytes)) {
                return [null, 'unsafe'];
            }
            if (preg_match('#/Encrypt\b#', $bytes)) {
                return [null, 'encrypted'];
            }
        } elseif ($size < self::MIN_IMAGE_BYTES) {
            return [null, 'too_small'];
        }

        return [$mime, null];
    }
}
