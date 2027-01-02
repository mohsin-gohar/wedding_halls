<?php

namespace App\Http\Controllers;

use App\Models\Hall;
use App\Services\Experimental\D1PublicVenueSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublicAgentController extends Controller
{
    private const MCP_MODERN_VERSION = '2026-07-28';

    private const MCP_LEGACY_VERSION = '2025-11-25';

    /**
     * Prefer Markdown only when the client explicitly requests it and gives it
     * at least as much preference as HTML. Generic browser wildcard requests remain HTML.
     */
    public static function prefersMarkdown(Request $request): bool
    {
        $accept = (string) $request->header('Accept', '');
        $qualities = [];

        foreach (explode(',', $accept) as $part) {
            $segments = array_map('trim', explode(';', strtolower($part)));
            $mediaType = array_shift($segments);
            if (! $mediaType) {
                continue;
            }

            $quality = 1.0;
            foreach ($segments as $parameter) {
                if (preg_match('/^q\s*=\s*(0(?:\.\d+)?|1(?:\.0+)?)$/', $parameter, $matches)) {
                    $quality = (float) $matches[1];
                }
            }

            $qualities[$mediaType] = max($qualities[$mediaType] ?? 0.0, $quality);
        }

        $markdownQuality = $qualities['text/markdown'] ?? 0.0;
        $htmlQuality = $qualities['text/html'] ?? 0.0;

        return $markdownQuality > 0 && $markdownQuality >= $htmlQuality;
    }

    public function linkHeader(): string
    {
        return '<'.route('agent.home-markdown').'>; rel="alternate"; type="text/markdown"; title="Riwaj Grand homepage (Markdown)", '
            .'<'.route('agent.llms').'>; rel="describedby"; type="text/plain"';
    }

    public function homepageMarkdown(): Response
    {
        $base = rtrim(url('/'), '/');
        $content = <<<MARKDOWN
# Riwaj Grand

> Riwaj Grand is a Pakistan-focused wedding venue marketplace and venue-management platform. Visitors can discover wedding venues, browse vendors and event services, review public information, and send booking or inquiry requests.

## Primary pages

- [Home]({$base}/): Overview of the Riwaj Grand marketplace and platform.
- [Wedding venues]({$base}/venues): Browse publicly listed wedding halls and venues.
- [Marketplace]({$base}/marketplace): Explore the public venue and vendor marketplace.
- [Vendors]({$base}/vendors): Browse public vendor listings.
- [Packages]({$base}/packages): Explore published wedding packages.
- [Menus]({$base}/menus): Browse published menu information.
- [Services]({$base}/services): Explore event services.
- [Gallery]({$base}/gallery): View public event and venue imagery.
- [About]({$base}/about): Learn about Riwaj Grand.
- [FAQs]({$base}/faqs): Read frequently asked questions.
- [Contact]({$base}/contact): Submit an inquiry and find published contact details.
- [Terms of service]({$base}/policies/terms): Read the terms.
- [Privacy policy]({$base}/policies/privacy): Read the privacy policy.
- [Cancellation and refund policy]({$base}/policies/cancellation): Read the cancellation policy.
- [Public sitemap]({$base}/sitemap.xml): Enumerates indexable public URLs.
- [Robots policy]({$base}/robots.txt): Crawler access and content-use signals.

## Business identity

- Name: Riwaj Grand
- Description: Wedding venue marketplace and venue-management platform.
- Public inquiries: [Contact form]({$base}/contact).
- Service-area pages currently describe Lahore, Karachi, Islamabad, Rawalpindi, Faisalabad, and Multan.

## Guidance for agents

- Prefer the linked public pages as the source of current venue, vendor, package, and service information.
- Availability, capacity, listing status, and prices can change. Confirm current details on the relevant public page before presenting them as current.
- Do not infer private customer, staff, account, booking, or financial data from this public site.
- Public inquiry forms submit a request for follow-up; they do not confirm a booking or payment.
- Riwaj Grand's stated payment policy is cash-only. Do not represent this site as accepting online card or payment-gateway transactions.

MARKDOWN;

        return response($content, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'Vary' => 'Accept',
            'Link' => $this->linkHeader(),
        ]);
    }

    public function llms(): Response
    {
        $base = rtrim(url('/'), '/');
        $content = <<<TEXT
# Riwaj Grand

> Pakistan-focused wedding venue marketplace and venue-management platform.

Riwaj Grand helps visitors discover publicly listed wedding venues, browse vendors and event services, review public information, and submit inquiries. Its stated payment policy is cash-only; do not claim online card or payment-gateway support.

## Key pages

- [Homepage]({$base}/)
- [Wedding venues]({$base}/venues)
- [Marketplace]({$base}/marketplace)
- [Vendors]({$base}/vendors)
- [Packages]({$base}/packages)
- [Menus]({$base}/menus)
- [Services]({$base}/services)
- [Gallery]({$base}/gallery)
- [About]({$base}/about)
- [FAQs]({$base}/faqs)
- [Contact]({$base}/contact)
- [Terms]({$base}/policies/terms)
- [Privacy]({$base}/policies/privacy)
- [Cancellation and refund policy]({$base}/policies/cancellation)
- [Sitemap]({$base}/sitemap.xml)
- [Robots]({$base}/robots.txt)
- [Markdown homepage]({$base}/index.md)
- [MCP server card]({$base}/.well-known/mcp/server-card.json)
- [MCP endpoint]({$base}/mcp)

## Public contact

- [Contact inquiry form]({$base}/contact)

## Agent usage

Only public business and listing information is exposed through the public agent endpoints. Confirm availability and commercial details against the relevant live listing. Public inquiry submission is not a booking confirmation. Do not attempt to access private dashboards or private customer, staff, booking, or financial records.

TEXT;

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'Link' => '<'.route('agent.home-markdown').'>; rel="alternate"; type="text/markdown"',
        ]);
    }

    /**
     * Current Server Card extension shape: identity, version and remote
     * connection details only. Tools are discovered at runtime over MCP.
     */
    public function serverCard(): JsonResponse
    {
        return response()->json([
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json',
            'name' => 'io.github.mohsin-gohar/riwaj-grand-public',
            'version' => '1.0.0',
            'title' => 'Riwaj Grand Public Information',
            'description' => 'Public read-only venue and business information for Riwaj Grand.',
            'websiteUrl' => url('/'),
            'repository' => [
                'url' => 'https://github.com/mohsin-gohar/wedding_halls',
                'source' => 'github',
            ],
            'icons' => [[
                'src' => asset('images/riwaj-grand-mark.png'),
                'mimeType' => 'image/png',
                'sizes' => ['192x192'],
            ]],
            'remotes' => [[
                'type' => 'streamable-http',
                'url' => route('agent.mcp'),
                'supportedProtocolVersions' => [
                    self::MCP_MODERN_VERSION,
                    self::MCP_LEGACY_VERSION,
                ],
            ]],
        ], 200, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => 'Accept, Content-Type',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * SEP-1649 draft Server Card shape. The exact well-known path and schema
     * URL are retained for scanners and clients implementing this proposal.
     */
    public function legacyServerCard(): JsonResponse
    {
        return response()->json([
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/mcp-server-card/v1.json',
            'version' => '1.0',
            'protocolVersion' => self::MCP_MODERN_VERSION,
            'name' => 'riwaj-grand-public',
            'title' => 'Riwaj Grand Public Information',
            'description' => 'Read-only public discovery tools for Riwaj Grand wedding venues, vendors, and site information.',
            'websiteUrl' => url('/'),
            'iconUrl' => asset('images/riwaj-grand-mark.png'),
            'documentationUrl' => route('agent.llms'),
            'transport' => [
                'type' => 'streamable-http',
                'endpoint' => route('agent.mcp'),
            ],
            'capabilities' => [
                'tools' => ['listChanged' => false],
            ],
            'authentication' => [
                'required' => false,
                'schemes' => [],
            ],
            'supportedProtocolVersions' => [
                self::MCP_MODERN_VERSION,
                self::MCP_LEGACY_VERSION,
            ],
        ], 200, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Read-only dual-era MCP endpoint. The modern 2026-07-28 protocol is
     * stateless and uses per-request metadata; legacy 2025 clients retain
     * initialize compatibility.
     */
    public function mcp(Request $request): Response|JsonResponse
    {
        $origin = $request->headers->get('Origin');
        $headers = $this->mcpCorsHeaders($request);

        if ($request->isMethod('OPTIONS')) {
            return response('', 204, $headers);
        }

        if ($request->isMethod('GET')) {
            return response('', 405, $headers + ['Allow' => 'POST, OPTIONS']);
        }

        if (! $this->originIsAllowed($origin, $request)) {
            return response()->json(['error' => 'Origin not allowed.'], 403, $headers);
        }

        $message = $request->json()->all();
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => is_array($message) ? ($message['id'] ?? null) : null,
                'error' => ['code' => -32600, 'message' => 'Invalid Request'],
            ], 400, $headers);
        }

        $method = $message['method'];
        $hasId = array_key_exists('id', $message);
        $id = $message['id'] ?? null;
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $protocolVersion = $request->header('MCP-Protocol-Version');
        $modern = $protocolVersion === self::MCP_MODERN_VERSION;

        if (! $hasId && str_starts_with($method, 'notifications/')) {
            return response('', 202, $headers);
        }

        if ($protocolVersion !== null && ! in_array($protocolVersion, [
            self::MCP_MODERN_VERSION,
            self::MCP_LEGACY_VERSION,
            '2025-06-18',
        ], true)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32022,
                    'message' => 'Unsupported protocol version.',
                    'data' => ['supportedVersions' => [self::MCP_MODERN_VERSION, self::MCP_LEGACY_VERSION]],
                ],
            ], 400, $headers);
        }

        if ($modern) {
            $meta = is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
            $metaVersion = $meta['io.modelcontextprotocol/protocolVersion'] ?? null;
            $clientCapabilities = $meta['io.modelcontextprotocol/clientCapabilities'] ?? null;
            $headerMethod = $request->header('Mcp-Method');
            $headerName = $request->header('Mcp-Name');

            if (
                $metaVersion !== self::MCP_MODERN_VERSION
                || ! is_array($clientCapabilities)
                || $headerMethod !== $method
                || ($method === 'tools/call' && (! is_string($params['name'] ?? null) || $headerName !== $params['name']))
            ) {
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => [
                        'code' => -32020,
                        'message' => 'Header mismatch: required MCP request headers or protocol metadata do not match the JSON-RPC body.',
                    ],
                ], 400, $headers);
            }
        }

        $serverInfo = [
            'name' => 'riwaj-grand-public',
            'title' => 'Riwaj Grand Public Information',
            'version' => '1.0.0',
        ];
        $instructions = 'Read-only public information only. Never treat an inquiry as a confirmed booking or payment. Private customer, staff, booking, and financial records are not exposed.';

        try {
            if ($modern) {
                $result = match ($method) {
                    'initialize' => [
                        'protocolVersion' => self::MCP_MODERN_VERSION,
                        'capabilities' => ['tools' => ['listChanged' => false]],
                        'serverInfo' => $serverInfo,
                        'instructions' => $instructions,
                    ],
                    'server/discover' => [
                        'supportedVersions' => [self::MCP_MODERN_VERSION, self::MCP_LEGACY_VERSION],
                        'capabilities' => ['tools' => ['listChanged' => false]],
                        'instructions' => $instructions,
                        'ttlMs' => 300000,
                        'cacheScope' => 'public',
                        '_meta' => ['io.modelcontextprotocol/serverInfo' => $serverInfo],
                    ],
                    'tools/list' => [
                        'tools' => $this->toolDefinitions(),
                        'ttlMs' => 300000,
                        'cacheScope' => 'public',
                        '_meta' => ['io.modelcontextprotocol/serverInfo' => $serverInfo],
                    ],
                    'tools/call' => $this->callTool(
                        (string) ($params['name'] ?? ''),
                        is_array($params['arguments'] ?? null) ? $params['arguments'] : []
                    ) + [
                        '_meta' => ['io.modelcontextprotocol/serverInfo' => $serverInfo],
                    ],
                    default => null,
                };
            } else {
                $requestedLegacyVersion = $params['protocolVersion'] ?? self::MCP_LEGACY_VERSION;
                $negotiatedLegacyVersion = in_array($requestedLegacyVersion, [
                    self::MCP_LEGACY_VERSION,
                    '2025-06-18',
                ], true) ? $requestedLegacyVersion : self::MCP_LEGACY_VERSION;

                $result = match ($method) {
                    'initialize' => [
                        'protocolVersion' => $negotiatedLegacyVersion,
                        'capabilities' => ['tools' => ['listChanged' => false]],
                        'serverInfo' => $serverInfo,
                        'instructions' => $instructions,
                    ],
                    'ping' => new \stdClass,
                    'tools/list' => ['tools' => $this->toolDefinitions()],
                    'tools/call' => $this->callTool(
                        (string) ($params['name'] ?? ''),
                        is_array($params['arguments'] ?? null) ? $params['arguments'] : []
                    ),
                    default => null,
                };
            }

            if ($result === null) {
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => ['code' => -32601, 'message' => 'Method not found'],
                ], $modern ? 404 : 200, $headers);
            }

            $headers['MCP-Protocol-Version'] = $modern ? self::MCP_MODERN_VERSION : ($protocolVersion ?: self::MCP_LEGACY_VERSION);

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $result,
            ], 200, $headers);
        } catch (Throwable $exception) {
            Log::warning('Public MCP request failed', [
                'method' => $method,
                'exception' => get_class($exception),
            ]);

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => ['code' => -32603, 'message' => 'The public information request could not be completed.'],
            ], 200, $headers);
        }
    }

    private function callTool(string $name, array $arguments): array
    {
        $data = match ($name) {
            'get_site_info' => $this->siteInformation(),
            'list_public_pages' => $this->publicPages(),
            'search_venues' => $this->searchVenues($arguments),
            default => null,
        };

        if ($data === null) {
            return [
                'content' => [['type' => 'text', 'text' => 'Unknown tool.']],
                'isError' => true,
            ];
        }

        return [
            'content' => [[
                'type' => 'text',
                'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]],
            'structuredContent' => $data,
            'isError' => false,
        ];
    }

    private function siteInformation(): array
    {
        $info = [
            'name' => config('agent.name'),
            'description' => config('agent.description'),
            'url' => url('/'),
            'contactUrl' => route('public.contact'),
            'sameAs' => config('agent.same_as', []),
            'paymentPolicy' => 'Cash-only; do not claim online card or payment-gateway support.',
        ];
        if (config('agent.contact_verified')) {
            foreach (['email', 'telephone'] as $field) {
                if (filled(config('agent.'.$field))) {
                    $info[$field] = config('agent.'.$field);
                }
            }
            $address = array_filter(config('agent.address', []), static fn ($value) => filled($value));
            if (filled($address['streetAddress'] ?? null)) {
                $info['address'] = $address;
            }
        }

        return $info;
    }

    private function publicPages(): array
    {
        $pages = [
            ['title' => 'Home', 'path' => route('home'), 'description' => 'Marketplace overview and featured public listings.'],
            ['title' => 'Wedding venues', 'path' => route('public.venues'), 'description' => 'Browse publicly listed wedding venues.'],
            ['title' => 'Marketplace', 'path' => route('marketplace'), 'description' => 'Public marketplace discovery.'],
            ['title' => 'Vendors', 'path' => route('public.vendors'), 'description' => 'Browse public vendor listings.'],
            ['title' => 'Packages', 'path' => route('public.packages'), 'description' => 'Published wedding packages.'],
            ['title' => 'Menus', 'path' => route('public.menus'), 'description' => 'Published menu information.'],
            ['title' => 'Services', 'path' => route('public.services'), 'description' => 'Public event services.'],
            ['title' => 'Gallery', 'path' => route('public.gallery'), 'description' => 'Public venue and event gallery.'],
            ['title' => 'About', 'path' => route('public.about'), 'description' => 'About Riwaj Grand.'],
            ['title' => 'FAQs', 'path' => route('public.faqs'), 'description' => 'Public frequently asked questions.'],
            ['title' => 'Contact', 'path' => route('public.contact'), 'description' => 'Public inquiries and business contact details.'],
            ['title' => 'Terms', 'path' => route('public.policies.terms'), 'description' => 'Terms of service.'],
            ['title' => 'Privacy', 'path' => route('public.policies.privacy'), 'description' => 'Privacy policy.'],
            ['title' => 'Cancellation policy', 'path' => route('public.policies.cancellation'), 'description' => 'Cancellation and refund policy.'],
            ['title' => 'Sitemap', 'path' => route('sitemap'), 'description' => 'XML sitemap of indexable public URLs.'],
            ['title' => 'LLMs guide', 'path' => route('agent.llms'), 'description' => 'Agent-readable site guide.'],
        ];

        return ['pages' => $pages];
    }

    private function searchVenues(array $arguments): array
    {
        $term = trim((string) ($arguments['query'] ?? ''));
        $city = trim((string) ($arguments['city'] ?? ''));

        if (mb_strlen($term) > 100 || mb_strlen($city) > 80) {
            throw new \InvalidArgumentException('Search input is too long.');
        }

        if (config('d1_qa.public_venues_enabled') === true) {
            return app(D1PublicVenueSearch::class)->search($term, $city);
        }

        $query = Hall::query()
            ->publicVisible()
            ->whereHas('tenant', fn ($tenant) => $tenant->marketplaceVisible())
            ->with('venue');

        if ($term !== '') {
            $query->where(function ($builder) use ($term): void {
                $like = '%'.$term.'%';
                $builder->where('name', 'like', $like)
                    ->orWhere('tagline', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }

        if ($city !== '') {
            $query->whereHas('venue', fn ($venue) => $venue->where('city', 'like', '%'.$city.'%'));
        }

        $venues = $query->orderBy('name')
            ->limit(10)
            ->get(['id', 'venue_id', 'name', 'slug', 'tagline', 'description', 'min_capacity', 'max_capacity'])
            ->map(fn (Hall $hall): array => [
                'name' => $hall->name,
                'url' => route('hall.showcase', $hall->slug),
                'tagline' => $hall->tagline,
                'summary' => $hall->description,
                'city' => $hall->venue?->city,
                'minimumCapacity' => $hall->min_capacity,
                'maximumCapacity' => $hall->max_capacity,
            ])
            ->values()
            ->all();

        return ['count' => count($venues), 'venues' => $venues];
    }

    private function toolDefinitions(): array
    {
        return [
            [
                'name' => 'get_site_info',
                'title' => 'Get Riwaj Grand site information',
                'description' => 'Returns the public business identity, description, published contact details, and cash-only payment policy.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name' => 'list_public_pages',
                'title' => 'List public website pages',
                'description' => 'Lists key public pages and their canonical URLs. Does not expose authenticated portal routes.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name' => 'search_venues',
                'title' => 'Search public wedding venues',
                'description' => 'Searches only active, approved, marketplace-visible venue listings. Returns public names, descriptions, city, capacity, and listing URLs; never returns private owner, customer, booking, or financial data.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Optional words to match against venue name, tagline, or public description.', 'maxLength' => 100],
                        'city' => ['type' => 'string', 'description' => 'Optional city filter.', 'maxLength' => 80],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
        ];
    }

    private function mcpCorsHeaders(Request $request): array
    {
        $origin = $request->headers->get('Origin');
        $allowedOrigin = $origin
            ? ($this->originIsAllowed($origin, $request) ? $origin : null)
            : '*';

        $headers = [
            'Access-Control-Allow-Methods' => 'POST, GET, OPTIONS',
            'Access-Control-Allow-Headers' => 'Accept, Content-Type, MCP-Protocol-Version, Mcp-Method, Mcp-Name, Mcp-Session-Id, Last-Event-Id',
            'Access-Control-Expose-Headers' => 'MCP-Protocol-Version',
            'Access-Control-Max-Age' => '86400',
            'Vary' => 'Origin',
            'Cache-Control' => 'no-store',
        ];

        if ($allowedOrigin !== null) {
            $headers['Access-Control-Allow-Origin'] = $allowedOrigin;
        }

        return $headers;
    }

    private function originIsAllowed(?string $origin, Request $request): bool
    {
        if (! $origin) {
            return true;
        }

        $origin = rtrim($origin, '/');
        $parts = parse_url($origin);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return false;
        }

        $requestOrigin = strtolower(rtrim($request->getSchemeAndHttpHost(), '/'));
        if (hash_equals($requestOrigin, strtolower($origin))) {
            return true;
        }

        $configuredOrigins = array_map('strtolower', config('agent.mcp_allowed_origins', []));

        return in_array(strtolower($origin), $configuredOrigins, true);
    }
}
