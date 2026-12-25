<?php

namespace App\Console\Commands;

use App\Models\AuditEvent;
use App\Models\AutomationRule;
use App\Models\ProcessingRun;
use App\Services\AiBudget;
use App\Services\Autopilot;
use App\Services\VendorRules;
use Illuminate\Console\Command;

/** Pilot figures for the operator: counts, ids and cost only, no vendor names or amounts. */
class AutopilotReport extends Command
{
    protected $signature = 'autopilot:report {--user= : Only this user id}';

    protected $description = 'Compare proposals with decisions and check the criteria for automatic confirmation';

    public function handle(): int
    {
        $userId = $this->option('user') === null ? null : (int) $this->option('user');
        $decisions = Autopilot::decisions($userId);
        $all = Autopilot::measurement($decisions);
        $shadow = Autopilot::shadow($decisions);

        $this->line("Voorstellen beoordeeld: {$all['proposals']}, volledig juist: {$all['correct']}");
        $this->line('Gecorrigeerd per veld: '.collect($all['corrected_fields'])->map(fn ($count, $field) => "$field $count")->join(', '));
        $this->line('Mediane doorlooptijd upload tot bevestiging: '.($all['median_seconds'] === null ? 'onbekend' : round($all['median_seconds'] / 60, 1).' min'));
        $this->line('Teruggedraaid: '.AuditEvent::where('event', 'reopened')->when($userId, fn ($q) => $q->where('user_id', $userId))->count());

        $runs = ProcessingRun::whereNotNull('cost_micros')->when($userId, fn ($q) => $q->where('user_id', $userId));
        $documents = (clone $runs)->distinct()->count('receipt_id');
        $this->line('Kosten per document: '.($documents ? AiBudget::dollars((int) round((clone $runs)->sum('cost_micros') / $documents))." ($documents documenten)" : 'onbekend (OPENAI_PRICE_* niet ingesteld)'));

        $this->newLine();
        $this->line('Criteria voor automatisch bevestigen (7b):');
        $enough = $shadow['eligible'] >= Autopilot::NEEDED_ELIGIBLE;
        // 99 of 100, and the same share when there are more.
        $right = $enough && $shadow['correct'] * Autopilot::NEEDED_ELIGIBLE >= $shadow['eligible'] * Autopilot::NEEDED_CORRECT;
        $this->line($this->mark($enough)." geschikte voorstellen: {$shadow['eligible']} van ".Autopilot::NEEDED_ELIGIBLE);
        $this->line($this->mark($right)." waarvan volledig juist: {$shadow['correct']}");

        $rules = AutomationRule::whereNotNull('enabled_at')->whereNull('revoked_at')->when($userId, fn ($q) => $q->where('user_id', $userId))->orderBy('id')->get();
        $stats = [];
        foreach ($rules as $rule) {
            $stats[$rule->user_id] ??= VendorRules::stats($rule->user_id);
            $streak = $stats[$rule->user_id][$rule->id]['versions'][$rule->version]['streak'] ?? 0;
            $this->line($this->mark($streak >= Autopilot::NEEDED_STREAK)." regel #{$rule->id}: $streak op rij juist van ".Autopilot::NEEDED_STREAK);
        }
        $blockers = $decisions->flatMap(fn ($decision) => $decision['blockers'])->countBy()->sortDesc();
        if ($blockers->isNotEmpty()) {
            $this->line('Waarom niet geschikt: '.$blockers->map(fn ($count, $code) => "$code $count")->join(', '));
        }

        return self::SUCCESS;
    }

    private function mark(bool $ok): string
    {
        return $ok ? '[x]' : '[ ]';
    }
}
