<?php

namespace App\Console\Commands;

use App\Models\AuditEvent;
use App\Models\InboundDelivery;
use App\Models\ProcessingRun;
use App\Models\Receipt;
use App\Services\AdministrationAi;
use App\Services\AiBudget;
use App\Services\AppErrors;
use App\Services\ReceiptBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Warns the operator about anything that needs a person: hanging tasks, errors, unreadable
 * receipts, a rejected or empty OpenAI account and an AI budget that runs out. The mail is sent from
 * here, not through the queue: a stopped worker is exactly what it has to report.
 */
class WatchOperations extends Command
{
    protected $signature = 'operations:watch';

    protected $description = 'Warn the operator about hanging tasks, errors, failed readings and AI problems';

    public const TASK_MINUTES = 10;

    public const BUDGET_PERCENT = 80;

    /** The backup runs every 24 hours; one late or failed night is retried the next. */
    public const BACKUP_HOURS = 36;

    /** Unreadable receipts in 24 hours: this many, and at least a quarter of what was read. */
    public const FAILED_RECEIPTS = 5;

    public function handle(): int
    {
        $this->stuckTasks();
        $this->budget();
        $this->aiAccount();
        $this->failedReadings();
        $this->appErrors();
        $this->fileDeletions();
        $this->receiptBackup();

        return self::SUCCESS;
    }

    private function stuckTasks(): void
    {
        $limit = now()->subMinutes(self::TASK_MINUTES);
        $processing = Receipt::where('status', 'processing')->where('created_at', '<', $limit)->limit(500)->get(['id', 'created_at']);
        // Claims and retries touch updated_at, so count from the moment the reading was asked for.
        $asked = AuditEvent::where('subject_type', 'receipt')->whereIn('subject_id', $processing->pluck('id'))->where('event', 'extraction_queued')
            ->selectRaw('subject_id, MAX(created_at) as asked_at')->groupBy('subject_id')->pluck('asked_at', 'subject_id');
        $receipts = $processing->filter(fn ($receipt) => ! isset($asked[$receipt->id]) || $limit->greaterThan($asked[$receipt->id]))->count();
        $mails = InboundDelivery::where('attachment_index', 0)->where('status', 'queued')->where('created_at', '<', $limit)->count();
        if ($receipts || $mails) {
            $this->warnOnce('stuck-tasks', now()->addHours(6), 'Numico: taken blijven hangen',
                "Langer dan ".self::TASK_MINUTES." minuten bezig: $receipts bon(nen) en $mails mail(s). Controleer of de queue-worker draait en bekijk de mislukte taken.");
        }
    }

    private function aiAccount(): void
    {
        if (Cache::has(AdministrationAi::QUOTA_PAUSE_KEY)) {
            $this->warnOnce('ai-quota', now()->addDay(), 'Numico: je OpenAI-tegoed is op',
                'Nieuwe bonnen worden niet uitgelezen tot je het tegoed aanvult op platform.openai.com. De bonnen blijven bewaard.');
        }
        if (Cache::has(AdministrationAi::KEY_REJECTED)) {
            $this->warnOnce('ai-key', now()->addDay(), 'Numico: OpenAI weigert de sleutel',
                'Nieuwe bonnen worden niet uitgelezen. Controleer OPENAI_API_KEY in Laravel Cloud. De bonnen blijven bewaard.');
        }
    }

    private function failedReadings(): void
    {
        $read = Receipt::whereIn('id', ProcessingRun::where('started_at', '>=', now()->subDay())->select('receipt_id'));
        $total = (clone $read)->count();
        $failed = (clone $read)->where('status', 'failed')->count();
        if ($failed >= self::FAILED_RECEIPTS && $failed * 4 >= $total) {
            $this->warnOnce('failed-readings', now()->addDay(), 'Numico: veel bonnen niet te lezen',
                "In de laatste 24 uur mislukte het uitlezen van $failed van de $total bonnen. Laat uitzoeken waar dat aan ligt.");
        }
    }

