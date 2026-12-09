<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_exposes_json_ld_machine_readable_contact_and_link_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('Vary', 'Accept')
            ->assertHeader('Link');

        $response->assertSee('<title>Riwaj Grand', false)
            ->assertSee('<meta name="description"', false)
            ->assertSee('<link rel="canonical"', false)
            ->assertSee(route('public.about'), false)
            ->assertSee(route('public.contact'), false)
            ->assertSee(route('public.policies.terms'), false)
            ->assertSee('document.modelContext', false)
            ->assertSee('registerTool', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"Organization"', false)
            ->assertSee('"@type":"WebSite"', false)
            ->assertSee('"@type":"WebPage"', false)
            ->assertSee('"@type":"Service"', false)
            ->assertSee('tel:+924235789000', false)
            ->assertSee('mailto:inquiries@riwajgrand.com', false);
    }

    public function test_json_ld_same_as_is_only_emitted_for_configured_verified_profiles(): void
    {
        config()->set('riwaj.same_as', []);

        $withoutProfiles = $this->get('/')->assertOk();
        $withoutProfiles->assertDontSee('"sameAs"', false);

        config()->set('riwaj.same_as', [
            'https://www.facebook.com/riwaj-grand-official',
            'https://www.instagram.com/riwajgrandofficial',
        ]);

        $withProfiles = $this->get('/')->assertOk();
        $withProfiles->assertSee('"sameAs":["https://www.facebook.com/riwaj-grand-official","https://www.instagram.com/riwajgrandofficial"]', false);
    }

    public function test_homepage_negotiates_markdown_when_requested(): void
    {
        $response = $this->get('/', ['Accept' => 'text/markdown']);

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('Vary', 'Accept')
            ->assertSee('# Riwaj Grand')
            ->assertSee('/venues')
            ->assertSee('/policies/privacy');
    }

    public function test_llms_txt_summarizes_public_pages_and_agent_endpoints(): void
    {
        $response = $this->get('/llms.txt');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('# Riwaj Grand')
            ->assertSee('/about')
            ->assertSee('/contact')
            ->assertSee('/policies/terms')
            ->assertSee('/sitemap.xml')
            ->assertSee('/.well-known/mcp/server-card.json')
            ->assertSee('/mcp/server-card')
            ->assertSee('/mcp');
    }

    public function test_sitemap_is_parseable_xml_and_returns_only_public_url_entries(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', false);

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response->getContent());
        libxml_clear_errors();

        $this->assertNotFalse($xml, 'The generated sitemap must be parseable XML.');

        $response->assertSee(route('public.policies.terms'), false)
            ->assertSee(route('public.policies.privacy'), false)
            ->assertSee(route('public.policies.cancellation'), false);
    }

    public function test_robots_declares_sitemap_and_content_signal_without_blocking_googlebot(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('User-agent: *', false)
            ->assertSee('Content-Signal: search=yes, ai-train=no', false)
            ->assertSee('Sitemap: '.url('/sitemap.xml'), false)
            ->assertDontSee("User-agent: Googlebot\nDisallow: /", false);
    }

    public function test_mcp_server_card_advertises_the_read_only_public_endpoint(): void
    {
        $response = $this->get('/.well-known/mcp/server-card.json');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('name', 'mohsin-gohar/riwaj-grand-public')
            ->assertJsonPath('version', '1.0.0')
            ->assertJsonPath('remotes.0.type', 'streamable-http')
            ->assertJsonPath('remotes.0.url', url('/mcp'))
            ->assertJsonPath('remotes.0.supportedProtocolVersions.0', '2025-06-18');

        $this->get('/mcp/server-card', ['Accept' => 'application/mcp-server-card+json'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/mcp-server-card+json')
            ->assertJsonPath('name', 'mohsin-gohar/riwaj-grand-public');
    }

    public function test_mcp_supports_initialize_tools_list_and_business_information(): void
    {
        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18'],
        ], ['Accept' => 'application/json, text/event-stream'])->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'mohsin-gohar/riwaj-grand-public');

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
        ], ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])->assertOk()
            ->assertJsonPath('result.tools.0.name', 'get_business_information')
            ->assertJsonPath('result.tools.1.name', 'search_public_venues');

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'get_business_information', 'arguments' => (object) []],
        ], ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertSee('+92 42 35789000');
    }

    public function test_mcp_get_is_rejected_when_server_does_not_offer_sse(): void
    {
        $this->get('/mcp')->assertStatus(405)->assertHeader('Allow', 'POST, OPTIONS');
    }

    public function test_mcp_rejects_cross_origin_requests(): void
    {
        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18'],
        ], [
            'Origin' => 'https://attacker.example',
            'Accept' => 'application/json, text/event-stream',
        ])->assertStatus(403);
    }

    public function test_mcp_preflight_allows_only_read_only_http_methods(): void
    {
        $this->call('OPTIONS', '/mcp')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Methods', 'POST, OPTIONS');
    }
}
