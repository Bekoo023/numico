<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\ChatRun;
use App\Models\ProcessingRun;
use App\Models\Receipt;
use App\Models\User;
use App\Services\AiException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/** Mails to the owner: weekly report, news about releases, and direct warnings. */
class OwnerMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['numico.alert_email' => 'eigenaar@example.test']);
        $this->travelTo('2026-12-21 07:00:00'); // Monday, 8:00 in the Netherlands
    }

    private function user(string $email, string $created): User
    {
        $user = User::create(['voornaam' => 'Geheime', 'achternaam' => 'Naam', 'email' => $email, 'password' => 'test-password']);
        $user->forceFill(['created_at' => $created])->save();

        return $user;
    }

    private function receipt(User $user, string $status, string $created, ?string $confirmed = null): Receipt
    {
        $receipt = new Receipt();
        $receipt->forceFill(['user_id' => $user->id, 'original_name' => 'bon.pdf', 'path' => 'receipts/x', 'mime' => 'application/pdf', 'sha256' => hash('sha256', uniqid('', true)),
            'vendor' => 'Geheime Winkel', 'currency' => 'EUR', 'total_cents' => 98765, 'vat_cents' => 0, 'status' => $status, 'created_at' => $created, 'confirmed_at' => $confirmed])->save();

        return $receipt;
    }

    private function decision(Receipt $receipt, array $changed, string $at): void
    {
        AuditEvent::forceCreate(['user_id' => $receipt->user_id, 'subject_type' => 'receipt', 'subject_id' => $receipt->id, 'event' => 'proposal_decision', 'actor_type' => 'user', 'created_at' => $at,
            'data' => ['changed' => $changed, 'correct' => $changed === [], 'eligible' => false, 'blockers' => [], 'bank_transaction_id' => null, 'seconds' => 60, 'late' => false]]);
    }

    /** @return list<array{0: string, 1: string}> subject and text of every sent mail */
    private function sent(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($message) => [$message->getOriginalMessage()->getSubject(), $message->getOriginalMessage()->getTextBody()])->values()->all();
    }

    public function test_the_weekly_report_counts_only_last_week_and_is_sent_once(): void
    {
        config(['numico.ai.monthly_budget_micros' => 10690000]);
        $user = $this->user('geheim@example.test', '2026-12-15 10:00:00');
        $this->user('leeg@example.test', '2026-12-01 10:00:00');
        // Sunday 23:30 UTC is already Monday in the Netherlands: that belongs to this week.
        $this->receipt($user, 'uploaded', '2026-12-20 23:30:00');
        $this->receipt($user, 'review', '2026-12-10 10:00:00');
        $good = $this->receipt($user, 'confirmed', '2026-12-16 10:00:00', '2026-12-17 10:00:00');
        $bad = $this->receipt($user, 'confirmed', '2026-12-16 10:00:00', '2026-12-17 10:00:00');
        $this->receipt($user, 'failed', '2026-12-16 10:00:00');
        $this->decision($good, [], '2026-12-17 10:00:00');
        $this->decision($bad, ['category'], '2026-12-17 10:00:00');
        ProcessingRun::create(['user_id' => $user->id, 'receipt_id' => $good->id, 'receipt_version' => 1, 'status' => 'succeeded', 'cost_micros' => 20000, 'started_at' => '2026-12-16 10:00:00']);
        ChatRun::forceCreate(['user_id' => $user->id, 'cost_micros' => 30000, 'created_at' => '2026-12-03 10:00:00']);

        $this->artisan('owner:weekly')->assertSuccessful();
        $this->artisan('owner:weekly')->assertSuccessful();
        $this->assertCount(1, $this->sent());
        [$subject, $text] = $this->sent()[0];
        $this->assertSame('Numico: zo ging het deze week', $subject);
        foreach (['14-12-2026 tot en met 20-12-2026', '1 nieuw account (totaal 2)', '3 nieuwe bonnen, 2 gecontroleerd, 1 niet te lezen', 'Numico had 1 van de 2 bonnen meteen goed',
            'Het vaakst aangepast: de categorie (1 keer)', '$0,02 die week, $0,05 deze maand van je $10,69', '1 account heeft nog geen bon', '1 met een bon, 1 met een goedgekeurde bon, 0 met bankgegevens, 0 met een eigen Numico-adres', '1 bon wacht al langer dan een week'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        foreach (['Geheime', 'geheim@', '987'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }

        $this->travel(7)->days();
        $this->artisan('owner:weekly')->assertSuccessful();
        $this->assertCount(2, $this->sent());
    }

    public function test_an_empty_week_still_gives_a_useful_report(): void
    {
        $this->artisan('owner:weekly')->assertSuccessful();
        $this->assertStringContainsString('Er kwamen geen nieuwe bonnen binnen', $this->sent()[0][1]);
        $this->assertStringContainsString('Nog geen voorstellen om te beoordelen', $this->sent()[0][1]);
    }

    public function test_the_report_is_scheduled_on_monday_morning_dutch_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'owner:weekly'));
        $due = function (string $at) use ($event) {
            $this->travelTo($at);

            return $event->isDue(app()) && $event->filtersPass(app());
        };
        $this->assertTrue($due('2026-12-21 07:00:00'));
        $this->assertFalse($due('2026-12-21 06:00:00'));
        $this->assertFalse($due('2026-12-21 15:00:00'));
        $this->assertFalse($due('2026-12-22 07:00:00'));
        $this->assertTrue($due('2026-07-06 06:00:00'), 'summer time');
    }

    public function test_each_release_is_mailed_once_even_after_the_cache_is_cleared(): void
    {
        config(['releases' => ['a' => ['title' => 'Eerste', 'items' => ['Punt een']]]]);
        $this->artisan('owner:releases')->assertSuccessful();
        Cache::flush();
        $this->artisan('owner:releases')->assertSuccessful();
        $this->assertCount(1, $this->sent());

        config(['releases' => config('releases') + ['b' => ['title' => 'Tweede', 'items' => ['Punt twee']]]]);
        $this->artisan('owner:releases')->assertSuccessful();
        $this->assertSame('Numico is verbeterd: Tweede', $this->sent()[1][0]);
        $this->assertStringContainsString('- Punt twee', $this->sent()[1][1]);
        $this->assertStringNotContainsString('Punt een', $this->sent()[1][1]);
    }

    public function test_the_release_texts_are_complete(): void
    {
        foreach (require config_path('releases.php') as $id => $release) {
            $this->assertNotEmpty($release['title'], $id);
            $this->assertNotEmpty($release['items'], $id);
            $this->assertLessThanOrEqual(90, strlen("release-$id"));
        }
    }

    public function test_a_failed_mail_is_tried_again_and_without_an_address_nothing_is_marked_as_sent(): void
    {
        config(['releases' => ['a' => ['title' => 'Eerste', 'items' => ['Punt een']]], 'numico.alert_email' => null]);
        $this->artisan('owner:releases')->assertSuccessful();
        $this->artisan('owner:weekly')->assertSuccessful();
        $this->assertSame(0, DB::table('owner_mails')->count());

        config(['numico.alert_email' => 'eigenaar@example.test']);
        $mailer = Mail::getFacadeRoot();
        Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('mail down'));
        $this->artisan('owner:releases')->assertSuccessful();
        $this->assertSame(0, DB::table('owner_mails')->count());

        Mail::swap($mailer);
        $this->artisan('owner:releases')->assertSuccessful();
        $this->assertCount(1, $this->sent());
    }

    public function test_unexpected_errors_are_reported_once_but_normal_refusals_are_not(): void
    {
        $this->getJson('/api/receipts')->assertUnauthorized();
        $this->getJson('/api/bestaat-niet')->assertNotFound();
        report(new AiException(AiException::TIMEOUT, 'Duurt te lang.'));
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertCount(0, $this->sent());

        report(new RuntimeException('Geheime databasefout'));
        $this->artisan('operations:watch')->assertSuccessful();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertCount(1, $this->sent());
        $this->assertSame('Numico: er ging iets mis in de app', $this->sent()[0][0]);
        $this->assertStringNotContainsString('Geheime', $this->sent()[0][1]);

        // The old error has left the window by the time a second mail would be allowed.
        $this->travel(7)->hours();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertCount(1, $this->sent());
    }

    public function test_many_unreadable_receipts_give_a_warning(): void
    {
        $user = $this->user('een@example.test', '2026-12-01 10:00:00');
        $read = function (string $status) use ($user) {
            $receipt = $this->receipt($user, $status, now()->subHour()->toDateTimeString());
            ProcessingRun::create(['user_id' => $user->id, 'receipt_id' => $receipt->id, 'receipt_version' => 1, 'status' => 'failed', 'started_at' => now()->subHour()]);
        };
        foreach (range(1, 4) as $i) {
            $read('failed');
        }
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertCount(0, $this->sent(), 'four is still a coincidence');
        $read('failed');
        $read('review');
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertStringContainsString('5 van de 6 bonnen', $this->sent()[0][1]);
    }

    public function test_an_empty_or_rejected_openai_account_gives_a_warning(): void
    {
        config(['services.openai.key' => 'test-key']);
        $user = $this->user('een@example.test', '2026-12-01 10:00:00');
        $user->forceFill(['email_verified_at' => now()])->save();
        Sanctum::actingAs($user);
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(['error' => ['code' => 'invalid_api_key']], 401)
            ->push(['error' => ['code' => 'insufficient_quota']], 429)]);
        $ask = fn () => $this->postJson('/api/administration/chat', ['message' => 'Wat valt op aan mijn uitgaven?'])->assertStatus(503);
        $ask();
        $this->artisan('operations:watch')->assertSuccessful();
        $ask();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame(['Numico: OpenAI weigert de sleutel', 'Numico: je OpenAI-tegoed is op'], array_column($this->sent(), 0));
    }
}
