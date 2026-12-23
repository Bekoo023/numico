<?php

namespace App\Services;

use DateTimeImmutable;

/**
 * Reads a bank export into transactions with amounts in whole cents. A CSV is recognised by its
 * column names, not by column order, so an extra or moved column does not break it. The ABN AMRO
 * TXT export has no header and is recognised by its fixed layout instead.
 * Any row that cannot be read rejects the whole file: a partial import would give wrong totals.
 */
class BankCsvParser
{
    public const MAX_ROWS = 20000;

    private const BANKS = [
        'ing' => ['datum', 'naam / omschrijving', 'af bij', 'bedrag (eur)'],
        'rabobank' => ['iban/bban', 'munt', 'volgnr', 'datum', 'bedrag'],
        'revolut' => ['type', 'product', 'startdatum', 'datum voltooid', 'beschrijving', 'bedrag', 'kosten', 'valuta', 'status'],
    ];

    // Revolut writes the header in the app's language; English names map to the Dutch ones.
    private const REVOLUT_ENGLISH = [
        'started date' => 'startdatum', 'completed date' => 'datum voltooid', 'description' => 'beschrijving',
        'amount' => 'bedrag', 'fee' => 'kosten', 'currency' => 'valuta', 'state' => 'status', 'balance' => 'saldo',
    ];

    // Only these Revolut states moved money; pending, declined and reverted payments did not.
    private const REVOLUT_DONE = ['voltooid', 'completed'];

    // ABN AMRO TXT: account, currency, date, opening balance, closing balance, value date, amount, description.
    private const ABN_COLUMNS = ['rekening', 'munt', 'datum', 'beginsaldo', 'eindsaldo', 'rentedatum', 'bedrag', 'omschrijving'];

    private const UNKNOWN = 'We herkennen dit bestand niet. Numico leest nu de exports van ING, Rabobank en Revolut (CSV) en ABN AMRO (TXT). Kies bij je bank een van die formaten en probeer opnieuw.';

