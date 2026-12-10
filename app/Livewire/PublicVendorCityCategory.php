<?php

namespace App\Livewire;

use App\Models\Tenant;
use App\Models\VendorCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * SEO city + category landing pages for the vendor marketplace.
 *   /vendors/{city}
 *   /vendors/{city}/{category}
 * Real directory data only; no invented city/vendor content. Empty states
 * are honest; nothing is fabricated to fill a page.
 */
#[Layout('components.layouts.public')]
class PublicVendorCityCategory extends Component
{
    public string $citySlug = '';

    public string $cityName = '';

    public string $categorySlug = 'all';

    public string $categoryName = '';

    public function mount(string $city, ?string $category = null): void
    {
        $this->citySlug = Str::slug($city);
        $this->cityName = Str::title(str_replace('-', ' ', $this->citySlug));
        $this->categorySlug = $category ? Str::slug($category) : 'all';

        if ($this->categorySlug !== 'all') {
            $match = VendorCategory::query()->where('slug', $this->categorySlug)->first();
            $this->categoryName = $match?->name ?? Str::title(str_replace('-', ' ', $this->categorySlug));
        }
    }

    /** @return Collection<int, Tenant> */
    public function getVendorsProperty()
    {
        $query = Tenant::query()
            ->marketplaceVisible()
            ->with('vendorCategory')
            ->withCount(['vendorServices as services_count' => fn ($q) => $q->where('is_active', true)]);

        $cityTerm = strtolower(str_replace('-', ' ', $this->citySlug));
        $query->whereRaw('LOWER(city) = ?', [$cityTerm]);

        if ($this->categorySlug !== 'all') {
            $selectedIds = VendorCategory::query()->where('slug', $this->categorySlug)->pluck('id');
            $categoryIds = $selectedIds->merge(
                VendorCategory::query()->whereIn('parent_id', $selectedIds)->pluck('id')
            );
            $query->whereIn('vendor_category_id', $categoryIds);
        }

        return $query->orderByDesc('is_featured')->orderByDesc('rating_avg')->orderBy('name')->take(60)->get();
    }

    public function render()
    {
        $vendors = $this->vendors;

        $crumbs = [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Vendors', 'item' => route('public.vendors')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $this->cityName, 'item' => route('public.vendors.city', ['city' => $this->citySlug])],
        ];

        if ($this->categorySlug !== 'all') {
            $crumbs[] = [
                '@type' => 'ListItem',
                'position' => 4,
                'name' => $this->categoryName,
                'item' => route('public.vendors.city-category', ['city' => $this->citySlug, 'category' => $this->categorySlug]),
            ];
        }

        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $crumbs,
        ];

        $localBusinessSchemas = $vendors->map(function (Tenant $vendor): array {
            $url = route('public.vendor-profile', $vendor->slug);
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => 'LocalBusiness',
                'name' => $vendor->name,
                'url' => $url,
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressLocality' => $vendor->city,
                    'addressCountry' => 'PK',
                ],
                'areaServed' => $vendor->city,
            ];

            if ($vendor->phone) {
                $schema['telephone'] = $vendor->phone;
            }

            $image = $vendor->cover_image;
            if ($image && ! str_starts_with((string) $image, 'http') && ! str_starts_with((string) $image, '/')) {
                $image = asset('storage/'.$image);
            }
            if ($image) {
                $schema['image'] = $image;
            }

            if ((int) $vendor->rating_count > 0 && (float) $vendor->rating_avg > 0) {
                $schema['aggregateRating'] = [
                    '@type' => 'AggregateRating',
                    'ratingValue' => round((float) $vendor->rating_avg, 1),
                    'reviewCount' => (int) $vendor->rating_count,
                ];
            }

            return $schema;
        })->values()->all();

        $categoryPhrase = $this->categorySlug === 'all'
            ? 'Wedding & Event Vendors'
            : $this->categoryName;

        $title = ($this->categorySlug === 'all'
            ? "{$this->cityName} Wedding & Event Vendors"
            : "{$this->categoryName} in {$this->cityName}").' — Riwaj Grand Pakistan';

        $metaDescription = "Discover verified {$categoryPhrase} in {$this->cityName}. Compare portfolios, packages, ratings and transparent PKR pricing; send a quotation request on Riwaj Grand.";

        return view('livewire.public-vendor-city-category', [
            'vendors' => $vendors,
            'categoryPhrase' => $categoryPhrase,
            'breadcrumbSchema' => $breadcrumbSchema,
            'localBusinessSchemas' => $localBusinessSchemas,
        ])->layout('components.layouts.public', [
            'title' => $title,
            'metaDescription' => $metaDescription,
        ]);
    }
}
