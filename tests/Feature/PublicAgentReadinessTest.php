<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicAgentReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_robots_declares_public_sitemap_and_content_signals(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Sitemap: '.url('/sitemap.xml'), false)
            ->assertSee('Content-Signal: search=yes, ai-train=no', false)
            ->assertSee('Disallow: /vendor/dashboard', false);
    }

    public function test_sitemap_contains_public_and_legal_pages_but_not_private_portals(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('home'), false)
            ->assertSee(route('public.about'), false)
            ->assertSee(route('public.contact'), false)
            ->assertSee(route('public.policies.terms'), false)
            ->assertSee(route('public.policies.privacy'), false)
            ->assertSee(route('public.policies.cancellation'), false)
            ->assertDontSee('/vendor/dashboard', false)
            ->assertDontSee('/customer/dashboard', false);
    }

    public function test_sitemap_has_stable_parseable_lastmod_for_each_url(): void
    {
        $first = $this->get('/sitemap.xml')->assertOk()->getContent();
        $xml = simplexml_load_string($first);
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $urls = $xml->xpath('//s:url');
        $this->assertNotEmpty($urls);
        foreach ($urls as $entry) {
            $this->assertNotEmpty((string) $entry->lastmod, (string) $entry->loc);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) $entry->lastmod);
        }
        $this->travel(3)->days();
        $this->assertSame($first, $this->get('/sitemap.xml')->assertOk()->getContent());
        $this->travelBack();
    }

    public function test_organization_emits_only_configured_same_as_profiles(): void
    {
        $profiles = ['https://social.example.test/riwaj', 'https://directory.example.test/riwaj'];
        config(['agent.same_as' => $profiles]);
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $schema = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($profiles, collect($schema['@graph'])->firstWhere('@type', 'Organization')['sameAs']);
    }

    public function test_llms_txt_and_markdown_homepage_are_available(): void
    {
        $this->get('/llms.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('# Riwaj Grand', false)
            ->assertSee(route('public.about'), false)
            ->assertSee(route('public.contact'), false)
            ->assertSee(route('agent.server-card'), false);

        $this->get('/index.md')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertSee('# Riwaj Grand', false)
            ->assertSee('cash-only', false);
    }

    public function test_homepage_negotiates_markdown_only_when_explicitly_requested(): void
    {
        $this->withHeaders(['Accept' => 'text/markdown'])
            ->get('/')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertSee('# Riwaj Grand', false);

        $this->withHeaders(['Accept' => 'text/html, text/markdown;q=0.5'])
            ->get('/')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8');

        $this->withHeaders(['Accept' => 'text/html, */*;q=0.8'])
            ->get('/')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    public function test_html_homepage_has_seo_metadata_schema_contact_links_and_link_header(): void
    {
        $response = $this->get('/')->assertOk();

        $response->assertSee('<meta name="description"', false)
            ->assertSee('<link rel="canonical"', false)
            ->assertSee('application/ld+json', false)
            ->assertDontSee('inquiries@riwajgrand.com', false)
            ->assertDontSee('35789000', false)
            ->assertDontSee('Registered under SECP Pakistan')
            ->assertSee(route('public.about'), false)
            ->assertSee(route('public.contact'), false)
            ->assertSee(route('public.policies.terms'), false)
            ->assertSee(route('public.policies.privacy'), false)
            ->assertSee(route('public.policies.cancellation'), false);

        $this->assertStringContainsString('text/markdown', (string) $response->headers->get('Link'));
        $this->assertStringContainsString('llms.txt', (string) $response->headers->get('Link'));
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));

        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'Homepage JSON-LD block was not found.');

        $schema = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        $types = array_column($schema['@graph'] ?? [], '@type');

        $this->assertContains('Organization', $types);
        $this->assertContains('WebSite', $types);
        $this->assertContains('CollectionPage', $types);

        $organization = collect($schema['@graph'])->firstWhere('@type', 'Organization');
        $this->assertArrayNotHasKey('email', $organization);
        $this->assertArrayNotHasKey('telephone', $organization);
        $this->assertArrayNotHasKey('address', $organization);
        $this->assertSame(route('public.contact'), $organization['contactPoint'][0]['url'] ?? null);
    }

    public function test_unverified_business_contacts_are_not_published(): void
    {
        config(['agent.contact_verified' => false, 'agent.email' => 'private@example.test', 'agent.telephone' => '+923001234567']);
        foreach (['/', '/contact', '/index.md', '/llms.txt', '/policies/privacy'] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('private@example.test')
                ->assertDontSee('35789000')
                ->assertDontSee('Plot 42, Main Boulevard')
                ->assertDontSee('Office 402, Beverly Centre');
        }
    }

    public function test_verified_contact_configuration_is_explicitly_published(): void
    {
        config(['agent.contact_verified' => true, 'agent.email' => 'business@example.test', 'agent.telephone' => '+923001234567']);
        $this->get('/contact')->assertOk()->assertSee('business@example.test')->assertSee('+923001234567');
        $this->get('/services')->assertOk()->assertSee('Approval of venue verification is separate from marketplace publication')
            ->assertDontSee('your wedding hall goes LIVE immediately');
    }

    public function test_mcp_server_card_is_published_with_read_only_tools(): void
    {
        $response = $this->get('/.well-known/mcp/server-card.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $card = $response->json();

        $this->assertSame('https://static.modelcontextprotocol.io/schemas/mcp-server-card/v1.json', $card['$schema'] ?? null);
        $this->assertSame('1.0', $card['version'] ?? null);
        $this->assertSame('2026-07-28', $card['protocolVersion'] ?? null);
        $this->assertSame('riwaj-grand-public', $card['name'] ?? null);
        $this->assertSame(route('agent.mcp'), $card['transport']['endpoint'] ?? null);
        $this->assertSame('streamable-http', $card['transport']['type'] ?? null);
        $this->assertSame(false, $card['authentication']['required'] ?? null);
        $this->assertSame(false, $card['capabilities']['tools']['listChanged'] ?? null);

        $standardCard = $this->getJson('/.well-known/mcp.json')
            ->assertOk()
            ->json();

        $this->assertSame('https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', $standardCard['$schema'] ?? null);
        $this->assertSame('io.github.mohsin-gohar/riwaj-grand-public', $standardCard['name'] ?? null);
        $this->assertSame(route('agent.mcp'), $standardCard['remotes'][0]['url'] ?? null);
        $this->assertContains('2026-07-28', $standardCard['remotes'][0]['supportedProtocolVersions'] ?? []);
    }

    public function test_mcp_supports_initialize_list_and_public_site_info_tools(): void
    {
        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1.0']],
        ])->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'riwaj-grand-public');

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
            'params' => (object) [],
        ])->assertOk()
            ->assertJsonPath('result.tools.0.name', 'get_site_info')
            ->assertJsonPath('result.tools.1.name', 'list_public_pages');

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'get_site_info', 'arguments' => (object) []],
        ])->assertOk()
            ->assertJsonPath('result.structuredContent.name', 'Riwaj Grand')
            ->assertJsonMissingPath('result.structuredContent.email')
            ->assertJsonPath('result.structuredContent.contactUrl', route('public.contact'))
            ->assertJsonPath('result.structuredContent.paymentPolicy', 'Cash-only; do not claim online card or payment-gateway support.');

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => ['name' => 'list_public_pages', 'arguments' => (object) []],
        ])->assertOk()
            ->assertJsonMissingPath('result.structuredContent.pages.0.private')
            ->assertJsonMissingPath('result.structuredContent.pages.0.customerId');
    }

    public function test_modern_mcp_discovery_and_tools_are_stateless_and_versioned(): void
    {
        $meta = [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
            'io.modelcontextprotocol/clientInfo' => ['name' => 'riwaj-test-client', 'version' => '1.0.0'],
        ];

        $response = $this->withHeaders([
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => 'server/discover',
        ])->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'server/discover',
            'params' => ['_meta' => $meta],
        ]);

        $response->assertOk()
            ->assertHeader('MCP-Protocol-Version', '2026-07-28')
            ->assertJsonPath('result.supportedVersions.0', '2026-07-28');

        // The serverInfo key itself contains dots and a slash, so read it by
        // direct array access instead of Laravel's dot-notation JSON path.
        $this->assertSame(
            'riwaj-grand-public',
            $response->json()['result']['_meta']['io.modelcontextprotocol/serverInfo']['name']
        );

        $this->withHeaders([
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => 'tools/list',
        ])->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/list',
            'params' => ['_meta' => $meta],
        ])->assertOk()
            ->assertJsonPath('result.cacheScope', 'public')
            ->assertJsonPath('result.tools.0.name', 'get_site_info');

        $this->withHeaders([
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => 'initialize',
        ])->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 14,
            'method' => 'initialize',
            'params' => ['_meta' => $meta],
        ])->assertOk()
            ->assertHeader('MCP-Protocol-Version', '2026-07-28')
            ->assertJsonPath('result.protocolVersion', '2026-07-28')
            ->assertJsonPath('result.serverInfo.name', 'riwaj-grand-public');

        $toolsCallResponse = $this->withHeaders([
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => 'tools/call',
            'Mcp-Name' => 'get_site_info',
        ])->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => ['name' => 'get_site_info', 'arguments' => (object) [], '_meta' => $meta],
        ]);

        $toolsCallResponse->assertOk()
            ->assertJsonPath('result.structuredContent.name', 'Riwaj Grand');

        $this->assertSame(
            'riwaj-grand-public',
            $toolsCallResponse->json()['result']['_meta']['io.modelcontextprotocol/serverInfo']['name']
        );

        $this->withHeaders([
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => 'tools/call',
            'Mcp-Name' => 'search_venues',
        ])->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 13,
            'method' => 'tools/call',
            'params' => ['name' => 'get_site_info', 'arguments' => (object) [], '_meta' => $meta],
        ])->assertStatus(400)
            ->assertJsonPath('error.code', -32020);
    }

    public function test_mcp_get_is_not_misrepresented_as_a_supported_stream(): void
    {
        $this->get('/mcp')->assertStatus(405);
    }
}
