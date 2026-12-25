<?php

namespace App\Services;

use Illuminate\Support\Collection;
use ZipArchive;

/** A ZIP with the originals of the given receipts and bonnetjes.csv. */
class ReceiptArchive
{
    /**
     * @param  Collection<int, \App\Models\Receipt>  $receipts  of one user, at most 1001
     * @param  array<string, string>  $extra  more files: name => content
     * @return string path of a temporary file; the caller deletes it
     */
    public static function create(Collection $receipts, array $extra = []): string
    {
        abort_if($receipts->isEmpty(), 422, 'Geen gecontroleerde bonnen in deze periode.');
        abort_if($receipts->count() > 1000, 422, 'Kies een kleinere periode: maximaal 1000 bonnen per export.');
        abort_unless(class_exists(ZipArchive::class), 503, 'ZIP-export is niet beschikbaar op deze server.');

        $disk = ReceiptStorage::disk();
        $local = ReceiptStorage::name() === 'local';
        $bytes = 0;
        $sizes = [];
        foreach ($receipts as $receipt) {
            abort_unless($disk->exists($receipt->path), 409, 'Een origineel bestand ontbreekt. De export is niet gemaakt.');
            $sizes[$receipt->id] = $disk->size($receipt->path);
            $bytes += $sizes[$receipt->id];
        }
        abort_if($bytes > 200 * 1024 * 1024, 422, 'De bestanden zijn samen groter dan 200 MB. Kies een kleinere periode.');

        $path = tempnam(sys_get_temp_dir(), 'numico-export-');
        abort_if($path === false, 503, 'De export kon niet worden gemaakt.');
        $zip = new ZipArchive;
        $opened = false;
        $temporaryFiles = [];
        $csv = fopen('php://temp', 'w+');
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Cannot create export archive');
            }
            $opened = true;
            fwrite($csv, "\xEF\xBB\xBF");
            fputcsv($csv, ['Bonnummer', 'Datum', 'Leverancier', 'Categorie', 'Valuta', 'Totaal inclusief btw', 'Btw op bon', 'Notities', 'Origineel bestand'], ';', '"', '');
            foreach ($receipts as $receipt) {
                $extension = match ($receipt->mime) {
                    'application/pdf' => 'pdf', 'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg',
                };
                $filename = 'bonnen/bon-'.$receipt->id.'.'.$extension;
                if ($local) {
                    $source = $disk->path($receipt->path);
                } else {
                    // ZipArchive needs a local file until close(); stream remote files to disk.
                    $source = tempnam(sys_get_temp_dir(), 'numico-zip-receipt-');
                    if ($source === false) {
                        throw new \RuntimeException('Cannot stage receipt for export');
                    }
                    $temporaryFiles[] = $source;
                    $stream = $disk->readStream($receipt->path);
                    if (! is_resource($stream)) {
                        abort(409, 'Een origineel bestand is niet leesbaar. De export is niet gemaakt.');
                    }
                    try {
                        if (file_put_contents($source, $stream) !== $sizes[$receipt->id]) {
                            abort(409, 'Een origineel bestand kon niet volledig worden gelezen.');
                        }
                    } finally {
                        fclose($stream);
                    }
                }
                if (! $zip->addFile($source, $filename)) {
                    throw new \RuntimeException('Cannot add receipt to export');
                }
                fputcsv($csv, [
                    $receipt->id, $receipt->receipt_date?->format('Y-m-d'),
                    self::text($receipt->vendor), self::text($receipt->category), self::text($receipt->currency),
                    number_format($receipt->total_cents / 100, 2, ',', ''),
                    number_format($receipt->vat_cents / 100, 2, ',', ''),
                    self::text($receipt->notes), $filename,
                ], ';', '"', '');
            }
            rewind($csv);
            if (! $zip->addFromString('bonnetjes.csv', stream_get_contents($csv))) {
                throw new \RuntimeException('Cannot finish export');
            }
            foreach ($extra as $name => $content) {
                if (! $zip->addFromString($name, $content)) {
                    throw new \RuntimeException('Cannot finish export');
                }
            }
            $closed = $zip->close();
            $opened = false;
            if (! $closed) {
                throw new \RuntimeException('Cannot finish export');
            }
        } catch (\Throwable $error) {
            if ($opened) {
                $zip->close();
            }
            @unlink($path);
            throw $error;
        } finally {
            fclose($csv);
            foreach ($temporaryFiles as $temporaryFile) {
                @unlink($temporaryFile);
            }
        }

        return $path;
    }

    /** @param  list<list<string|int|null>>  $rows  the first row holds the headings */
    public static function csv(array $rows): string
    {
        $csv = fopen('php://temp', 'w+');
        fwrite($csv, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($csv, $row, ';', '"', '');
        }
        rewind($csv);
        $content = stream_get_contents($csv);
        fclose($csv);

        return $content;
    }

    public static function amount(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function text(?string $value): string
    {
        $value ??= '';
        // Keep spreadsheet applications from treating user-entered text as a formula.
        return preg_match('/^[\s\x{FEFF}]*[=+@-]/u', $value) || preg_match('/^[\t\r\n]/', $value) ? "'".$value : $value;
    }
}
