<?php

namespace App\Services;

use DateTimeImmutable;

/**
 * Reads a bank CSV export into transactions with amounts in whole cents. The bank is recognised
 * by its column names, not by column order, so an extra or moved column does not break it.
 * Any row that cannot be read rejects the whole file: a partial import would give wrong totals.
 */
class BankCsvParser
{
    public const MAX_ROWS = 20000;

    private const BANKS = [
        'ing' => ['datum', 'naam / omschrijving', 'af bij', 'bedrag (eur)'],
        'rabobank' => ['iban/bban', 'munt', 'volgnr', 'datum', 'bedrag'],
    ];

    /**
     * @return array{bank: string, rows: list<array<string, mixed>>}
     *
     * @throws BankImportException
     */
    public function parse(string $bytes): array
    {
        $bytes = preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
        // Older exports are Windows-1252; everything is stored as UTF-8.
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        $records = $this->records($bytes);
        if (count($records) < 2) {
            throw new BankImportException('Dit bestand bevat geen transacties. Kies een CSV-export van je bankrekening.');
        }
        $header = array_map(fn ($name) => preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $name))), array_shift($records));
        $bank = $this->detect($header);
        if (count($records) > self::MAX_ROWS) {
            throw new BankImportException('Dit bestand heeft meer dan '.number_format(self::MAX_ROWS, 0, ',', '.').' regels. Exporteer een kortere periode.');
        }

        $rows = [];
        $errors = [];
        foreach ($records as $index => $record) {
            if (count(array_filter($record, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $line = $index + 2;
            if (count($record) !== count($header)) {
                $errors[] = "Regel $line heeft ".count($record).' kolommen in plaats van '.count($header).'.';
            } else {
                try {
                    $rows[] = $this->{$bank}(array_combine($header, array_map(fn ($value) => trim((string) $value), $record)));
                } catch (BankImportException $e) {
                    $errors[] = "Regel $line: ".$e->getMessage();
                }
            }
            if (count($errors) >= 5) {
                break;
            }
        }
        if ($errors) {
            throw new BankImportException('Dit bestand is niet geïmporteerd, omdat niet elke regel klopt. '.implode(' ', $errors));
        }
        if (! $rows) {
            throw new BankImportException('Dit bestand bevat geen transacties. Kies een CSV-export van je bankrekening.');
        }

        return ['bank' => $bank, 'rows' => $this->fingerprint($bank, $rows)];
    }

    private function records(string $bytes): array
    {
        $firstLine = strtok($bytes, "\r\n") ?: '';
        $counts = [';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delimiter = array_key_first($counts);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        $records = [];
        while (($record = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($record !== [null]) {
                $records[] = $record;
            }
            if (count($records) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($stream);

        return $records;
    }

    private function detect(array $header): string
    {
        foreach (self::BANKS as $bank => $required) {
            if (! array_diff($required, $header)) {
                return $bank;
            }
        }
        throw new BankImportException('We herkennen dit bestand niet. Numico leest nu de CSV-export van ING en Rabobank. Kies bij je bank het formaat CSV en probeer opnieuw.');
    }

    private function ing(array $row): array
    {
        $direction = mb_strtolower($row['af bij']);
        if (! in_array($direction, ['af', 'bij'], true)) {
            throw new BankImportException('"Af Bij" moet Af of Bij zijn.');
        }
        $cents = self::cents($row['bedrag (eur)']);

        return [
            'account_iban' => self::iban($row['rekening'] ?? null),
            'booked_on' => self::date($row['datum']),
            'amount_cents' => $direction === 'af' ? -abs($cents) : abs($cents),
            'currency' => 'EUR',
            'counterparty_name' => self::text($row['naam / omschrijving'], 255),
            'counterparty_iban' => self::iban($row['tegenrekening'] ?? null),
            'description' => self::text($row['mededelingen'] ?? '', 2000),
            'bank_reference' => null,
            // A running balance makes otherwise identical rows unique.
            'balance' => $row['saldo na mutatie'] ?? null,
        ];
    }

    private function rabobank(array $row): array
    {
        $currency = strtoupper($row['munt']);
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new BankImportException('de valuta ontbreekt.');
        }
        $description = implode(' ', array_filter([$row['omschrijving-1'] ?? '', $row['omschrijving-2'] ?? '', $row['omschrijving-3'] ?? ''], 'strlen'));

        return [
            'account_iban' => self::iban($row['iban/bban']),
            'booked_on' => self::date($row['datum']),
            'amount_cents' => self::cents($row['bedrag']),
            'currency' => $currency,
            'counterparty_name' => self::text($row['naam tegenpartij'] ?? '', 255),
            'counterparty_iban' => self::iban($row['tegenrekening iban/bban'] ?? null),
            'description' => self::text($description, 2000),
            'bank_reference' => self::text($row['volgnr'], 100),
            'balance' => $row['saldo na trn'] ?? null,
        ];
    }

    /** Rows get a fingerprint that is the same in every export that contains them. */
    private function fingerprint(string $bank, array $rows): array
    {
        $seen = [];
        foreach ($rows as &$row) {
            if ($bank === 'rabobank' && $row['bank_reference'] && $row['account_iban']) {
                $key = ['rabobank', $row['account_iban'], $row['bank_reference']];
            } else {
                $base = [$bank, $row['account_iban'], $row['booked_on'], $row['amount_cents'], $row['currency'],
                    $row['counterparty_iban'], $row['counterparty_name'], $row['description'], $row['balance']];
                // Two identical payments on one day (two coffees) are two transactions.
                $baseKey = json_encode($base);
                $seen[$baseKey] = ($seen[$baseKey] ?? 0) + 1;
                $key = [...$base, $seen[$baseKey]];
            }
            $row['fingerprint'] = hash('sha256', json_encode($key));
            unset($row['balance']);
        }

        return $rows;
    }

    /** "1.234,56", "-12,34", "+0,99" or "12.34" to whole cents, without floating point. */
    public static function cents(string $value): int
    {
        $value = str_replace([' ', "\u{00A0}"], '', $value);
        if (! preg_match('/^([+-]?)(.+)$/', $value, $parts)) {
            throw new BankImportException('het bedrag ontbreekt.');
        }
        [, $sign, $number] = $parts;
        if (str_contains($number, ',')) {
            $number = str_replace(['.', ','], ['', '.'], $number);
        } elseif (! preg_match('/^\d+\.\d{1,2}$/', $number)) {
            $number = str_replace('.', '', $number);
        }
        if (! preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $number, $match)) {
            throw new BankImportException('het bedrag "'.mb_substr($value, 0, 20).'" is geen geldig bedrag.');
        }
        $cents = (int) $match[1] * 100 + (int) str_pad($match[2] ?? '0', 2, '0');

        return $sign === '-' ? -$cents : $cents;
    }

    private static function date(string $value): string
    {
        foreach (['Ymd', 'Y-m-d', 'd-m-Y', 'd/m/Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value && $date->format('Y') >= 1990 && $date->format('Y') <= 2100) {
                return $date->format('Y-m-d');
            }
        }
        throw new BankImportException('de datum "'.mb_substr($value, 0, 20).'" is niet leesbaar.');
    }

    private static function iban(?string $value): ?string
    {
        $value = strtoupper(preg_replace('/\s+/', '', (string) $value));

        return $value === '' ? null : mb_substr($value, 0, 34);
    }

    private static function text(string $value, int $max): ?string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
