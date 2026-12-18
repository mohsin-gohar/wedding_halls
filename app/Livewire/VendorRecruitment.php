<?php

namespace App\Livewire;

use App\Models\VendorCategory;
use App\Rules\ClamAvClean;
use App\Services\AttributionService;
use App\Services\VendorRecruitmentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.public', ['title' => 'Vendor Recruitment — Riwaj Grand'])]
class VendorRecruitment extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $businessName = '';

    public string $email = '';

    public string $phone = '';

    public string $city = '';

    public ?int $vendorCategoryId = null;

    public string $categorySlug = '';

    public string $services = '';

    public string $message = '';

    public string $websiteHoneypot = '';

    public array $documents = [];

    public bool $isSubmitted = false;

    public ?string $error = null;

    public function updatedVendorCategoryId(): void
    {
        $this->categorySlug = (string) VendorCategory::query()->whereKey($this->vendorCategoryId)->value('slug');
    }

    public function submit(): void
    {
        $throttleKey = 'vendor-recruitment|'.request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->error = 'Too many applications. Please try again in a minute.';

            return;
        }
        RateLimiter::hit($throttleKey, 60);

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'businessName' => ['required', 'string', 'min:3', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'min:10', 'max:25'],
            'city' => ['nullable', 'string', 'max:80'],
            'vendorCategoryId' => ['nullable', 'integer', 'exists:vendor_categories,id'],
            'services' => ['nullable', 'string', 'max:3000'],
            'message' => ['nullable', 'string', 'max:3000'],
            'documents' => ['array', 'max:5'],
            'documents.*' => ['bail', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120', new ClamAvClean],
            // Hidden honeypot; real applicants leave this empty.
            'websiteHoneypot' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            // The recruitment record is created first; uploads are private and
            // never exposed through public storage. Validation above scans them
            // before storage when ClamAV is enabled.
            $documentRecords = [];
            // Documents are staged after validation; failed inserts leave only
            // orphaned private files, never public or fabricated evidence.
            $application = app(VendorRecruitmentService::class)->submit([
                'name' => trim($validated['name']),
                'business_name' => trim($validated['businessName']),
                'email' => trim($validated['email']),
                'phone' => trim($validated['phone']),
                'city' => trim((string) ($validated['city'] ?? '')) ?: null,
                'vendor_category_id' => $validated['vendorCategoryId'] ?? null,
                'category_slug' => $this->categorySlug ?: null,
                'services' => $validated['services'] ?? null,
                'message' => $validated['message'] ?? null,
                'website_honeypot' => $validated['websiteHoneypot'] ?? null,
                'documents' => $documentRecords,
                'attribution' => app(AttributionService::class)->current(),
            ]);

            $storedDocuments = [];
            foreach ($this->documents as $file) {
                $path = $file->store('vendor-applications/'.$application->id, 'local');
                $storedDocuments[] = [
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'path' => $path,
                    // No download route is exposed; an authorized admin flow
                    // must check scanning + authorization before downloads.
                    'scan_status' => config('services.clamav.enabled', false) ? 'PENDING' : 'EXTERNAL_SCAN_REQUIRED',
                ];
            }

            if ($storedDocuments !== []) {
                $application->update(['documents' => $storedDocuments]);
            }

            $this->isSubmitted = true;
            $this->error = null;
            $this->reset(['name', 'businessName', 'email', 'phone', 'city', 'services', 'message', 'documents', 'websiteHoneypot']);
        } catch (\InvalidArgumentException $exception) {
            $this->error = $exception->getMessage();
        } catch (UniqueConstraintViolationException) {
            $this->error = 'An application with this email or phone number already exists.';
        }
    }

    public function render()
    {
        return view('livewire.vendor-recruitment', [
            'categories' => VendorCategory::query()->whereNull('parent_id')->where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }
}
