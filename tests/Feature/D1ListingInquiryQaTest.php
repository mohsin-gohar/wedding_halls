<?php

namespace Tests\Feature;

use App\Livewire\PublicHallDetails;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class D1ListingInquiryQaTest extends TestCase
{
    use RefreshDatabase;
    private const ORIGIN = 'http://127.0.0.1:8789';
    private const PATH = '/internal/v1/listing-inquiry';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function hall(string $slug): Hall
    {
        $tenant=Tenant::create(['name'=>$slug,'slug'=>$slug,'email'=>$slug.'@example.test','city'=>'Lahore',
            'verification_status'=>'APPROVED','subscription_status'=>'ACTIVE','is_active'=>true,'marketplace_visible'=>false]);
        $venue=Venue::create(['tenant_id'=>$tenant->id,'name'=>$slug,'slug'=>$slug,'city'=>'Lahore','address'=>'Synthetic location','is_active'=>true]);
        return Hall::create(['tenant_id'=>$tenant->id,'venue_id'=>$venue->id,'name'=>'Synthetic Hall','slug'=>$slug,
            'min_capacity'=>10,'max_capacity'=>100,'base_rent'=>1000,'is_active'=>true,'listing_status'=>Hall::LISTING_STATUS_LISTED]);
    }

    private function enable(): void
    {
        config(['d1_qa.listing_inquiry_enabled'=>true,'d1_qa.listing_inquiry_origin'=>self::ORIGIN,
            'd1_qa.listing_inquiry_signing_key'=>str_repeat('42',32),'d1_qa.listing_inquiry_scope_key'=>str_repeat('43',32),
            'app.timezone'=>'UTC']);
    }

    private function draft(Hall $hall)
    {
        return Livewire::test(PublicHallDetails::class,['slug'=>$hall->slug])->set('inquiryName','Synthetic guest')
            ->set('inquiryPhone','03000000000')->set('inquiryEmail','guest@example.test')
            ->set('inquiryMessage','Synthetic inquiry only.');
    }

    private function assertNoNativeInquiryWrites(): void
    {
        $this->assertDatabaseCount('listing_inquiries',0);
        $this->assertDatabaseMissing('lead_attributions',['lead_type'=>'VENDOR_INQUIRY']);
        $this->assertDatabaseMissing('audit_logs',['action'=>'LISTING_INQUIRY']);
        $this->assertDatabaseCount('bookings',0);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_default_native_path_and_attribution_remain_unchanged(): void
    {
        Http::fake();$hall=$this->hall('native');
        $this->draft($hall)->call('submitInquiry')->assertHasNoErrors();
        $this->assertDatabaseHas('listing_inquiries',['hall_id'=>$hall->id,'status'=>'NEW']);
        $this->assertDatabaseHas('lead_attributions',['tenant_id'=>$hall->tenant_id,'lead_type'=>'VENDOR_INQUIRY']);
        $this->assertDatabaseHas('audit_logs',['tenant_id'=>$hall->tenant_id,'action'=>'LISTING_INQUIRY']);
        Http::assertNothingSent();
    }

    public function test_qa_guest_write_uses_signed_server_scope_and_native_inquiry_rows_are_not_written(): void
    {
        $this->enable();$hall=$this->hall('enabled');
        Http::fake([self::ORIGIN.self::PATH=>Http::response(['code'=>'ok','data'=>['saved'=>true,'inquiryId'=>(string)Str::uuid(),'replayed'=>false]])]);
        $component=$this->draft($hall);
        $requestKey=$component->get('d1InquiryRequestKey');
        $this->assertTrue(Str::isUuid($requestKey));
        $component->call('submitInquiry')->assertHasNoErrors()
            ->assertSet('inquiryFeedback','Your inquiry has been saved for venue staff to review. This is not a confirmed booking.')
            ->assertSet('inquiryName','');
        $this->assertNotSame($requestKey,$component->get('d1InquiryRequestKey'));
        Http::assertSentCount(1);Http::assertSent(function(Request $request)use($hall,$requestKey){
            $data=$request->data();
            $this->assertSame($requestKey,$data['requestKey']);
            $this->assertSame($hall->id,$data['hallId']);$this->assertSame($hall->tenant_id,$data['tenantId']);
            $this->assertSame('guest@example.test',$data['email']);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$data['scope']);
            $this->assertArrayNotHasKey('user_id',$data);
            $this->assertArrayHasKey('first_touch',$data['attribution']);
            $canonical=implode("\n",['riwaj-d1-v1','riwaj-d1-local-qa','backend','POST',self::PATH,
                $request->header('X-Riwaj-Timestamp')[0],$request->header('X-Riwaj-Nonce')[0],hash('sha256',$request->body())]);
            $this->assertSame(hash_hmac('sha256',$canonical,hex2bin(str_repeat('42',32))),$request->header('X-Riwaj-Signature')[0]);
            return $request->url()===self::ORIGIN.self::PATH;
        });
        $this->assertNoNativeInquiryWrites();
    }

    public function test_unknown_outcome_preserves_request_key_and_form_and_retry_does_not_fallback(): void
    {
        $this->enable();$hall=$this->hall('retry');
        Http::fake([self::ORIGIN.self::PATH=>Http::sequence()->push('',503)
            ->push(['code'=>'ok','data'=>['saved'=>true,'inquiryId'=>(string)Str::uuid(),'replayed'=>true]])]);
        $component=$this->draft($hall);
        $key=$component->get('d1InquiryRequestKey');
        $component->call('submitInquiry')->assertHasErrors(['inquiryMessage'])->assertSet('inquiryFeedback',null)
            ->assertSet('inquiryName','Synthetic guest')->assertSet('d1InquiryRequestKey',$key);
        $component->call('submitInquiry')->assertSet('inquiryName','')
            ->assertSet('inquiryFeedback','Your inquiry has been saved for venue staff to review. This is not a confirmed booking.');
        $requests=Http::recorded();
        $this->assertCount(2,$requests);
        $this->assertSame($key,$requests[0][0]->data()['requestKey']);$this->assertSame($key,$requests[1][0]->data()['requestKey']);
        $this->assertSame($requests[0][0]->data()['scope'],$requests[1][0]->data()['scope']);
        $this->assertNoNativeInquiryWrites();
    }

    public function test_validation_stale_hall_and_rate_limit_precede_transport(): void
    {
        $this->enable();Http::fake();
        $hall=$this->hall('stale');$component=$this->draft($hall);
        $component->set('inquiryMessage','x')->call('submitInquiry')->assertHasErrors(['inquiryMessage']);
        $hall->update(['listing_status'=>'WITHDRAWN']);
        $component->set('inquiryMessage','Synthetic inquiry only.')->call('submitInquiry')->assertHasErrors(['inquiryMessage']);
        $hall->update(['listing_status'=>'LISTED']);
        $key='listing-inquiry:127.0.0.1:'.$hall->id;
        \Illuminate\Support\Facades\RateLimiter::clear($key);
        for($i=0;$i<5;$i++)\Illuminate\Support\Facades\RateLimiter::hit($key,60);
        $component->call('submitInquiry')->assertHasErrors(['inquiryMessage']);
        Http::assertNothingSent();$this->assertNoNativeInquiryWrites();
    }
}
