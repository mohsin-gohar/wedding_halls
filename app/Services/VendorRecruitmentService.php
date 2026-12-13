<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\VendorRecruitmentApplication;
use Illuminate\Support\Facades\DB;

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
                'profile_completion' => 0,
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
                'rejection_reason' => $status === 'REJECTED' ? $reason : null,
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

            $total = count(VendorRecruitmentApplication::ONBOARDING_ITEMS);
            $complete = count(array_filter($checklist));
            $application->update([
                'onboarding_checklist' => $checklist,
                'profile_completion' => (int) round($complete / max(1, $total) * 100),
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
