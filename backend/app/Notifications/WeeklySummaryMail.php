<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class WeeklySummaryMail extends UserMail
{
    public function __construct(private readonly array $summary) {}

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->summary;
        $review = $s['ready'] + $s['attention'] > 0;
        $mail = (new MailMessage)->subject('Je administratie van deze week')->greeting('Hallo '.self::plain($notifiable->voornaam).',')
            ->line('Dit staat er nog open in Numico:');
        if ($s['ready']) {
            $mail->line('- '.self::count($s['ready'], 'bon staat', 'bonnen staan').' klaar: keur '.($s['ready'] === 1 ? 'hem' : 'ze').' in één klik goed');
        }
        if ($s['attention']) {
            $mail->line('- '.self::count($s['attention'], 'bon vraagt', 'bonnen vragen').' even je aandacht');
        }
        if ($s['to_link']) {
            $mail->line('- '.self::count($s['to_link'], 'bon kun', 'bonnen kun').' je aan een betaling koppelen');
        }
        if ($s['missing_count']) {
            $mail->line('- Van '.self::count($s['missing_count'], 'betaling', 'betalingen').' mist nog een bon');
        }
        $mail->action($review ? 'Bonnen controleren' : 'Betalingen bekijken', config('numico.frontend_url').($review ? '/dashboard/controleren' : '/dashboard/bank'));
        if ($s['missing_count']) {
            $mail->line('**Deze bonnen missen nog:**');
            foreach ($s['missing'] as $payment) {
                $mail->line('- '.(self::plain($payment->counterparty_name) ?: 'Onbekende naam').', '.self::money(-$payment->amount_cents, $payment->currency).' op '.$payment->booked_on->locale('nl')->translatedFormat('j F'));
            }
            if ($s['missing_count'] > count($s['missing'])) {
                $mail->line('- en nog '.($s['missing_count'] - count($s['missing'])));
            }
            $mail->line(($s['can_forward'] ? 'Stuur de bon door naar je eigen Numico-adres of upload hem, dan doet Numico de rest.' : 'Upload de bon, dan doet Numico de rest.').' Is er geen bon nodig, zoals bij huur of belasting? Geef dat aan op [de pagina Bank]('.config('numico.frontend_url').'/dashboard/bank).');
        }
        if ($s['quarter']['count']) {
            $mail->line('**Dit kwartaal:** '.self::count($s['quarter']['count'], 'gecontroleerde bon', 'gecontroleerde bonnen').', '.self::money($s['quarter']['total_cents'], 'EUR').' inclusief '.self::money($s['quarter']['vat_cents'], 'EUR').' btw.');
        }
        if ($s['bank_outdated_since']) {
            $mail->line('Je bankgegevens lopen tot '.$s['bank_outdated_since']->locale('nl')->translatedFormat('j F').'. Importeer een nieuw bestand, dan ziet Numico ook de betalingen daarna.');
        }

        return self::closing($mail, $notifiable);
    }
}
