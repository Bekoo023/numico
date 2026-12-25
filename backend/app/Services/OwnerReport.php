<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\BankTransaction;
use App\Models\ChatRun;
use App\Models\Inbox;
use App\Models\ProcessingRun;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The owner's weekly report. The advice follows fixed rules instead of AI: it costs nothing and
 * cannot contain anything that is not in the figures.
 */
class OwnerReport
{
    private const FIELDS = ['vendor' => 'de leverancier', 'receipt_date' => 'de datum', 'currency' => 'de valuta', 'total_cents' => 'het totaalbedrag', 'vat_cents' => 'de btw', 'category' => 'de categorie'];

    /** @param Carbon $monday start of the week that is reported, Dutch time */
    public static function text(Carbon $monday): string
    {
        $period = [$monday->copy()->utc(), $monday->copy()->addWeek()->subSecond()->utc()];
        $users = User::whereBetween('created_at', $period)->count();
        $receipts = Receipt::whereBetween('created_at', $period)->count();
        $failed = Receipt::whereBetween('created_at', $period)->where('status', 'failed')->count();
        $confirmed = Receipt::whereBetween('confirmed_at', $period)->count();

        // Proposals first judged this week, with their latest outcome.
        $judged = AuditEvent::where('event', 'proposal_decision')->whereBetween('created_at', $period)->get(['subject_id', 'data'])
            ->filter(fn ($event) => ! ($event->data['late'] ?? false))->pluck('subject_id');
        $decisions = Autopilot::decisions();
        $measured = Autopilot::measurement($decisions->only($judged->all()));
        $fields = array_filter($measured['corrected_fields']);
        arsort($fields);
        $worst = array_key_first($fields);

        $cost = (int) ProcessingRun::whereBetween('started_at', $period)->sum('cost_micros') + (int) ChatRun::whereBetween('created_at', $period)->sum('cost_micros');
        $month = AiBudget::usage();
        $budget = (int) config('numico.ai.monthly_budget_micros');

        $lines = [
            self::plural($users, 'nieuw account', 'nieuwe accounts').' (totaal '.User::count().')',
            self::plural($receipts, 'nieuwe bon', 'nieuwe bonnen').', '.$confirmed.' gecontroleerd'.($failed ? ", $failed niet te lezen" : ''),
            $measured['proposals'] ? "Numico had {$measured['correct']} van de {$measured['proposals']} bonnen meteen goed" : 'Nog geen voorstellen om te beoordelen',
        ];
        if ($worst) {
            $lines[] = 'Het vaakst aangepast: '.self::FIELDS[$worst]." ({$fields[$worst]} keer)";
        }
        // Where users stop: the step with the biggest drop is the one to improve.
        $reached = fn ($query) => $query->distinct()->count('user_id');
        $lines[] = 'Hoe ver je accounts zijn: '.$reached(Receipt::query()).' met een bon, '.$reached(Receipt::where('status', 'confirmed')).' met een goedgekeurde bon, '
            .$reached(BankTransaction::query()).' met bankgegevens, '.$reached(Inbox::whereNull('revoked_at')).' met een eigen Numico-adres';
        $lines[] = 'AI-kosten: '.self::money($cost).' die week, '.self::money($month['cost_micros']).' deze maand'.($budget > 0 ? ' van je '.self::money($budget) : '').'. Zoekopdrachten van de assistent zitten hier niet in';

        $advice = self::advice($receipts, $failed, $measured, $worst ? $fields[$worst] : 0, $worst, $month['unpriced']);
        $shadow = Autopilot::shadow($decisions);

        return "Goedemorgen!\n\nZo ging het met Numico van ".$monday->format('d-m-Y').' tot en met '.$monday->copy()->addDays(6)->format('d-m-Y').":\n\n"
            .self::bullets($lines)."\n\nMijn advies:\n\n".self::bullets($advice ?: ['Niets bijzonders. Alles loopt.'])
            ."\n\nOp weg naar automatisch bevestigen: {$shadow['eligible']} van de ".Autopilot::NEEDED_ELIGIBLE." geschikte bonnen, waarvan {$shadow['correct']} helemaal goed.\n\nTot volgende week,\nNumico\n";
    }

    /** At most three points, the most urgent first. */
    private static function advice(int $receipts, int $failed, array $measured, int $corrections, ?string $worst, int $unpriced): array
    {
        $advice = [];
        if ($failed >= 3 && $failed * 5 >= $receipts) {
            $advice[] = "$failed van de $receipts nieuwe bonnen waren niet te lezen. Laat uitzoeken waar dat aan ligt.";
        }
        if ($unpriced) {
            $advice[] = 'Van een deel van de AI-aanroepen is de prijs onbekend. Laat de OpenAI-prijzen in de instellingen controleren.';
        }
        if ($measured['proposals'] >= 5 && $corrections * 5 >= $measured['proposals']) {
            $advice[] = 'Bij '.self::FIELDS[$worst]." gaat het nog vaak mis ($corrections van de {$measured['proposals']} bonnen). Dat is het eerste om te verbeteren.";
        }
        $empty = User::where('created_at', '<', now()->subDays(3))->whereNotIn('id', Receipt::select('user_id'))->count();
        if ($empty) {
            $advice[] = self::plural($empty, 'account heeft', 'accounts hebben').' nog geen bon geüpload. Vraag je testers of ze ergens vastlopen.';
        }
        $waiting = Receipt::where('status', 'review')->where('created_at', '<', now()->subWeek())->count();
        if ($waiting) {
            $advice[] = self::plural($waiting, 'bon wacht', 'bonnen wachten').' al langer dan een week op controle. Herinner je testers aan de pagina Controleren.';
        }
        if (! $receipts) {
            $advice[] = 'Er kwamen geen nieuwe bonnen binnen. Nodig een tester uit of upload zelf een paar bonnen.';
        }

        return array_slice($advice, 0, 3);
    }

    private static function plural(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }

    private static function bullets(array $lines): string
    {
        return implode("\n", array_map(fn ($line) => '- '.$line, $lines));
    }

    private static function money(int $micros): string
    {
        return $micros > 0 && $micros < 10_000 ? 'minder dan $0,01' : '$'.number_format($micros / 1_000_000, 2, ',', '.');
    }
}
