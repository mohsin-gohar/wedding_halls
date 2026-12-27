<?php

namespace App\Services;

use App\Models\ContactInquiry;
use App\Models\PlatformTask;
use App\Support\PlatformMetrics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ContactInquiryFollowup
{
    /**
     * Record one follow-up task per durable inquiry. A retry must not match by
     * name, city, email, or other display data, or turn a closed inquiry new.
     */
    public function ensureTask(ContactInquiry $inquiry, ?int $creatorId = null): ?PlatformTask
    {
        $task = DB::transaction(function () use ($inquiry, $creatorId): ?PlatformTask {
            $current = ContactInquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            if ($current->status !== 'NEW') {
                return null;
            }

            return PlatformTask::query()->firstOrCreate(
                ['contact_inquiry_id' => $current->id],
                [
                    'title' => "Customer Inquiry: {$current->name} ({$current->city})",
                    'category' => 'CUSTOMER_INQUIRY',
                    'priority' => 'HIGH',
                    'due_date' => $current->created_at->copy()->addDay()->toDateString(),
                    'notes' => "Phone: {$current->phone} | Email: {$current->email} | Message: ".Str::limit((string) $current->message, 140),
                    'created_by_user_id' => $creatorId,
                    'is_completed' => false,
                ]
            );
        });

        if ($task?->wasRecentlyCreated) {
            PlatformMetrics::flush();
        }

        return $task;
    }
}
