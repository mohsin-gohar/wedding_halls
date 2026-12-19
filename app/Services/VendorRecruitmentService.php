<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Models\VendorRecruitmentApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VendorRecruitmentService
{
    /** @param array<string, mixed> $data */
    public function submit(array $data): VendorRecruitmentApplication
    {
        // Honeypot abuse rejection: respond without revealing detection.
        if (trim((string) ($data['website_honeypot'] ?? '')) !== '') {
            throw new \InvalidArgumentException('The application could not be submitted.');
        }

        $email = mb_strtolower(trim((string) $data['email']));
        $phoneDigits = preg_replace('/\D/', '', (string) $data['phone']) ?? '';

        if (VendorRecruitmentApplication::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw new \InvalidArgumentException('An application with this email address already exists.');
        }

        $phoneHash = $phoneDigits !== '' ? hash('sha256', $phoneDigits) : null;

        if ($phoneHash !== null && VendorRecruitmentApplication::query()->where('phone_hash', $phoneHash)->exists()) {
            throw new \InvalidArgumentException('An application with this phone number already exists.');
        }

        $checklist = array_fill_keys(array_keys(VendorRecruitmentApplication::ONBOARDING_ITEMS), false);
        if (! empty($data['vendor_category_id'])) {
            $checklist['category_assigned'] = true;
        }

        return DB::transaction(function () use ($data, $email, $checklist, $phoneHash): VendorRecruitmentApplication {
            $application = VendorRecruitmentApplication::create([
                ...$data,
                'email' => $email,
                'phone_hash' => $phoneHash,
                'status' => 'PENDING',
                'document_requirements' => $this->documentRequirements($data['category_slug'] ?? null),
                'onboarding_checklist' => $checklist,
                'profile_completion' => VendorRecruitmentApplication::onboardingProgress($checklist),
                'audit_history' => [[
                    'event' => 'APPLICATION_SUBMITTED',
                    'at' => now()->toIso8601String(),
                    'actor_user_id' => null,
                ]],
            ]);

            app(AttributionService::class)->recordLead('VENDOR_RECRUITMENT', (string) $application->id, [
                'user_id' => auth()->id(),
                'converted_at' => now(),
            ]);

            AuditLog::log(
                'VENDOR_RECRUITMENT_APPLICATION_SUBMITTED',
                "Vendor recruitment application [{$application->id}] submitted for [{$application->business_name}].",
                null,
                'VendorRecruitmentApplication',
                (string) $application->id
            );

            $this->notifyAdmins($application, 'Vendor recruitment application submitted', 'A new vendor application is ready for review.');

            return $application;
        });
    }

    public function transition(string $id, string $status, int $adminUserId, ?string $reason = null, ?string $notes = null): VendorRecruitmentApplication
    {
        if (! in_array($status, VendorRecruitmentApplication::STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid recruitment status.');
        }

        if ($status === 'REJECTED' && (trim((string) $reason) === '' || mb_strlen(trim((string) $reason)) > 1000)) {
            throw ValidationException::withMessages(['rejectionReasons.'.$id => 'Enter a rejection reason of 1 to 1,000 characters.']);
        }

        return DB::transaction(function () use ($id, $status, $adminUserId, $reason, $notes): VendorRecruitmentApplication {
            $application = VendorRecruitmentApplication::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            // Safe transitions; never bypass marketplace verification/approval.
            $allowed = match ($application->status) {
                'PENDING' => ['REVIEWING', 'ONBOARDING', 'APPROVED', 'REJECTED'],
                'REVIEWING' => ['ONBOARDING', 'APPROVED', 'REJECTED'],
                'ONBOARDING' => ['APPROVED', 'REJECTED', 'COMPLETED'],
                'APPROVED' => ['ONBOARDING', 'COMPLETED'],
                'REJECTED' => ['REVIEWING'],
                'COMPLETED' => [],
                default => [],
            };

            if (! in_array($status, $allowed, true)) {
                throw new \InvalidArgumentException("Cannot transition from [{$application->status}] to [{$status}].");
            }

            $payload = [
                'status' => $status,
                'reviewed_by_user_id' => $adminUserId,
                'reviewed_at' => now(),
                'admin_notes' => $notes ?? $application->admin_notes,
                'rejection_reason' => $status === 'REJECTED' ? trim((string) $reason) : null,
            ];

            $application->update($payload);
            $this->appendAudit($application, 'STATUS_'.$status, $adminUserId, $reason);

            AuditLog::log(
                'VENDOR_RECRUITMENT_'.$status,
                "Vendor recruitment application [{$application->id}] moved to [{$status}].",
                $application->converted_tenant_id,
                'VendorRecruitmentApplication',
                (string) $application->id
            );

            $this->notifyApplicant($application, 'Vendor application update', "Your vendor application status is now {$status}.");

            return $application->fresh();
        });
    }

    public function assignCategory(string $id, ?int $categoryId, int $adminUserId): void
    {
        DB::transaction(function () use ($id, $categoryId, $adminUserId): void {
            $application = VendorRecruitmentApplication::query()->lockForUpdate()->findOrFail($id);
            $category = $categoryId === null ? null : VendorCategory::query()->where('is_active', true)->findOrFail($categoryId);
            $checklist = (array) $application->onboarding_checklist;
            $checklist['category_assigned'] = $category !== null;

            $application->update([
                'vendor_category_id' => $category?->id,
                'category_slug' => $category?->slug,
                'document_requirements' => $this->documentRequirements($category?->slug),
                'onboarding_checklist' => $checklist,
                'profile_completion' => VendorRecruitmentApplication::onboardingProgress($checklist),
            ]);
            $this->appendAudit($application, 'CATEGORY_ASSIGNED', $adminUserId, $category?->slug);
            AuditLog::log('VENDOR_RECRUITMENT_CATEGORY_ASSIGNED', "Vendor recruitment category changed for [{$application->id}].", null, 'VendorRecruitmentApplication', (string) $application->id);
        });
    }

    public function linkConvertedTenant(string $id, ?string $tenantId, int $adminUserId): void
    {
        DB::transaction(function () use ($id, $tenantId, $adminUserId): void {
            $application = VendorRecruitmentApplication::query()->lockForUpdate()->findOrFail($id);
            $tenantId = trim((string) $tenantId) ?: null;

            if ($tenantId === $application->converted_tenant_id) {
                return;
            }

            if ($tenantId !== null) {
                $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenantId);

                if (! $tenant->isApproved()) {
                    throw ValidationException::withMessages(['conversion.'.$id => 'Link an active, verified vendor account.']);
                }
            }

            $application->update(['converted_tenant_id' => $tenantId]);
            $this->appendAudit($application, $tenantId === null ? 'CONVERSION_UNLINKED' : 'CONVERSION_LINKED', $adminUserId, $tenantId);
            AuditLog::log(
                $tenantId === null ? 'VENDOR_RECRUITMENT_CONVERSION_UNLINKED' : 'VENDOR_RECRUITMENT_CONVERTED',
                "Vendor recruitment conversion changed for [{$application->id}].",
                $tenantId,
                'VendorRecruitmentApplication',
                (string) $application->id
            );
        });
    }

    public function addAdminNote(string $id, string $note, int $adminUserId): void
    {
        DB::transaction(function () use ($id, $note, $adminUserId): void {
            $application = VendorRecruitmentApplication::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $application->update(['admin_notes' => trim($note)]);
            $this->appendAudit($application, 'ADMIN_NOTE', $adminUserId, mb_substr(trim($note), 0, 500));
            AuditLog::log('VENDOR_RECRUITMENT_NOTE', "Admin note added to vendor application [{$application->id}].", null, 'VendorRecruitmentApplication', (string) $application->id);
        });
    }

    public function toggleOnboardingItem(string $id, string $key, bool $done, int $adminUserId): VendorRecruitmentApplication
    {
        if (! array_key_exists($key, VendorRecruitmentApplication::ONBOARDING_ITEMS)) {
            throw new \InvalidArgumentException('Unknown onboarding checklist item.');
        }

        return DB::transaction(function () use ($id, $key, $done, $adminUserId): VendorRecruitmentApplication {
            $application = VendorRecruitmentApplication::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $checklist = (array) ($application->onboarding_checklist ?? []);
            $checklist[$key] = $done;

            $application->update([
                'onboarding_checklist' => $checklist,
                'profile_completion' => VendorRecruitmentApplication::onboardingProgress($checklist),
            ]);
            $this->appendAudit($application, 'ONBOARDING_'.$key, $adminUserId, $done ? 'DONE' : 'PENDING');

            return $application->fresh();
        });
    }

    /** @return array<int, string> */
    private function documentRequirements(?string $categorySlug): array
    {
        $base = ['Government-issued ID for owner/authorized representative', 'Business registration or verifiable business proof', 'Phone/email verification'];

        return match ($categorySlug) {
            'photography' => [...$base, 'Portfolio samples', 'Equipment/work verification'],
            'catering' => [...$base, 'Food safety / health proof where required', 'Sample menu'],
            'decoration' => [...$base, 'Design samples', 'Materials and safety information'],
            'transport' => [...$base, 'Driver/vehicle records', 'Vehicle insurance where applicable'],
            'equipment-rentals' => [...$base, 'Equipment inventory proof', 'Insurance where applicable'],
            default => [...$base, 'Category-specific proof of work or qualification'],
        };
    }

    private function appendAudit(VendorRecruitmentApplication $application, string $event, ?int $actorUserId, ?string $note = null): void
    {
        $history = (array) ($application->audit_history ?? []);
        $history[] = ['event' => $event, 'at' => now()->toIso8601String(), 'actor_user_id' => $actorUserId, 'note' => $note];
        $application->update(['audit_history' => $history]);
    }

    private function notifyAdmins(VendorRecruitmentApplication $application, string $title, string $message): void
    {
        try {
            $notification = app(NotificationService::class);
            foreach (User::query()->where('role', 'ROLE_SUPER_ADMIN')->where('status', 'ACTIVE')->pluck('id') as $userId) {
                $notification->send((string) $userId, 'VENDOR_RECRUITMENT', $title, $message, null);
            }
        } catch (\Throwable) {
            // Recruitment records are authoritative; transport failures don't roll back.
        }
    }

    private function notifyApplicant(VendorRecruitmentApplication $application, string $title, string $message): void
    {
        try {
            $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($application->email)])->first();
            if ($user) {
                app(NotificationService::class)->send((string) $user->id, 'VENDOR_RECRUITMENT', $title, $message, $user->tenant_id);
            }
        } catch (\Throwable) {
            // Best effort only.
        }
    }
}
