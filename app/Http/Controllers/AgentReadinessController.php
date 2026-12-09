<?php

namespace App\Http\Controllers;

use App\Models\Hall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AgentReadinessController extends Controller
{
    /**
     * A concise, factual Markdown representation of the public homepage.
     */
    public function homeMarkdown(Request $request): Response
    {
        $contact = config('riwaj.contact', []);
        $base = rtrim(url('/'), '/');
        $description = "Riwaj Grand is a Pakistan-focused wedding venue and event-services marketplace with public venue discovery, wedding packages, catering menus, vendor services and booking availability.";

        $markdown = implode("\n", [
            '# Riwaj Grand — Riwayat bhi, Jiddat bhi',
            '',
            $description,
            '',
            '## Public pages',
            "- Home: {$base}/",
            "- About: {$base}/about",
            "- Venues: {$base}/venues",
            "- Marketplace: {$base}/marketplace",
            "- Vendors: {$base}/vendors",
            "- Gallery: {$base}/gallery",
            "- Packages: {$base}/packages",
            "- Menus: {$base}/menus",
            "- Services: {$base}/services",
            "- FAQs: {$base}/faqs",
            "- Check availability: {$base}/check-availability",
            "- Contact: {$base}/contact",
            "- Terms: {$base}/policies/terms",
            "- Privacy: {$base}/policies/privacy",
            "- Cancellation and refunds: {$base}/policies/cancellation",
            '',
            '## Contact',
            '- Headquarters: '.($contact['address'] ?? 'Plot 42, Main Boulevard, Gulberg III, Lahore, Pakistan'),
            '- Phone: '.($contact['telephone'] ?? '+92 42 35789000'),
            ...(! empty($contact['email']) ? ['- Email: '.$contact['email']] : []),
            '',
            "## Discovery",
            "- Sitemap: {$base}/sitemap.xml",
            "- Robots: {$base}/robots.txt",
            "- LLM guide: {$base}/llms.txt",
            "- Read-only MCP endpoint: {$base}/mcp",
            '',
            '> Venue inventory, availability, prices and event-specific terms can change. Confirm these details on the relevant public venue page or through the Contact page.',
            '',
        ]);

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
            'Vary' => 'Accept',
            'Link' => $this->homepageLinkHeader(),
        ]);
    }

    /**
     * A crawler-oriented site guide, intentionally limited to public pages.
     */
    public function llms(): Response
    {
        $base = rtrim(url('/'), '/');
        $contact = config('riwaj.contact', []);

        $content = implode("\n", [
            '# Riwaj Grand',
            '',
            '> Riwaj Grand is a Pakistan-focused wedding venue and event-services marketplace. The site helps visitors discover public wedding venues, browse event services and catering, review packages, and check availability.',
            '',
            '## Key pages',
            "- Homepage: {$base}/",
            "- About Riwaj Grand: {$base}/about",
            "- Public venues: {$base}/venues",
            "- Marketplace: {$base}/marketplace",
            "- Public vendors: {$base}/vendors",
            "- Gallery: {$base}/gallery",
            "- Wedding packages: {$base}/packages",
            "- Catering menus: {$base}/menus",
            "- Event services: {$base}/services",
            "- Frequently asked questions: {$base}/faqs",
            "- Availability: {$base}/check-availability",
            "- Contact: {$base}/contact",
            "- Terms of service: {$base}/policies/terms",
            "- Privacy policy: {$base}/policies/privacy",
            "- Cancellation and refund policy: {$base}/policies/cancellation",
            '',
            '## Contact details',
            '- Business: Riwaj Grand',
            '- Headquarters: '.($contact['address'] ?? 'Plot 42, Main Boulevard, Gulberg III, Lahore, Pakistan'),
            '- Telephone: '.($contact['telephone'] ?? '+92 42 35789000'),
            ...(! empty($contact['email']) ? ['- Email: '.$contact['email']] : []),
            '',
            '## Machine-readable discovery',
            "- XML sitemap: {$base}/sitemap.xml",
            "- Robots policy: {$base}/robots.txt",
            "- JSON-LD: homepage and public venue detail pages",
            "- WebMCP: browser tools are registered when the browser exposes the experimental WebMCP API",
            "- MCP Server Card (recommended): {$base}/mcp/server-card",
            "- Legacy Server Card alias: {$base}/.well-known/mcp/server-card.json",
            "- Read-only MCP HTTP endpoint: {$base}/mcp",
            '',
            '## Crawl guidance',
            '- Prefer public pages listed in the sitemap.',
            '- Do not crawl authenticated dashboards, customer workspaces, vendor ERP pages, or private documents.',
            '- Venue availability, capacity, pricing and listing details should be checked on the current public venue page.',
            '',
        ]);

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * MCP Server Card discovery document (current SEP-2127 extension schema).
     */
    public function serverCard(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $base = rtrim(url('/'), '/');
        $card = [
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json',
            'name' => 'mohsin-gohar/riwaj-grand-public',
            'version' => '1.0.0',
            'description' => 'Read-only public business information and approved wedding venue discovery for Riwaj Grand.',
            'title' => 'Riwaj Grand Public Discovery',
            'websiteUrl' => $base,
            'repository' => [
                'url' => 'https://github.com/mohsin-gohar/wedding_halls',
                'source' => 'github',
            ],
            'remotes' => [[
                'type' => 'streamable-http',
                'url' => $base.'/mcp',
                'supportedProtocolVersions' => ['2025-06-18', '2025-03-26'],
            ]],
        ];

        $requestedType = strtolower((string) $request->header('Accept'));
        $contentType = str_contains($requestedType, 'application/mcp-server-card+json')
            ? 'application/mcp-server-card+json'
            : 'application/json';

        $response = response()->json($card, 200, [
            'Content-Type' => $contentType,
            'Vary' => 'Accept',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET',
            'Access-Control-Allow-Headers' => 'Content-Type, If-None-Match',
            'Access-Control-Expose-Headers' => 'ETag',
            'Cache-Control' => 'public, max-age=3600',
        ]);
        $response->setEtag(hash('sha256', json_encode($card, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: ''));
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Minimal stateless, read-only Streamable HTTP MCP endpoint.
     */
    public function mcp(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $contentType = strtolower((string) $request->header('Content-Type'));
        $accept = strtolower((string) $request->header('Accept'));

        if (! str_contains($contentType, 'application/json')) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32600, 'message' => 'Content-Type must be application/json.'],
            ], 415, ['Access-Control-Allow-Origin' => '*']);
        }

        if (! str_contains($accept, 'application/json') || ! str_contains($accept, 'text/event-stream')) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32600, 'message' => 'Accept must allow application/json and text/event-stream.'],
            ], 406, ['Access-Control-Allow-Origin' => '*']);
        }

        $payload = $request->json()->all();

        if (! is_array($payload) || ($payload['jsonrpc'] ?? null) !== '2.0') {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $payload['id'] ?? null,
                'error' => ['code' => -32600, 'message' => 'Invalid JSON-RPC 2.0 request.'],
            ], 400);
        }

        $method = $payload['method'] ?? null;
        $id = $payload['id'] ?? null;
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
        $protocolVersion = $method === 'initialize'
            ? null
            : (string) $request->header('MCP-Protocol-Version', '2025-03-26');

        if ($protocolVersion !== null && ! in_array($protocolVersion, ['2025-06-18', '2025-03-26'], true)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => ['code' => -32600, 'message' => 'Unsupported MCP-Protocol-Version.'],
            ], 400, ['Access-Control-Allow-Origin' => '*']);
        }

        // JSON-RPC notifications do not receive a response body.
        if (is_string($method) && str_starts_with($method, 'notifications/')) {
            return response('', 202, [
                'Access-Control-Allow-Origin' => '*',
                'MCP-Protocol-Version' => $protocolVersion ?? '2025-06-18',
            ]);
        }

        if (! is_string($method) || ! array_key_exists('id', $payload)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => ['code' => -32600, 'message' => 'A request method and id are required.'],
            ], 400);
        }

        if ($method === 'initialize') {
            $requestedVersion = $params['protocolVersion'] ?? '2025-06-18';
            $supportedVersions = ['2025-06-18', '2025-03-26'];
            $protocolVersion = in_array($requestedVersion, $supportedVersions, true)
                ? $requestedVersion
                : '2025-06-18';

            return $this->mcpResult($id, [
                'protocolVersion' => $protocolVersion,
                'capabilities' => ['tools' => new \stdClass()],
                'serverInfo' => [
                    'name' => 'mohsin-gohar/riwaj-grand-public',
                    'title' => 'Riwaj Grand Public Discovery',
                    'version' => '1.0.0',
                ],
                'instructions' => 'Read-only public discovery. Never use this server to attempt account access, booking mutations or payment operations.',
            ], $protocolVersion);
        }

        if ($method === 'ping') {
            return $this->mcpResult($id, new \stdClass(), $protocolVersion);
        }

        if ($method === 'tools/list') {
            return $this->mcpResult($id, [
                'tools' => $this->toolDefinitions(),
            ], $protocolVersion);
        }

        if ($method === 'tools/call') {
            $toolName = $params['name'] ?? '';
            $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

            if ($toolName === 'get_business_information') {
                return $this->mcpResult($id, [
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode($this->businessInformation(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ]],
                    'isError' => false,
                ], $protocolVersion);
            }

            if ($toolName === 'search_public_venues') {
                $results = $this->searchPublicVenues($arguments);

                return $this->mcpResult($id, [
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode($results, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ]],
                    'isError' => false,
                ], $protocolVersion);
            }

            return $this->mcpResult($id, [
                'content' => [[
                    'type' => 'text',
                    'text' => 'Unknown tool. Available tools: get_business_information, search_public_venues.',
                ]],
                'isError' => true,
            ], $protocolVersion);
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => -32601, 'message' => 'Method not found.'],
        ], 200);
    }

    /**
     * Data used by JSON-LD and public read-only tools.
     */
    public function businessInformation(): array
    {
        $contact = config('riwaj.contact', []);
        $base = rtrim(url('/'), '/');

        return [
            'name' => 'Riwaj Grand',
            'tagline' => 'Riwayat bhi, Jiddat bhi',
            'description' => 'A Pakistan-focused wedding venue and event-services marketplace for public venue discovery, catering, wedding packages, event services and availability enquiries.',
            'url' => $base,
            'address' => $contact['address'] ?? 'Plot 42, Main Boulevard, Gulberg III, Lahore, Pakistan',
            'telephone' => $contact['telephone'] ?? '+92 42 35789000',
            'email' => $contact['email'] ?? null,
            'contact_url' => $base.'/contact',
            'public_pages' => [
                'venues' => $base.'/venues',
                'marketplace' => $base.'/marketplace',
                'vendors' => $base.'/vendors',
                'packages' => $base.'/packages',
                'menus' => $base.'/menus',
                'services' => $base.'/services',
                'about' => $base.'/about',
                'faqs' => $base.'/faqs',
            ],
        ];
    }

    private function searchPublicVenues(array $arguments): array
    {
        $query = trim((string) ($arguments['query'] ?? ''));
        $city = trim((string) ($arguments['city'] ?? ''));
        $guestCount = filter_var($arguments['guest_count'] ?? null, FILTER_VALIDATE_INT);

        $venues = Hall::query()
            ->with(['venue'])
            ->publicVisible()
            ->whereHas('tenant', fn ($tenant) => $tenant->where('tenants.marketplace_visible', true))
            ->when($query !== '', function ($builder) use ($query): void {
                $builder->where(function ($nested) use ($query): void {
                    $nested->where('halls.name', 'like', '%'.$query.'%')
                        ->orWhere('halls.description', 'like', '%'.$query.'%');
                });
            })
            ->when($city !== '', fn ($builder) => $builder->whereHas('venue', fn ($venue) => $venue->where('city', 'like', '%'.$city.'%')))
            ->when($guestCount !== false && $guestCount !== null && $guestCount > 0, fn ($builder) => $builder->where('halls.max_capacity', '>=', $guestCount))
            ->orderBy('halls.name')
            ->limit(10)
            ->get();

        return [
            'count' => $venues->count(),
            'venues' => $venues->map(fn (Hall $hall) => [
                'name' => $hall->name,
                'url' => route('hall.showcase', $hall->slug),
                'city' => $hall->venue?->city,
                'area' => $hall->venue?->area,
                'address' => $hall->venue?->address,
                'minimum_capacity' => $hall->min_capacity,
                'maximum_capacity' => $hall->max_capacity,
            ])->values()->all(),
            'note' => 'Only active, listed, approved and marketplace-visible venues are returned. Confirm availability, prices and booking terms on the venue page.',
        ];
    }

    private function toolDefinitions(): array
    {
        return [
            [
                'name' => 'get_business_information',
                'title' => 'Get Riwaj Grand business information',
                'description' => 'Returns public business identity, contact details and important public page URLs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new \stdClass(),
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name' => 'search_public_venues',
                'title' => 'Search public wedding venues',
                'description' => 'Find active, listed and approved public venues by text, city or minimum guest capacity. Does not create bookings or disclose private tenant data.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Words in the venue name or public description.'],
                        'city' => ['type' => 'string', 'description' => 'City in which to find a venue.'],
                        'guest_count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000, 'description' => 'Minimum guest capacity required.'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
        ];
    }

    private function mcpResult(string|int|null $id, array|\stdClass $result, ?string $protocolVersion = '2025-06-18'): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ], 200, [
            'Access-Control-Allow-Origin' => rtrim(url('/'), '/'),
            'MCP-Protocol-Version' => $protocolVersion ?? '2025-06-18',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function homepageLinkHeader(): string
    {
        return '<'.url('/llms.txt').'>; rel="describedby"; type="text/plain", <'.url('/').'>; rel="alternate"; type="text/markdown"';
    }
}
