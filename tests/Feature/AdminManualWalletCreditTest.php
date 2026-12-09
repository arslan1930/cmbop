<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\InAppNotification;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Wallet\ManualWalletCreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminManualWalletCreditTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_role_id' => $role->id,
        ]);
        $user->roles()->attach($role->id);

        return $user->fresh();
    }

    private function makeWallet(User $user, string $roleName, float $balance = 10): Wallet
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return Wallet::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'balance' => $balance,
            'reserved_balance' => 0,
            'bonus_balance' => 0,
            'bonus_reserved' => 0,
            'debt_balance' => 0,
            'currency' => 'EUR',
        ]);
    }

    /**
     * @return array{admin: User, advertiser: User, wallet: Wallet, key: string}
     */
    private function creditSetup(): array
    {
        $admin = $this->makeUser('admin');
        $advertiser = $this->makeUser('advertiser');
        $wallet = $this->makeWallet($advertiser, 'advertiser', 25);

        return [
            'admin' => $admin,
            'advertiser' => $advertiser,
            'wallet' => $wallet,
            'key' => (string) Str::uuid(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $key, array $overrides = []): array
    {
        return array_merge([
            'amount' => 40.5,
            'reason' => 'Goodwill credit after support ticket 8821.',
            'user_note' => 'Refund for order #123',
            'idempotency_key' => $key,
        ], $overrides);
    }

    public function test_dossier_shows_manual_credit_form_and_defaults_to_advertiser_wallet(): void
    {
        $admin = $this->makeUser('admin');
        $user = $this->makeUser('advertiser');
        $publisherRole = Role::firstOrCreate(['name' => 'publisher']);
        $user->roles()->attach($publisherRole->id);

        $advWallet = $this->makeWallet($user, 'advertiser', 12.5);
        $this->makeWallet($user, 'publisher', 80);

        $html = $this->actingAs($admin)
            ->get(route('admin.finance.user', $user))
            ->assertOk()
            ->assertSee('Add funds manually')
            ->assertSee('Note to user')
            ->assertSee('Internal reason (admin only)')
            ->assertSee('name="reason"', false)
            ->assertSee('name="user_note"', false)
            ->assertSee('id="manualCreditWallet"', false)
            ->getContent();

        $this->assertStringContainsString(
            route('admin.finance.wallets.manual-credit', $advWallet),
            $html
        );
        $this->assertStringContainsString('Advertiser', $html);
        $this->assertStringContainsString('Publisher', $html);
    }

    public function test_admin_can_credit_wallet_and_ledger_updates(): void
    {
        $setup = $this->creditSetup();

        $this->actingAs($setup['admin'])
            ->from(route('admin.finance.user', $setup['advertiser']))
            ->post(
                route('admin.finance.wallets.manual-credit', $setup['wallet']),
                $this->payload($setup['key'])
            )
            ->assertRedirect(route('admin.finance.user', $setup['advertiser']))
            ->assertSessionHas('success');

        $setup['wallet']->refresh();
        $this->assertEqualsWithDelta(65.5, (float) $setup['wallet']->balance, 0.01);

        $tx = WalletTransaction::query()
            ->where('wallet_id', $setup['wallet']->id)
            ->where('type', WalletTransaction::TYPE_MANUAL_CREDIT)
            ->first();
        $this->assertNotNull($tx);
        $this->assertSame('credit', $tx->direction);
        $this->assertEqualsWithDelta(40.5, (float) $tx->amount, 0.01);
        $this->assertSame('Refund for order #123', $tx->description);
        $this->assertSame('Manual credit by admin', $tx->typeLabel());
        $this->assertSame($setup['admin']->id, (int) data_get($tx->meta, 'credited_by'));
        $this->assertSame('Goodwill credit after support ticket 8821.', data_get($tx->meta, 'reason'));
        $this->assertSame('Refund for order #123', data_get($tx->meta, 'user_note'));

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'finance.manual_credit',
            'user_id' => $setup['admin']->id,
        ]);
        $log = ActivityLog::query()->where('action', 'finance.manual_credit')->first();
        $this->assertNotNull($log);
        $this->assertSame($setup['wallet']->id, (int) data_get($log->properties, 'wallet_id'));
        $this->assertSame($setup['advertiser']->id, (int) data_get($log->properties, 'user_id'));
        $this->assertSame('Goodwill credit after support ticket 8821.', data_get($log->properties, 'reason'));
    }

    public function test_user_note_appears_in_transaction_list_and_notification(): void
    {
        $setup = $this->creditSetup();

        $this->actingAs($setup['admin'])
            ->post(
                route('admin.finance.wallets.manual-credit', $setup['wallet']),
                $this->payload($setup['key'], ['user_note' => 'Bonus for referral'])
            )
            ->assertRedirect();

        $this->actingAs($setup['advertiser'])
            ->getJson(route('advertiser.balance.transactions'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment([
                'description' => 'Bonus for referral',
                'type' => WalletTransaction::TYPE_MANUAL_CREDIT,
                'type_label' => 'Manual credit by admin',
            ]);

        $bell = InAppNotification::query()
            ->where('user_id', $setup['advertiser']->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($bell);
        $this->assertSame('Funds added to your wallet', $bell->title);
        $this->assertStringContainsString('Funds added to your wallet: €40.50 — Bonus for referral', (string) $bell->message);
        $this->assertStringNotContainsString('Goodwill credit after support ticket 8821.', (string) $bell->message);
        $this->assertStringNotContainsString('Goodwill credit after support ticket 8821.', (string) $bell->title);
    }

    public function test_empty_user_note_uses_neutral_description_and_keeps_reason_admin_only(): void
    {
        $setup = $this->creditSetup();
        $reason = 'Internal write-off from accounting batch 44.';

        $this->actingAs($setup['admin'])
            ->post(
                route('admin.finance.wallets.manual-credit', $setup['wallet']),
                $this->payload($setup['key'], [
                    'user_note' => '',
                    'reason' => $reason,
                ])
            )
            ->assertRedirect();

        $tx = WalletTransaction::query()->where('wallet_id', $setup['wallet']->id)->first();
        $this->assertNotNull($tx);
        $this->assertSame(ManualWalletCreditService::USER_DESCRIPTION_FALLBACK, $tx->description);
        $this->assertSame($reason, data_get($tx->meta, 'reason'));

        $json = $this->actingAs($setup['advertiser'])
            ->getJson(route('advertiser.balance.transactions'))
            ->assertOk()
            ->json('transactions');
        $this->assertNotEmpty($json);
        $this->assertSame(ManualWalletCreditService::USER_DESCRIPTION_FALLBACK, $json[0]['description']);
        $this->assertStringNotContainsString($reason, json_encode($json));

        $bell = InAppNotification::query()->where('user_id', $setup['advertiser']->id)->first();
        $this->assertNotNull($bell);
        $this->assertStringContainsString(
            'Funds added to your wallet: €40.50 — '.ManualWalletCreditService::USER_DESCRIPTION_FALLBACK,
            (string) $bell->message
        );
        $this->assertStringNotContainsString($reason, (string) $bell->message);
    }

    public function test_user_note_is_escaped_on_admin_ledger_output(): void
    {
        $setup = $this->creditSetup();
        $note = 'Refund <script>alert(1)</script> for #99';

        $this->actingAs($setup['admin'])
            ->post(
                route('admin.finance.wallets.manual-credit', $setup['wallet']),
                $this->payload($setup['key'], ['user_note' => $note])
            )
            ->assertRedirect();

        $tx = WalletTransaction::query()->where('wallet_id', $setup['wallet']->id)->first();
        $this->assertNotNull($tx);
        $this->assertSame('Refund alert(1) for #99', $tx->description);
        $this->assertStringNotContainsString('<script>', (string) $tx->description);

        $this->actingAs($setup['admin'])
            ->get(route('admin.finance.ledger', ['user_id' => $setup['advertiser']->id]))
            ->assertOk()
            ->assertSee('Refund alert(1) for #99')
            ->assertSee('Goodwill credit after support ticket 8821.')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_reason_is_required(): void
    {
        $setup = $this->creditSetup();

        $this->actingAs($setup['admin'])
            ->from(route('admin.finance.user', $setup['advertiser']))
            ->post(
                route('admin.finance.wallets.manual-credit', $setup['wallet']),
                $this->payload($setup['key'], ['reason' => 'no'])
            )
            ->assertRedirect(route('admin.finance.user', $setup['advertiser']))
            ->assertSessionHasErrors('reason');

        $this->assertEqualsWithDelta(25.0, (float) $setup['wallet']->fresh()->balance, 0.01);
        $this->assertSame(0, WalletTransaction::query()->count());
    }

    public function test_non_admin_cannot_credit(): void
    {
        $setup = $this->creditSetup();
        $advertiser = $setup['advertiser'];

        $this->actingAs($advertiser)
            ->post(
                route('admin.finance.wallets.manual-credit', $setup['wallet']),
                $this->payload($setup['key'])
            )
            ->assertForbidden();

        $this->app['auth']->logout();
        $this->app['auth']->forgetGuards();

        $this->post(
            route('admin.finance.wallets.manual-credit', $setup['wallet']),
            $this->payload((string) Str::uuid())
        )->assertRedirect(route('login'));

        $this->assertEqualsWithDelta(25.0, (float) $setup['wallet']->fresh()->balance, 0.01);
        $this->assertSame(0, WalletTransaction::query()->count());
    }

    public function test_negative_and_zero_amounts_are_rejected(): void
    {
        $setup = $this->creditSetup();

        foreach (['0', '0.00', '-5', '-0.01'] as $amount) {
            $this->actingAs($setup['admin'])
                ->post(
                    route('admin.finance.wallets.manual-credit', $setup['wallet']),
                    $this->payload((string) Str::uuid(), ['amount' => $amount])
                )
                ->assertSessionHasErrors('amount');
        }

        $this->assertEqualsWithDelta(25.0, (float) $setup['wallet']->fresh()->balance, 0.01);
        $this->assertSame(0, WalletTransaction::query()->count());
    }

    public function test_double_submit_does_not_double_credit(): void
    {
        $setup = $this->creditSetup();
        $url = route('admin.finance.wallets.manual-credit', $setup['wallet']);
        $payload = $this->payload($setup['key']);

        $this->actingAs($setup['admin'])->post($url, $payload)->assertRedirect();
        $this->actingAs($setup['admin'])
            ->post($url, $payload)
            ->assertRedirect()
            ->assertSessionHas('info');

        $setup['wallet']->refresh();
        $this->assertEqualsWithDelta(65.5, (float) $setup['wallet']->balance, 0.01);
        $this->assertSame(1, WalletTransaction::query()->where('wallet_id', $setup['wallet']->id)->count());
        $this->assertSame(1, InAppNotification::query()->where('user_id', $setup['advertiser']->id)->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'finance.manual_credit')->count());
    }

    public function test_publisher_wallet_credit_shows_note_on_publisher_ledger(): void
    {
        $admin = $this->makeUser('admin');
        $publisher = $this->makeUser('publisher');
        $wallet = $this->makeWallet($publisher, 'publisher', 5);
        $key = (string) Str::uuid();

        $this->actingAs($admin)
            ->post(
                route('admin.finance.wallets.manual-credit', $wallet),
                $this->payload($key, ['amount' => 15, 'user_note' => 'Correction for clawback'])
            )
            ->assertRedirect();

        $this->assertEqualsWithDelta(20.0, (float) $wallet->fresh()->balance, 0.01);

        $this->actingAs($publisher)
            ->getJson(route('publisher.balance.transactions'))
            ->assertOk()
            ->assertJsonFragment(['description' => 'Correction for clawback']);
    }
}
