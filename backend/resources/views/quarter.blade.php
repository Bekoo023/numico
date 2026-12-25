@php
    $money = fn ($cents, $currency) => ($cents < 0 ? '-' : '').($currency === 'EUR' ? '€' : $currency).' '.number_format(abs($cents) / 100, 2, ',', '.');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y') : 'geen datum';
    $missing = $payments->where('package_status', 'Bon mist');
@endphp
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $summary['label'] }}</title>
<style>
body { font: 15px/1.5 system-ui, sans-serif; color: #1c2430; max-width: 860px; margin: 32px auto; padding: 0 20px; }
h1 { margin-bottom: 4px; } h2 { margin-top: 32px; font-size: 18px; }
table { width: 100%; border-collapse: collapse; } th, td { text-align: left; padding: 7px 8px; border-bottom: 1px solid #dde3ea; vertical-align: top; }
.n { text-align: right; white-space: nowrap; } .m { color: #5b6675; }
</style>
</head>
<body>
<h1>{{ $summary['label'] }}</h1>
<p class="m">{{ $user->bedrijfsnaam ?: trim($user->voornaam.' '.$user->achternaam) }}@if ($user->kvk_nummer) · KVK {{ $user->kvk_nummer }}@endif<br>
{{ $date($summary['from']) }} t/m {{ $date($summary['to']) }} · gemaakt op {{ now('Europe/Amsterdam')->format('d-m-Y') }} met Numico</p>
@unless ($summary['ended'])<p><strong>Let op: dit kwartaal is nog niet afgelopen.</strong></p>@endunless

<h2>Uitgaven en btw</h2>
<table><thead><tr><th>Categorie</th><th class="n">Bonnen</th><th class="n">Exclusief btw</th><th class="n">Btw op bonnen</th><th class="n">Inclusief btw</th></tr></thead><tbody>
@foreach ($categories as $row)
<tr><td>{{ $row->category }}</td><td class="n">{{ $row->receipts }}</td><td class="n">{{ $money($row->total_cents - $row->vat_cents, $row->currency) }}</td><td class="n">{{ $money($row->vat_cents, $row->currency) }}</td><td class="n">{{ $money($row->total_cents, $row->currency) }}</td></tr>
@endforeach
@foreach ($summary['currencies'] as $row)
<tr><td><strong>Totaal {{ $row['currency'] }}</strong></td><td class="n"><strong>{{ $row['count'] }}</strong></td><td class="n"><strong>{{ $money($row['total_cents'] - $row['vat_cents'], $row['currency']) }}</strong></td><td class="n"><strong>{{ $money($row['vat_cents'], $row['currency']) }}</strong></td><td class="n"><strong>{{ $money($row['total_cents'], $row['currency']) }}</strong></td></tr>
@endforeach
</tbody></table>
<p class="m">Dit is de btw zoals die op de bonnen staat. Of die aftrekbaar is, is hier niet beoordeeld. Omzet zit niet in dit overzicht.</p>

<h2>Betalingen waarvan de bon mist ({{ $missing->count() }})</h2>
@if (! $summary['bank_until'])
<p>Niet gecontroleerd: er zijn geen bankgegevens van dit kwartaal geïmporteerd.</p>
@else
<p class="m">De laatste geïmporteerde bankbetaling in dit kwartaal is van {{ $date($summary['bank_until']) }}. Alle betalingen zonder gekoppelde bon, ook die waarvoor volgens de ondernemer geen bon nodig is, staan in betalingen-zonder-bon.csv.</p>
@if ($missing->isNotEmpty())
<table><thead><tr><th>Datum</th><th>Naam</th><th class="n">Bedrag</th></tr></thead><tbody>
@foreach ($missing as $payment)
<tr><td>{{ $date($payment->booked_on) }}</td><td>{{ $payment->counterparty_name ?: $payment->description }}</td><td class="n">{{ $money(-$payment->amount_cents, $payment->currency) }}</td></tr>
@endforeach
</tbody></table>
@endif
@endif

@if ($summary['open'])
<h2>Bonnen die nog niet gecontroleerd zijn ({{ $summary['open'] }})</h2>
<p class="m">Deze bonnen tellen niet mee en zitten niet in dit pakket.</p>
<table><thead><tr><th>Bon</th><th>Datum</th><th>Leverancier</th></tr></thead><tbody>
@foreach ($open as $receipt)
<tr><td>#{{ $receipt->id }}</td><td>{{ $date($receipt->receipt_date) }}</td><td>{{ $receipt->vendor ?: $receipt->original_name }}</td></tr>
@endforeach
</tbody></table>
@endif

<h2>In dit pakket</h2>
<ul><li>bonnen: de originele bestanden</li><li>bonnetjes.csv: alle gecontroleerde bonnen</li><li>btw-overzicht.csv: totalen per categorie</li><li>betalingen-zonder-bon.csv: betalingen zonder gekoppelde bon, met de reden</li></ul>
</body>
</html>
