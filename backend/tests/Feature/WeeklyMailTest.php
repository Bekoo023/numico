<?php

namespace Tests\Feature;

use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\User;
use App\Notifications\WeeklySummaryMail;
use App\Services\WeeklySummary;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The Friday mail to users, and the payments without a receipt it lists. */
class WeeklyMailTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['numico.frontend_url' => 'https://numico.test', 'app.url' => 'https://api.numico.test']);
        $this->travelTo('2026-12-18 07:00:00'); // Friday, 8:00 in the Netherlands
    }

    private function account(string $email = 'one@example.test', bool $verified = true): User
    {
        $user = User::create(['voornaam' => 'Sam', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        return $user->fresh();
    }

    private function receipt(User $user, array $fields = []): Receipt
    {
        $this->sequence++;
        $receipt = new Receipt();
        $receipt->forceFill($fields + ['user_id' => $user->id, 'original_name' => 'bon.pdf', 'path' => "receipts/x/{$this->sequence}.pdf", 'mime' => 'application/pdf', 'sha256' => hash('sha256', 'r'.$this->sequence),
            'vendor' => 'Bakker', 'receipt_date' => '2026-12-10', 'currency' => 'EUR', 'total_cents' => 1000 + $this->sequence, 'vat_cents' => 80, 'category' => 'Kantoor', 'status' => 'review'])->save();

        return $receipt->fresh();
    }

    private function payment(User $user, string $name, int $cents, array $fields = []): BankTransaction
    {
        $this->sequence++;
        $import = BankImport::forceCreate(['user_id' => $user->id, 'bank' => 'ing', 'original_name' => 'b.csv', 'sha256' => hash('sha256', 'b'.$this->sequence), 'status' => 'committed', 'row_count' => 1, 'period_to' => '2026-12-17']);

        return BankTransaction::forceCreate($fields + ['user_id' => $user->id, 'bank_import_id' => $import->id, 'booked_on' => '2026-12-12', 'amount_cents' => -$cents, 'currency' => 'EUR',
            'counterparty_name' => $name, 'fingerprint' => hash('sha256', 't'.$this->sequence)]);
    }

    private function sent(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($message) => $message->getOriginalMessage())->values()->all();
    }

    private function missing(User $user): array
    {
        Sanctum::actingAs($user);

        return array_column($this->getJson('/api/missing-receipts')->assertOk()->json('items'), 'counterparty_name');
    }

    public function test_the_mail_holds_the_real_figures_of_this_user_only(): void
    {
        $user = $this->account();
        $other = $this->account('other@example.test');
        $this->receipt($user);
        $this->receipt($user);
        $this->receipt($user, ['vendor' => null]);
        $this->receipt($user, ['status' => 'confirmed', 'total_cents' => 12100, 'vat_cents' => 2100]);
        $this->receipt($user, ['status' => 'confirmed', 'currency' => 'USD', 'total_cents' => 77700]);
        $this->payment($user, 'Shell', 6420);
        $this->payment($user, 'Adobe', 129900, ['currency' => 'USD', 'booked_on' => '2026-12-14']);
        $this->payment($other, 'Geheime Winkel', 98765);

        $this->artisan('users:weekly')->assertSuccessful();
        $this->artisan('users:weekly')->assertSuccessful();

        $mails = $this->sent();
        $this->assertCount(2, $mails, 'one per user, once per week');
        $this->assertSame(['one@example.test', 'other@example.test'], array_map(fn ($mail) => $mail->getTo()[0]->getAddress(), $mails));
        $text = $mails[0]->getTextBody();
        foreach (['Hallo Sam', '2 bonnen staan klaar: keur ze in één klik goed', '1 bon vraagt even je aandacht', 'Van 2 betalingen mist nog een bon', 'Shell, € 64,20 op 12 december',
            'Adobe, USD 1.299,00 op 14 december', '1 gecontroleerde bon, € 121,00 inclusief € 21,00 btw', 'https://numico.test/dashboard/controleren', 'https://numico.test/weekmail-uit?user='.$user->id] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertStringNotContainsString('Geheime', $text);
        $this->assertStringContainsString('Geheime Winkel, € 987,65', $mails[1]->getTextBody());
        $this->assertStringContainsString('https://numico.test/dashboard/bank', $mails[1]->getTextBody());
        $this->assertStringContainsString('https://api.numico.test/api/weekly-mail/unsubscribe?user='.$user->id, $mails[0]->getHeaders()->get('List-Unsubscribe')->getBodyAsString());

        $this->travel(7)->days();
        $this->artisan('users:weekly')->assertSuccessful();
        $this->assertCount(4, $this->sent());
    }

    public function test_no_mail_without_work_a_confirmed_address_or_when_switched_off(): void
    {
        $this->receipt($this->account('leeg@example.test'), ['status' => 'confirmed']);
        $this->receipt($this->account('nieuw@example.test', false));
        $off = $this->account('uit@example.test');
        $off->forceFill(['weekly_mail_off_at' => now()])->save();
        $this->receipt($off);

        $this->artisan('users:weekly')->assertSuccessful();
        $this->assertSame([], $this->sent());
    }

    public function test_a_failed_mail_is_tried_again_and_does_not_stop_the_others(): void
    {
        $first = $this->account();
        $second = $this->account('other@example.test');
        $this->receipt($first);
        $this->receipt($second);
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1]]);
        $this->artisan('users:weekly')->assertSuccessful();
        $this->assertNull($first->fresh()->weekly_mail_sent_for);
        $this->assertNull($second->fresh()->weekly_mail_sent_for);

        config(['mail.default' => 'array']);
        $this->artisan('users:weekly')->assertSuccessful();
        $this->assertCount(2, $this->sent());
    }

    public function test_bank_text_cannot_add_links_to_the_mail(): void
    {
        $user = $this->account();
        $this->payment($user, '[Betaal hier](https://kwaad.test) <img src=x>', 500);
        $summary = WeeklySummary::for($user);
        $html = (string) (new WeeklySummaryMail($summary))->toMail($user)->render();
        $this->assertStringNotContainsString('href="https://kwaad.test', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        // The framework's own footer is Dutch too.
        $this->assertStringContainsString('Werkt de knop', $html);
        $this->assertStringNotContainsString('having trouble', $html);
    }

    public function test_payments_that_need_no_receipt_are_not_listed(): void
    {
        $user = $this->account();
        $this->payment($user, 'Shell', 6420, ['account_iban' => 'NL01INGB0000000001']);
        $this->payment($user, 'Spaarrekening', 50000, ['counterparty_iban' => 'NL01INGB0000000001']);
        $this->payment($user, 'Klant', -50000);
        $this->payment($user, 'Oud', 1500, ['booked_on' => '2026-08-01']);
        $linked = $this->payment($user, 'Gekoppeld', 2500);
        $this->receipt($user, ['status' => 'confirmed', 'total_cents' => 2500, 'bank_transaction_id' => $linked->id]);
        $this->receipt($user, ['vendor' => 'Voorstel', 'status' => 'confirmed', 'total_cents' => 3500]);
        $this->payment($user, 'Voorstel', 3500);
        $this->assertSame(['Shell'], $this->missing($user));

        $user->forceFill(['autopilot_paused_at' => now()])->save();
        $this->assertSame([], $this->missing($user->fresh()));
    }

    public function test_a_payment_or_a_name_can_be_clicked_away_and_put_back(): void
    {
        $user = $this->account();
        $rent = $this->payment($user, 'Verhuurder', 90000);
        $this->payment($user, 'Verhuurder', 90000, ['booked_on' => '2026-11-12']);
        $shell = $this->payment($user, 'Shell', 6420);
        $this->payment($user, 'Shell', 5000);
        $this->assertCount(4, $this->missing($user));

        $this->putJson("/api/bank-transactions/{$rent->id}/no-receipt", ['scope' => 'always'])->assertOk();
        $this->putJson("/api/bank-transactions/{$shell->id}/no-receipt", ['scope' => 'once'])->assertOk();
        $this->assertSame(['Shell'], $this->missing($user));
        $this->payment($user, 'Verhuurder', 90000, ['booked_on' => '2026-12-16']);
        $this->assertSame(['Shell'], $this->missing($user), 'later payments to the same name too');
        $this->getJson('/api/missing-receipts')->assertJsonCount(2, 'skipped');

        $this->putJson("/api/bank-transactions/{$rent->id}/no-receipt", ['scope' => null])->assertOk();
        $this->assertCount(4, $this->missing($user));
        $this->putJson("/api/bank-transactions/{$rent->id}/no-receipt", ['scope' => 'x'])->assertUnprocessable();
    }

    public function test_another_account_cannot_see_or_change_these_payments(): void
    {
        $payment = $this->payment($this->account(), 'Shell', 6420);
        $this->getJson('/api/missing-receipts')->assertUnauthorized();
        $this->putJson('/api/weekly-mail', ['enabled' => false])->assertUnauthorized();
        $this->assertSame([], $this->missing($this->account('other@example.test')));
        $this->putJson("/api/bank-transactions/{$payment->id}/no-receipt", ['scope' => 'always'])->assertNotFound();
        $this->assertNull($payment->fresh()->no_receipt);
    }

    public function test_the_link_in_the_mail_switches_only_this_users_mail_off(): void
    {
        $user = $this->account();
        $other = $this->account('other@example.test');
        $token = WeeklySummary::token($user->id);
        $this->postJson('/api/weekly-mail/unsubscribe', ['user' => $other->id, 'token' => $token])->assertForbidden();
        $this->getJson("/api/weekly-mail/unsubscribe?user={$user->id}&token=$token")->assertStatus(405);
        // The way mail apps call it: parameters in the address, a form body.
        $this->post("/api/weekly-mail/unsubscribe?user={$user->id}&token=$token", ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertNotNull($user->fresh()->weekly_mail_off_at);
        $this->assertNull($other->fresh()->weekly_mail_off_at);

        Sanctum::actingAs($user->fresh());
        $this->putJson('/api/weekly-mail', ['enabled' => true])->assertOk()->assertJson(['enabled' => true]);
        $this->assertNull($user->fresh()->weekly_mail_off_at);
        $this->putJson('/api/weekly-mail', ['enabled' => false])->assertOk();
        $this->assertNotNull($user->fresh()->weekly_mail_off_at);
    }

    public function test_the_mail_is_scheduled_on_friday_morning_dutch_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'users:weekly'));
        $due = function (string $at) use ($event) {
            $this->travelTo($at);

            return $event->isDue(app());
        };
        $this->assertTrue($due('2026-12-18 07:00:00'));
        $this->assertFalse($due('2026-12-18 06:00:00'));
        $this->assertFalse($due('2026-12-17 07:00:00'));
        $this->assertTrue($due('2026-07-03 06:00:00'), 'summer time');
    }
}
