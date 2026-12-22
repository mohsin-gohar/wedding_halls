<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorRecruitmentApplication extends Model
{
    use HasUuids;

    public const DOCUMENT_SCAN_CLEAN = 'CLAMAV_VERIFIED_CLEAN';

    public const STATUSES = ['PENDING', 'REVIEWING', 'ONBOARDING', 'APPROVED', 'REJECTED', 'COMPLETED'];

    public const ONBOARDING_ITEMS = [
        'profile_completed' => 'Complete business profile',
        'services_added' => 'Add services/packages',
        'portfolio_added' => 'Add verified portfolio work',
        'documents_verified' => 'Vendor documents verified',
        'category_assigned' => 'Vendor category assigned',
        'verification_completed' => 'Vendor verification completed',
        'agreement_reviewed' => 'Vendor agreement reviewed',
        'marketplace_approved' => 'Existing marketplace approval obtained',
    ];

    protected $fillable = [
        'name', 'business_name', 'email', 'phone', 'phone_hash', 'city',
        'vendor_category_id', 'category_slug', 'services', 'message',
        'website_honeypot', 'status', 'documents', 'document_requirements',
        'onboarding_checklist', 'profile_completion', 'reviewed_by_user_id',
        'reviewed_at', 'admin_notes', 'rejection_reason', 'converted_tenant_id',
        'attribution', 'audit_history',
    ];

    protected $casts = [
        'documents' => 'array',
        'document_requirements' => 'array',
        'onboarding_checklist' => 'array',
        'attribution' => 'array',
        'audit_history' => 'array',
        'reviewed_at' => 'datetime',
        'profile_completion' => 'integer',
    ];

    /** @param array<string, mixed> $checklist */
    public static function onboardingProgress(array $checklist): int
    {
        $known = array_intersect_key($checklist, self::ONBOARDING_ITEMS);

        return (int) round(count(array_filter($known)) / count(self::ONBOARDING_ITEMS) * 100);
    }

    public static function documentHasVerifiedScan(mixed $document): bool
    {
        return is_array($document) && ($document['scan_status'] ?? null) === self::DOCUMENT_SCAN_CLEAN;
    }

    public function vendorCategory(): BelongsTo
    {
        return $this->belongsTo(VendorCategory::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function convertedTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'converted_tenant_id');
    }
}
