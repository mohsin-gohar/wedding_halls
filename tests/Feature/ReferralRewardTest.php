<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Referral;
use App\Models\ReferralConversion;
use App\Models\ReferralReward;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorWallet;
use App\Models\WalletTransaction;
use App\Services\ReferralRewardService;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Referral rewards are config-gated. These tests are self-contained: every
 * fixture is created locally and the shipped disabled default is asserted
 * before any test enables the feature.
 */
class ReferralRewardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // CustomerRegister assigns the spatie role during registration; roles
        // normally come from DatabaseSeeder, so create only what this test needs.
        Role::firstOrCreate(
            ['name' => 'ROLE_CUSTOMER', 'guard_name' => 'web']
        );
    }

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
            'phone' => '+92 300 '.str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT),
        ], $overrides));
    }

    private function tenant(): Tenant
    {
        return Tenant::create([
            'name' => 'Referral Reward Venues '.uniqid(),
            'slug' => 'referral-reward-'.uniqid(),
            'email' => 'referral-reward-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);
    }

    private function setupWithWallet(): array
    {
        $tenant = $this->tenant();
        $referrer = $this->customer([
            'email' => 'referrer-reward@example.com',
        ]);
        // tenant_id is intentionally not mass-assignable on User.
        $referrer->forceFill(['tenant_id' => $tenant->id])->save();
        $wallet = VendorWallet::create([
            'tenant_id' => $tenant->id,
            'user_id' => $referrer->id,
            'wallet_provider' => 'BANK_TRANSFER',
            'account_id' => 'WH-'.uniqid(),
            'account_name' => 'Referral Reward Account',
            'balance' => 0,
            'is_primary' => true,
        ]);

        $referral = app(ReferralService::class)->forUser($referrer);

        return [$referrer, $referral, $wallet];
    }

    private function conversionFor(Referral $referral, User $referred, string $status = ReferralConversion::STATUS_QUALIFIED): ReferralConversion
    {
        return ReferralConversion::create([
            'referral_id' => $referral->id,
            'referred_user_id' => $referred->id,
            'conversion_type' => 'CUSTOMER_REGISTRATION',
            'status' => $status,
            'source' => 'REFERRAL',
        ]);
    }

    public function test_rewards_are_inert_by_default(): void
    {
        $referrer = $this->customer(['email' => 'referrer-default@example.com']);
        $referred = $this->customer(['email' => 'friend-default@example.com']);
        $referral = app(ReferralService::class)->forUser($referrer);
        $conversion = $this->conversionFor($referral, $referred);

        $this->assertFalse((bool) config('referral.rewards_enabled', false));
        $this->assertNull(app(ReferralRewardService::class)->issueForConversion($conversion));

        $this->assertSame(0, ReferralReward::count());
        $this->assertSame(0, WalletTransaction::count());
        $this->assertSame(0, AuditLog::query()->where('action', 'REFERRAL_REWARD_ISSUED')->count());
    }

    public function test_qualified_conversion_is_rewarded_once_with_idempotent_replay(): void
    {
        config([
            'referral.rewards_enabled' => true,
            'referral.reward_type' => 'FIXED',
            'referral.reward_amount' => 500,
            'referral.reward_cap_per_customer' => 1,
            'referral.reward_ledger_source' => 'REFERRAL_REWARD',
        ]);

        [$referrer, $referral, $wallet] = $this->setupWithWallet();

        $friend = $this->customer(['email' => 'friend-reward@example.com']);
        $conversion = $this->conversionFor($referral, $friend);

        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);

        $reward = app(ReferralRewardService::class)->issueForConversion($conversion);

        $this->assertNotNull($reward);
        $this->assertSame(500.0, (float) $reward->amount);
        $this->assertSame(500.0, (float) $wallet->fresh()->balance, 'The wallet was credited exactly once.');

        $transaction = WalletTransaction::query()
            ->where('vendor_wallet_id', $wallet->id)
            ->firstOrFail();
        $this->assertSame('REFERRAL_REWARD', (string) $transaction->source);
        $this->assertSame(500.0, (float) $transaction->amount);

        $this->assertSame(1, ReferralReward::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'REFERRAL_REWARD_ISSUED']);

        // Idempotent replay: no second credit, same reward row.
        $replay = app(ReferralRewardService::class)->issueForConversion($conversion);
        $this->assertNotNull($replay);
        $this->assertSame((string) $reward->id, (string) $replay->id);
        $this->assertSame(1, ReferralReward::count());
        $this->assertSame(500.0, (float) $wallet->fresh()->balance, 'Replay must not credit twice.');
    }

    public function test_reward_is_blocked_for_self_referral_and_cap_reached(): void
    {
        config([
            'referral.rewards_enabled' => true,
            'referral.reward_type' => 'FIXED',
            'referral.reward_amount' => 500,
            'referral.reward_cap_per_customer' => 1,
            'referral.reward_ledger_source' => 'REFERRAL_REWARD',
        ]);

        // Self-referral: the referred identity is the same as the referrer.
        $selfReferrer = $this->customer(['email' => 'self-ref@example.com']);
        $selfReferral = app(ReferralService::class)->forUser($selfReferrer);
        $self = $this->conversionFor($selfReferral, $selfReferrer);
        $this->assertNull(app(ReferralRewardService::class)->issueForConversion($self));

        // Cap of 1 per customer: the second distinct conversion for the
        // same referrer is blocked.
        [$referrer, $referral] = $this->setupWithWallet();

        $firstFriend = $this->customer(['email' => 'cap-friend1@example.com']);
        $first = $this->conversionFor($referral, $firstFriend);
        $this->assertNotNull(app(ReferralRewardService::class)->issueForConversion($first));

        $secondFriend = $this->customer(['email' => 'cap-friend2@example.com']);
        $second = $this->conversionFor($referral, $secondFriend);
        $this->assertNull(app(ReferralRewardService::class)->issueForConversion($second));

        $this->assertSame(1, ReferralReward::count());
    }
}