    /**
     * @return array{bank: string, rows: list<array<string, mixed>>, skipped: int}
     *
     * @throws BankImportException
     */
    public function parse(string $bytes): array
    {
        if (str_contains($bytes, "\0")) {
            throw new BankImportException(self::UNKNOWN);
        }
        $bytes = preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
        // Older exports are Windows-1252; everything is stored as UTF-8.
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        $firstLine = strtok($bytes, "\r\n") ?: '';
        if ($this->looksLikeAbnAmro($firstLine)) {
            [$bank, $header, $records, $firstDataLine] = ['abnamro', self::ABN_COLUMNS, $this->tabLines($bytes), 1];
        } else {
            $records = $this->records($bytes, $firstLine);
            if (count($records) < 2) {
                throw new BankImportException(count($records) ? 'Dit bestand bevat geen transacties. Kies een export van je bankrekening.' : self::UNKNOWN);
            }
            $header = array_map(fn ($name) => preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $name))), array_shift($records));
            $header = array_map(fn ($name) => self::REVOLUT_ENGLISH[$name] ?? $name, $header);
            $bank = $this->detect($header);
            $firstDataLine = 2;
        }
        if (count($records) > self::MAX_ROWS) {
            throw new BankImportException('Dit bestand heeft meer dan '.number_format(self::MAX_ROWS, 0, ',', '.').' regels. Exporteer een kortere periode.');
        }

        $rows = [];
        $errors = [];
        $skipped = 0;
        foreach ($records as $index => $record) {
            if (count(array_filter($record, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $line = $index + $firstDataLine;
            if (count($record) !== count($header)) {
                $errors[] = "Regel $line heeft ".count($record).' kolommen in plaats van '.count($header).'.';
            } else {
                try {
                    $read = $this->{$bank}(array_combine($header, array_map(fn ($value) => trim((string) $value), $record)));
                    $read ? array_push($rows, ...$read) : $skipped++;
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
            throw new BankImportException($skipped
                ? 'Dit bestand bevat geen voltooide transacties. Betalingen die nog in behandeling zijn, kun je later importeren.'
                : 'Dit bestand bevat geen transacties. Kies een export van je bankrekening.');
        }

        return ['bank' => $bank, 'rows' => $this->fingerprint($bank, $rows), 'skipped' => $skipped];
    }

    private function records(string $bytes, string $firstLine): array
    {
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

    private function looksLikeAbnAmro(string $firstLine): bool
    {
        $fields = explode("\t", $firstLine);

        return count($fields) === count(self::ABN_COLUMNS) && preg_match('/^[A-Z]{3}$/', trim($fields[1])) && preg_match('/^\d{8}$/', trim($fields[2]));
    }

    /** ABN AMRO TXT is split on tabs only: its descriptions may contain quotes, which are not field delimiters. */
    private function tabLines(string $bytes): array
    {
        $records = [];
        foreach (preg_split('/\r\n|\n|\r/', $bytes) as $line) {
            if (trim($line) !== '') {
                $records[] = explode("\t", $line);
            }
            if (count($records) > self::MAX_ROWS) {
                break;
            }
        }

        return $records;
    }

    private function detect(array $header): string
    {
        foreach (self::BANKS as $bank => $required) {
            if (! array_diff($required, $header)) {
                return $bank;
            }
        }
        throw new BankImportException(self::UNKNOWN);
    }

    private function ing(array $row): array
    {
        $direction = mb_strtolower($row['af bij']);
        if (! in_array($direction, ['af', 'bij'], true)) {
            throw new BankImportException('"Af Bij" moet Af of Bij zijn.');
        }
        $cents = self::cents($row['bedrag (eur)']);

        return [[
            'account_iban' => self::iban($row['rekening'] ?? null),
            'booked_on' => self::date($row['datum']),
            'amount_cents' => $direction === 'af' ? -abs($cents) : abs($cents),
            'currency' => 'EUR',
            'counterparty_name' => self::text($row['naam / omschrijving'], 255),
            'counterparty_iban' => self::iban($row['tegenrekening'] ?? null),
            'description' => self::text($row['mededelingen'] ?? '', 2000),
            'bank_reference' => null,
            // A running balance makes otherwise identical rows unique.
            'extra' => $row['saldo na mutatie'] ?? null,
        ]];
    }

    private function rabobank(array $row): array
    {
        $description = implode(' ', array_filter([$row['omschrijving-1'] ?? '', $row['omschrijving-2'] ?? '', $row['omschrijving-3'] ?? ''], 'strlen'));

        return [[
            'account_iban' => self::iban($row['iban/bban']),
            'booked_on' => self::date($row['datum']),
            'amount_cents' => self::cents($row['bedrag']),
            'currency' => self::currency($row['munt']),
            'counterparty_name' => self::text($row['naam tegenpartij'] ?? '', 255),
            'counterparty_iban' => self::iban($row['tegenrekening iban/bban'] ?? null),
            'description' => self::text($description, 2000),
            'bank_reference' => self::text($row['volgnr'], 100),
            'extra' => $row['saldo na trn'] ?? null,
        ]];
    }

    /** A fee becomes its own outgoing transaction, so the receipt amount and the bank fee stay apart. */
    private function revolut(array $row): array
    {
        if (! in_array(mb_strtolower($row['status']), self::REVOLUT_DONE, true)) {
            return [];
        }
        $date = self::date($row['datum voltooid'] !== '' ? $row['datum voltooid'] : $row['startdatum']);
        $currency = self::currency($row['valuta']);
        // Start and completion time to the second, product and balance tell transactions apart.
        $extra = implode('|', [$row['product'], $row['startdatum'], $row['datum voltooid'], $row['saldo'] ?? '']);
        $base = ['account_iban' => null, 'booked_on' => $date, 'currency' => $currency, 'counterparty_iban' => null, 'bank_reference' => null];
        $name = self::text($row['beschrijving'], 255);
        $rows = [$base + [
            'amount_cents' => self::cents($row['bedrag']),
            'counterparty_name' => $name,
            'description' => self::text(trim($row['type'].' · '.$row['product'], ' ·'), 2000),
            'extra' => $extra,
        ]];
        $fee = $row['kosten'] === '' ? 0 : self::cents($row['kosten']);
        if ($fee !== 0) {
            $rows[] = $base + ['amount_cents' => -abs($fee), 'counterparty_name' => 'Revolut', 'description' => self::text('Kosten voor '.$name, 2000), 'extra' => $extra.'|kosten'];
        }

        return $rows;
    }

    private function abnamro(array $row): array
    {
        $description = self::text($row['omschrijving'], 2000);
        [$name, $iban] = self::abnCounterparty((string) $description);

        return [[
            'account_iban' => self::iban($row['rekening']),
            'booked_on' => self::date($row['datum']),
            'amount_cents' => self::cents($row['bedrag']),
            'currency' => self::currency($row['munt']),
            'counterparty_name' => $name,
            'counterparty_iban' => $iban,
            'description' => $description,
            'bank_reference' => null,
            // The closing balance after each booking makes otherwise identical rows unique.
            'extra' => $row['beginsaldo'].'|'.$row['eindsaldo'],
        ]];
    }

    /** Name and IBAN from the two description styles ABN AMRO uses for transfers; card payments keep only the description. */
    private static function abnCounterparty(string $description): array
    {
        if (str_starts_with($description, '/')) {
            preg_match('#/NAME/([^/]*)#', $description, $name);
            preg_match('#/IBAN/([^/]*)#', $description, $iban);
        } else {
            preg_match('/Naam: (.+?)(?= (?:Omschrijving|Kenmerk|Machtiging|Incassant|Betalingskenm\.|IBAN|BIC): |$)/', $description, $name);
            preg_match('/IBAN: (\S+)/', $description, $iban);
        }

        return [self::text($name[1] ?? '', 255), self::iban($iban[1] ?? null)];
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
                    $row['counterparty_iban'], $row['counterparty_name'], $row['description'], $row['extra']];
                // Two identical payments on one day (two coffees) are two transactions.
                $baseKey = json_encode($base);
                $seen[$baseKey] = ($seen[$baseKey] ?? 0) + 1;
                $key = [...$base, $seen[$baseKey]];
            }
            $row['fingerprint'] = hash('sha256', json_encode($key));
            unset($row['extra']);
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

    private static function currency(string $value): string
    {
        $currency = strtoupper(trim($value));
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new BankImportException('de valuta ontbreekt.');
        }

        return $currency;
    }

    private static function date(string $value): string
    {
        foreach (['Ymd', 'Y-m-d', 'd-m-Y', 'd/m/Y', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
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