    private function appErrors(): void
    {
        if ($errors = AppErrors::recent()) {
            $this->warnOnce('app-errors', now()->addHours(6), 'Numico: er ging iets mis in de app',
                "In de afgelopen twee uur zijn er $errors onverwachte fout(en) geweest. Een klant kan daar last van hebben. De details staan in het logboek van Laravel Cloud.");
        }
    }

    private function fileDeletions(): void
    {
        $waiting = DB::table('file_deletions')->where('created_at', '<', now()->subHour())->count();
        if ($waiting) {
            $this->warnOnce('file-deletions', now()->addDay(), 'Numico: bestanden nog niet gewist',
                "Van $waiting verwijdering(en) staan er na een uur nog bestanden in de opslag. Numico blijft het proberen. Krijg je dit bericht morgen weer, laat dan de opslag in Laravel Cloud nakijken.");
        }
    }

    private function receiptBackup(): void
    {
        if (! ReceiptBackup::enabled()) {
            return;
        }
        // Without an earlier success the clock starts now.
        $success = Cache::rememberForever(ReceiptBackup::LAST_SUCCESS, fn () => now()->getTimestamp());
        if ($success < now()->subHours(self::BACKUP_HOURS)->getTimestamp()) {
            $this->warnOnce('receipts-backup', now()->addDay(), 'Numico: back-up van bonnen mislukt',
                'De nachtelijke kopie van de originele bonnen is al meer dan een dag niet gelukt. De bonnen zelf staan er nog. Laat de back-upopslag in Laravel Cloud nakijken.');
        }
        $restorable = Cache::get(ReceiptBackup::LAST_RUN)['restorable'] ?? 0;
        if ($restorable) {
            $this->warnOnce('receipts-restorable', now()->addDay(), 'Numico: originele bonnen verdwenen',
                "Van $restorable bon(nen) is het originele bestand weg uit de opslag, maar de back-up heeft ze nog. Laat ze terugzetten met: php artisan receipts:backup --restore");
        }
    }

    private function budget(): void
    {
        $budget = (int) config('numico.ai.monthly_budget_micros');
        if ($budget <= 0) {
            return;
        }
        $usage = AiBudget::usage();
        $month = AiBudget::monthStart()->timezone('Europe/Amsterdam')->format('Y-m');
        $expires = now()->addDays(32);
        if ($usage['cost_micros'] * 100 >= $budget * self::BUDGET_PERCENT) {
            $percent = intdiv($usage['cost_micros'] * 100, $budget);
            $this->warnOnce("budget-$month", $expires, 'Numico: AI-budget bijna op',
                "Deze maand is $percent% van het AI-budget gebruikt (".AiBudget::dollars($usage['cost_micros']).' van '.AiBudget::dollars($budget).').');
        }
        if ($usage['unpriced'] > 0) {
            $this->warnOnce("unpriced-$month", $expires, 'Numico: AI-kosten onbekend',
                "Van {$usage['unpriced']} AI-aanroep(en) deze maand is de prijs onbekend. Vul OPENAI_PRICE_INPUT_MICROS_PER_MILLION en OPENAI_PRICE_OUTPUT_MICROS_PER_MILLION in; anders klopt de budgetwaarschuwing niet.");
        }
    }

    private function warnOnce(string $key, \DateTimeInterface $until, string $subject, string $text): void
    {
        if (! Cache::add("operations-warning:$key", true, $until)) {
            return;
        }
        Log::critical($subject, ['detail' => $text]);
        $this->warn($text);
        $to = config('numico.alert_email');
        if (! $to) {
            return;
        }
        try {
            Mail::raw($text, fn ($mail) => $mail->to($to)->subject($subject));
        } catch (\Throwable $e) {
            // Try again on the next run instead of staying silent for hours.
            Cache::forget("operations-warning:$key");
            Log::error('The operator warning could not be mailed.', ['error' => $e::class]);
        }
    }
}
