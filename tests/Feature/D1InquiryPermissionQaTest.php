<?php

namespace Tests\Feature;

use App\Models\Hall;
use App\Models\ListingInquiry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorLocation;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class D1InquiryPermissionQaTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'http://127.0.0.1:8789';
    private const PATH = '/internal/v1/authorize-principal';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function hall(string $slug): Hall
    {
        $tenant = Tenant::create([
            'name' => $slug, 'slug' => $slug, 'email' => $slug.'@example.test',
            'city' => 'Lahore', 'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE', 'is_active' => true,
        ]);
        $venue = Venue::create([
            'tenant_id' => $tenant->id, 'name' => $slug, 'slug' => $slug,
            'city' => 'Lahore', 'address' => 'Synthetic test venue', 'is_active' => true,
        ]);
        return Hall::create([
            'tenant_id' => $tenant->id, 'venue_id' => $venue->id, 'name' => $slug,
            'slug' => $slug, 'min_capacity' => 10, 'max_capacity' => 100, 'base_rent' => 1000,
            'is_active' => true, 'listing_status' => Hall::LISTING_STATUS_LISTED,
        ]);
    }

    private function owner(Hall $hall, string $role = 'ROLE_TENANT_OWNER'): User
    {
        return User::create([
            'tenant_id' => $hall->tenant_id, 'name' => 'Synthetic owner',
            'email' => $role.$hall->slug.'@example.test', 'password' => bcrypt('synthetic-only'),
            'role' => $role, 'status' => 'ACTIVE', 'two_factor_enabled' => true,
        ]);
    }

    private function enable(): void
    {
        config([
            'd1_qa.principal_enabled' => true, 'd1_qa.principal_origin' => self::ORIGIN,
            'd1_qa.principal_signing_key' => str_repeat('42', 32), // synthetic test-only vector
        ]);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['2fa_verified' => $user->id]);
    }

    private function inquiry(Hall $hall, string $message): void
    {
        ListingInquiry::create([
            'tenant_id' => $hall->tenant_id, 'hall_id' => $hall->id,
            'name' => 'Synthetic customer', 'phone' => '03000000000',
            'message' => $message, 'purpose' => 'BOOKING', 'status' => 'NEW',
        ]);
    }

    public function test_disabled_route_has_no_remote_dependency_and_preserves_native_access(): void
    {
        Http::fake();
        $hall = $this->hall('disabled');
        $this->signIn($this->owner($hall));
        $this->get(route('vendor.listing-inquiries'))->assertOk();
        Http::assertNothingSent();
    }

    public function test_real_route_uses_signed_minimal_server_derived_scope_and_preserves_tenant_data(): void
    {
        $this->enable();
        $hall = $this->hall('allowed'); $other = $this->hall('foreign');
        $this->inquiry($hall, 'Only own inquiry'); $this->inquiry($other, 'Private other tenant');
        $owner = $this->owner($hall);
        Http::fake([self::ORIGIN.self::PATH => Http::response(['code'=>'ok', 'data'=>['allowed'=>true]])]);
        $this->signIn($owner);
        $this->get(route('vendor.listing-inquiries', ['hall'=>$hall->id, 'tenantId'=>$other->tenant_id,
            'permission'=>'roles.manage', 'userId'=>999]))->assertOk()->assertSee('Only own inquiry')->assertDontSee('Private other tenant');
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($owner, $hall) {
            $expected = [
                'userId'=>$owner->id, 'scope'=>'tenant', 'tenantId'=>$hall->tenant_id,
                'locationId'=>null, 'permission'=>'leads.view',
            ];
            $this->assertSame($expected, $request->data());
            $timestamp = $request->header('X-Riwaj-Timestamp')[0];
            $nonce = $request->header('X-Riwaj-Nonce')[0];
            $canonical = implode("\n", ['riwaj-d1-v1','riwaj-d1-local-qa','backend','POST',self::PATH,
                $timestamp,$nonce,hash('sha256',$request->body())]);
            $this->assertSame(hash_hmac('sha256',$canonical,hex2bin(str_repeat('42',32))), $request->header('X-Riwaj-Signature')[0]);
            return $request->url() === self::ORIGIN.self::PATH && $request->method() === 'POST';
        });
        $this->get(route('vendor.listing-inquiries', ['hall'=>$other->id]))->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_native_denials_and_mfa_precede_d1(): void
    {
        $this->enable(); Http::fake();
        $hall = $this->hall('denials');
        $this->get(route('vendor.listing-inquiries'))->assertRedirect(route('login'));
        $this->signIn($this->owner($hall, 'ROLE_ACCOUNTANT'));
        $this->get(route('vendor.listing-inquiries'))->assertForbidden();
        $owner = $this->owner($hall);
        $this->actingAs($owner)->withSession(['2fa_verified' => 0])
            ->get(route('vendor.listing-inquiries'))->assertRedirect();
        $branch = VendorLocation::create(['tenant_id'=>$hall->tenant_id, 'name'=>'Synthetic branch',
            'slug'=>'synthetic', 'city'=>'Lahore', 'address'=>'Synthetic address']);
        $owner->update(['vendor_location_id'=>$branch->id]);
        $this->signIn($owner->fresh());
        $this->get(route('vendor.listing-inquiries'))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_remote_revocation_and_malformed_or_unavailable_response_fail_closed(): void
    {
        $this->enable(); $hall = $this->hall('remote');
        $this->signIn($this->owner($hall));
        Http::fake([self::ORIGIN.self::PATH => Http::sequence()
            ->push(['code'=>'ok','data'=>['allowed'=>false]])
            ->push(['code'=>'ok','data'=>['allowed'=>'true']])
            ->push(['code'=>'ok','data'=>['allowed'=>true,'extra'=>'unexpected']])
            ->push('', 503)
            ->push(['code'=>'ok','data'=>['allowed'=>true]], 302)]);
        $url=route('vendor.listing-inquiries');
        $this->get($url)->assertForbidden();
        for ($i=0; $i<4; $i++) $this->get($url)->assertStatus(503);
    }

    public function test_actual_connection_exception_fails_closed(): void
    {
        $this->enable();
        $this->signIn($this->owner($this->hall('timeout')));
        Http::fake([self::ORIGIN.self::PATH => function () { throw new ConnectionException('Synthetic timeout'); }]);
        $this->get(route('vendor.listing-inquiries'))->assertStatus(503);
    }

    public function test_non_loopback_configuration_is_rejected_without_transport(): void
    {
        $this->enable(); Http::fake();
        config(['d1_qa.principal_origin'=>'https://example.test']);
        $this->signIn($this->owner($this->hall('origin')));
        $this->get(route('vendor.listing-inquiries'))->assertStatus(503);
        Http::assertNothingSent();
    }
}
