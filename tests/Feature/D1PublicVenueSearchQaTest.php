<?php

namespace Tests\Feature;

use App\Models\Hall;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class D1PublicVenueSearchQaTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'http://127.0.0.1:8789';
    private const PATH = '/internal/v1/public-venues';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function enable(): void
    {
        config(['d1_qa.public_venues_enabled'=>true,'d1_qa.public_venues_origin'=>self::ORIGIN,
            'd1_qa.public_venues_signing_key'=>str_repeat('42',32),'app.timezone'=>'UTC']);
    }

    private function search(array $args = [])
    {
        return $this->postJson('/mcp',['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call',
            'params'=>['name'=>'search_venues','arguments'=>$args]]);
    }

    private function fixture(): void
    {
        $tenant=Tenant::create(['name'=>'Native venue','slug'=>'native','city'=>'Lahore',
            'email'=>'native@example.test','is_active'=>true,'verification_status'=>'APPROVED',
            'subscription_status'=>'ACTIVE','marketplace_visible'=>true]);
        $venue=Venue::create(['tenant_id'=>$tenant->id,'name'=>'Native venue','slug'=>'native',
            'city'=>'Lahore','address'=>'Synthetic test address','is_active'=>true]);
        Hall::create(['tenant_id'=>$tenant->id,'venue_id'=>$venue->id,'name'=>'Native Hall','slug'=>'native-hall',
            'description'=>'Garden event','min_capacity'=>10,'max_capacity'=>100,'base_rent'=>1000,
            'is_active'=>true,'listing_status'=>Hall::LISTING_STATUS_LISTED]);
    }

    private function responseRow(): array
    {
        return ['name'=>'Alpha Hall','slug'=>'hall-a','tagline'=>'Outdoor','summary'=>'Garden reception',
            'city'=>'Lahore','minimumCapacity'=>10,'maximumCapacity'=>100];
    }

    public function test_default_native_search_is_preserved_and_never_calls_qa_transport(): void
    {
        Http::fake();$this->fixture();
        $this->search(['query'=>'garden','city'=>'Lahore'])->assertOk()
            ->assertJsonPath('result.structuredContent.count',1)
            ->assertJsonPath('result.structuredContent.venues.0.name','Native Hall');
        Http::assertNothingSent();
    }

    public function test_native_mariadb_eligibility_matches_the_d1_synthetic_boundary_fixture(): void
    {
        Http::fake();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 12:00:00', 'UTC'));
        $cases = [
            ['a','Alpha Hall',[], 'Lahore', 'Garden reception', 'Outdoor'],
            ['b','Beta Hall',[], 'Karachi', 'Garden reception', null],
            ['c','Grace Hall',['subscription_status'=>'GRACE_PERIOD','subscription_expires_at'=>'2026-12-30 12:00:00'],'Lahore',null,null],
            ['d','Trial Hall',['subscription_status'=>'TRIAL','trial_ends_at'=>'2027-01-02 12:00:00'],'Lahore',null,null],
            ['e','Expired Paid',['subscription_expires_at'=>'2026-12-30 11:59:59'],'Lahore',null,null],
            ['f','Expired Trial',['subscription_status'=>'TRIAL','trial_ends_at'=>'2027-01-02 11:59:59'],'Lahore',null,null],
            ['g','Hidden Hall',['marketplace_visible'=>false],'Lahore',null,null],
            ['h','Suspended Hall',['verification_status'=>'SUSPENDED'],'Lahore',null,null],
            ['k','Tenant Inactive',['is_active'=>false],'Lahore',null,null],
        ];
        foreach ($cases as [$id,$name,$overrides,$city,$description,$tagline]) {
            $tenant=Tenant::create(array_replace(['name'=>'Synthetic '.$id,'slug'=>'case-'.$id,'email'=>$id.'@example.test',
                'city'=>$city,'is_active'=>true,'verification_status'=>'APPROVED','subscription_status'=>'ACTIVE',
                'marketplace_visible'=>true],$overrides));
            $venue=Venue::create(['tenant_id'=>$tenant->id,'name'=>$name,'slug'=>'v-'.$id,'city'=>$city,
                'address'=>'Synthetic location','is_active'=>true]);
            Hall::create(['tenant_id'=>$tenant->id,'venue_id'=>$venue->id,'name'=>$name,'slug'=>'hall-'.$id,
                'min_capacity'=>10,'max_capacity'=>100,'base_rent'=>0,'listing_status'=>Hall::LISTING_STATUS_LISTED,
                'is_active'=>true,'description'=>$description,'tagline'=>$tagline]);
        }
        $all=$this->search()->assertOk()->assertJsonPath('result.structuredContent.count',4)->json('result.structuredContent.venues');
        $this->assertSame(['Alpha Hall','Beta Hall','Grace Hall','Trial Hall'],array_column($all,'name'));
        $this->assertSame(['name'=>'Alpha Hall','url'=>route('hall.showcase','hall-a'),'tagline'=>'Outdoor',
            'summary'=>'Garden reception','city'=>'Lahore','minimumCapacity'=>10,'maximumCapacity'=>100],$all[0]);
        $this->search(['query'=>'GARDEN','city'=>'lah'])->assertOk()->assertJsonPath('result.structuredContent.count',1)
            ->assertJsonPath('result.structuredContent.venues.0.name','Alpha Hall');
        Http::assertNothingSent();
    }

    public function test_real_mcp_route_reads_qa_projection_without_native_fallback_or_provider_url(): void
    {
        $this->fixture();$this->enable();
        Http::fake([self::ORIGIN.self::PATH=>Http::response(['code'=>'ok','data'=>['count'=>1,'venues'=>[$this->responseRow()]]])]);
        $this->search(['query'=>'GARDEN','city'=>'lah'])->assertOk()
            ->assertJsonPath('result.structuredContent.count',1)
            ->assertJsonPath('result.structuredContent.venues.0.name','Alpha Hall')
            ->assertJsonPath('result.structuredContent.venues.0.url',route('hall.showcase','hall-a'))
            ->assertJsonMissing(['name'=>'Native Hall']);
        Http::assertSentCount(1);
        Http::assertSent(function(Request $request){
            $this->assertSame(['query'=>'GARDEN','city'=>'lah'],$request->data());
            $canonical=implode("\n",['riwaj-d1-v1','riwaj-d1-local-qa','backend','POST',self::PATH,
                $request->header('X-Riwaj-Timestamp')[0],$request->header('X-Riwaj-Nonce')[0],hash('sha256',$request->body())]);
            $this->assertSame(hash_hmac('sha256',$canonical,hex2bin(str_repeat('42',32))),$request->header('X-Riwaj-Signature')[0]);
            return $request->url()===self::ORIGIN.self::PATH;
        });
    }

    public function test_unavailable_and_oversharing_or_mismatched_results_fail_closed(): void
    {
        $this->fixture();$this->enable();
        $row=$this->responseRow();
        Http::fake([self::ORIGIN.self::PATH=>Http::sequence()
            ->push('',503)
            ->push(['code'=>'ok','data'=>['count'=>1,'venues'=>[$row+['email'=>'private@example.test']]]])
            ->push(['code'=>'ok','data'=>['count'=>2,'venues'=>[$row]]])
            ->push(['code'=>'ok','data'=>['count'=>1,'venues'=>[array_replace($row,['city'=>'Karachi'])]]])
            ->push(['code'=>'ok','data'=>['count'=>0,'venues'=>[]]])]);
        for($i=0;$i<4;$i++)$this->search(['city'=>'Lahore'])->assertOk()->assertJsonPath('error.code',-32603)
            ->assertJsonMissing(['name'=>'Native Hall']);
        $this->search(['city'=>'Lahore'])->assertOk()->assertJsonPath('result.structuredContent.count',0);
    }

    public function test_unsupported_patterns_and_nonlocal_origin_are_not_sent(): void
    {
        $this->enable();Http::fake();
        $this->search(['query'=>'%'])->assertOk()->assertJsonPath('error.code',-32603);
        config(['d1_qa.public_venues_origin'=>'https://example.test']);
        $this->search()->assertOk()->assertJsonPath('error.code',-32603);
        Http::assertNothingSent();
    }

    public function test_transport_timeout_returns_protocol_error(): void
    {
        $this->enable();
        Http::fake([self::ORIGIN.self::PATH=>function(){throw new ConnectionException('Synthetic timeout');}]);
        $this->search()->assertOk()->assertJsonPath('error.code',-32603);
    }
}
