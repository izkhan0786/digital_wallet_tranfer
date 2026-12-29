<?php

namespace Tests\Feature;

use App\Jobs\SendTransferCompletedNotification;
use App\Models\Transfer;
use App\Models\User;
use App\Services\JwtService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WalletTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $ali;
    private User $sara;
    private User $hamza;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->ali = User::query()->where('email', 'ali@wallet.test')->firstOrFail();
        $this->sara = User::query()->where('email', 'sara@wallet.test')->firstOrFail();
        $this->hamza = User::query()->where('email', 'hamza@wallet.test')->firstOrFail();
        $this->admin = User::query()->where('email', 'admin@wallet.test')->firstOrFail();
    }

    private function authHeader(User $user): array
    {
        $token = app(JwtService::class)->issueToken($user)['token'];

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_successful_instant_transfer_updates_balances_ledger_and_dispatches_job(): void
    {
        Queue::fake();

        $response = $this->withHeaders($this->authHeader($this->ali))
            ->postJson('/api/transfers', [
                'beneficiary_user_id' => $this->sara->id,
                'amount' => '15000.00',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', Transfer::STATUS_COMPLETED)
            ->assertJsonPath('data.amount', '15000.00');

        $this->assertEquals('235000.00', $this->ali->wallet()->first()->balance);
        $this->assertEquals('135000.00', $this->sara->wallet()->first()->balance);

        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $this->ali->wallet()->first()->id,
            'type' => 'debit',
            'amount' => '15000.00',
        ]);

        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $this->sara->wallet()->first()->id,
            'type' => 'credit',
            'amount' => '15000.00',
        ]);

        Queue::assertPushed(SendTransferCompletedNotification::class);
    }

    public function test_transfer_with_insufficient_balance_is_rejected(): void
    {
        $response = $this->withHeaders($this->authHeader($this->hamza))
            ->postJson('/api/transfers', [
                'beneficiary_user_id' => $this->ali->id,
                'amount' => '45000.00',
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('message', 'Insufficient available balance.');

        $this->assertEquals('30000.00', $this->hamza->wallet()->first()->balance);
        $this->assertEquals('250000.00', $this->ali->wallet()->first()->balance);
    }

    public function test_customer_cannot_cancel_another_customers_transfer(): void
    {
        $createResponse = $this->withHeaders($this->authHeader($this->ali))
            ->postJson('/api/transfers', [
                'beneficiary_user_id' => $this->sara->id,
                'amount' => '60000.00',
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.status', Transfer::STATUS_PENDING);

        $transferId = $createResponse->json('data.id');

        $cancelResponse = $this->withHeaders($this->authHeader($this->sara))
            ->postJson("/api/transfers/{$transferId}/cancel");

        $cancelResponse->assertForbidden();

        $this->assertDatabaseHas('transfers', [
            'id' => $transferId,
            'status' => Transfer::STATUS_PENDING,
        ]);
    }

    public function test_large_transfer_holds_funds_and_admin_can_approve(): void
    {
        Queue::fake();

        $createResponse = $this->withHeaders($this->authHeader($this->ali))
            ->postJson('/api/transfers', [
                'beneficiary_user_id' => $this->sara->id,
                'amount' => '75000.00',
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.status', Transfer::STATUS_PENDING);

        $this->assertEquals('175000.00', $this->ali->wallet()->first()->balance);
        $this->assertEquals('75000.00', $this->ali->wallet()->first()->held_balance);

        $transferId = $createResponse->json('data.id');

        $approveResponse = $this->withHeaders($this->authHeader($this->admin))
            ->patchJson("/api/admin/transfers/{$transferId}/approve");

        $approveResponse->assertOk()
            ->assertJsonPath('data.status', Transfer::STATUS_COMPLETED);

        $this->assertEquals('0.00', $this->ali->wallet()->first()->held_balance);
        $this->assertEquals('195000.00', $this->sara->wallet()->first()->balance);

        Queue::assertPushed(SendTransferCompletedNotification::class);
    }

    public function test_scheduled_command_expires_old_pending_transfers_and_returns_held_balance(): void
    {
        $createResponse = $this->withHeaders($this->authHeader($this->ali))
            ->postJson('/api/transfers', [
                'beneficiary_user_id' => $this->sara->id,
                'amount' => '60000.00',
            ]);

        $transferId = $createResponse->json('data.id');

        Transfer::query()
            ->whereKey($transferId)
            ->update(['expires_at' => now()->subMinute()]);

        $this->artisan('transfers:expire-pending')->assertSuccessful();

        $this->assertDatabaseHas('transfers', [
            'id' => $transferId,
            'status' => Transfer::STATUS_EXPIRED,
        ]);

        $this->assertEquals('250000.00', $this->ali->wallet()->first()->balance);
        $this->assertEquals('0.00', $this->ali->wallet()->first()->held_balance);
    }

    public function test_idempotent_transfer_request_only_debits_once(): void
    {
        $headers = array_merge($this->authHeader($this->ali), [
            'Idempotency-Key' => 'idem-test-key-001',
        ]);

        $first = $this->withHeaders($headers)->postJson('/api/transfers', [
            'beneficiary_user_id' => $this->sara->id,
            'amount' => '10000.00',
        ]);

        $second = $this->withHeaders($headers)->postJson('/api/transfers', [
            'beneficiary_user_id' => $this->sara->id,
            'amount' => '10000.00',
        ]);

        $first->assertCreated();
        $second->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'))
            ->assertJsonPath('meta.idempotent_replay', true);

        $this->assertEquals('240000.00', $this->ali->wallet()->first()->balance);
    }

    public function test_missing_jwt_returns_401_and_captcha_required_after_three_failed_logins(): void
    {
        $this->getJson('/api/wallet')->assertUnauthorized();

        for ($i = 0; $i < 3; $i++) {
            $res = $this->postJson('/api/login', [
                'email' => 'ali@wallet.test',
                'password' => 'wrong-password',
            ]);
            $res->assertUnauthorized();
        }

        $fourth = $this->postJson('/api/login', [
            'email' => 'ali@wallet.test',
            'password' => 'Password123!',
        ]);

        $fourth->assertUnprocessable()
            ->assertJsonPath('captcha_required', true);
    }
}
