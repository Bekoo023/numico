<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;

class QuarterReadyMail extends UserMail
{
    public function __construct(private readonly array $summary) {}

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->summary;
        $mail = (new MailMessage)->subject('Je '.$s['label'].' voor de boekhouder')->greeting('Hallo '.self::plain($notifiable->voornaam).',')
            ->line($s['confirmed'] ? 'Je '.$s['label'].' staat klaar in één bestand. Download het en stuur het door naar je boekhouder.' : 'Je '.$s['label'].' is bijna klaar: controleer eerst je bonnen.');
        foreach ($s['currencies'] as $row) {
            $mail->line('- '.self::count($row['count'], 'gecontroleerde bon', 'gecontroleerde bonnen').', '.self::money($row['total_cents'], $row['currency']).' inclusief '.self::money($row['vat_cents'], $row['currency']).' btw');
        }
        if ($s['open']) {
            $mail->line('- '.self::count($s['open'], 'bon', 'bonnen').' moet je nog controleren; '.($s['open'] === 1 ? 'die zit' : 'die zitten').' nog niet in het bestand');
        }
        if ($s['missing']) {
            $mail->line('- Van '.self::count($s['missing'], 'betaling', 'betalingen').' mist nog een bon');
        }
        if (! $s['bank_until']) {
            $mail->line('- Er zijn geen bankgegevens van dit kwartaal, dus missende bonnen kan Numico niet zien');
        } elseif (! $s['bank_continues'] && $s['bank_until'] < Carbon::parse($s['to'])->subDays(7)->toDateString()) {
            $mail->line('- De laatste bankbetaling in Numico is van '.Carbon::parse($s['bank_until'])->locale('nl')->translatedFormat('j F').'. Importeer een nieuw bestand voor de rest van het kwartaal');
        }
        $mail->action('Naar je kwartaalpakket', config('numico.frontend_url').'/dashboard/bonnetjes');
        $deadline = Carbon::parse($s['to'])->addDay()->endOfMonth()->locale('nl')->translatedFormat('j F');
        $mail->line("Doe je per kwartaal btw-aangifte? Die moet uiterlijk $deadline binnen zijn.");

        return self::closing($mail, $notifiable);
    }
}
