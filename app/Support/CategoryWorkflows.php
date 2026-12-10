<?php

namespace App\Support;

/**
 * Category-specific operational workflows for the 13 non-hall vendor
 * categories. Wedding Halls keep their dedicated hall ERP and are not forced
 * into this generic pipeline.
 *
 * Each workflow defines its own ordered stages, the operational fields that
 * matter for that business and the deliverable vocabulary used on bookings.
 * The engine (CategoryWorkflowService) enforces these definitions; nothing is
 * hardcoded in controllers or views.
 */
class CategoryWorkflows
{
    /**
     * @var array<string, array{
     *     label: string,
     *     stages: array<int, string>,
     *     stage_labels: array<string, string>,
     *     fields: array<int, string>,
     *     deliverables: array<int, string>
     * }>
     */
    public const WORKFLOWS = [
        'photography' => [
            'label' => 'Shoot & Delivery',
            'stages' => ['BOOKED', 'PREPARED', 'SHOOTING', 'EDITING', 'DELIVERED', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'PREPARED' => 'Gear prepared', 'SHOOTING' => 'Shooting',
                'EDITING' => 'Editing', 'DELIVERED' => 'Delivered', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id', 'delivery_status'],
            'deliverables' => ['Edited photos', 'Album', 'Raw footage', 'Highlight video'],
        ],
        'catering' => [
            'label' => 'Catering Production',
            'stages' => ['BOOKED', 'MENU_PLANNED', 'PREPARATION', 'SERVED', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'MENU_PLANNED' => 'Menu planned', 'PREPARATION' => 'In preparation',
                'SERVED' => 'Served', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Buffet setup', 'Service staff', 'Live counters'],
        ],
        'decoration' => [
            'label' => 'Decor Production',
            'stages' => ['BOOKED', 'DESIGN_APPROVED', 'INSTALLATION', 'EVENT_DAY', 'DISMANTLED', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'DESIGN_APPROVED' => 'Design approved', 'INSTALLATION' => 'Installation',
                'EVENT_DAY' => 'Event day', 'DISMANTLED' => 'Dismantled', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Stage decor', 'Floral', 'Lighting'],
        ],
        'beauty-bridal' => [
            'label' => 'Bridal Appointments',
            'stages' => ['BOOKED', 'TRIAL', 'CONFIRMED_APPOINTMENT', 'SESSION_COMPLETE', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'TRIAL' => 'Trial', 'CONFIRMED_APPOINTMENT' => 'Appointment confirmed',
                'SESSION_COMPLETE' => 'Session complete', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Bridal makeup', 'Hair styling', 'Draping'],
        ],
        'wedding-planners' => [
            'label' => 'Event Coordination',
            'stages' => ['BOOKED', 'PLANNING', 'VENDOR_COORDINATION', 'EVENT_DAY', 'RECONCILED', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'PLANNING' => 'Planning', 'VENDOR_COORDINATION' => 'Vendor coordination',
                'EVENT_DAY' => 'Event day', 'RECONCILED' => 'Reconciled', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Timeline', 'Vendor contracts', 'Event report'],
        ],
        'transport' => [
            'label' => 'Fleet Dispatch',
            'stages' => ['BOOKED', 'DISPATCHED', 'ON_TRIP', 'RETURNED', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'DISPATCHED' => 'Dispatched', 'ON_TRIP' => 'On trip',
                'RETURNED' => 'Returned', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Vehicle', 'Driver', 'Fuel record'],
        ],
        'entertainment' => [
            'label' => 'Performance Delivery',
            'stages' => ['BOOKED', 'REHEARSAL', 'PERFORMANCE', 'CLOSED'],
            'stage_labels' => ['BOOKED' => 'Booked', 'REHEARSAL' => 'Rehearsal', 'PERFORMANCE' => 'Performance', 'CLOSED' => 'Closed'],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Performance', 'Sound check', 'Equipment'],
        ],
        'invitations-printing' => [
            'label' => 'Print Production',
            'stages' => ['ORDER', 'DESIGN_APPROVED', 'PRINTING', 'DELIVERED', 'CLOSED'],
            'stage_labels' => [
                'ORDER' => 'Order', 'DESIGN_APPROVED' => 'Design approved', 'PRINTING' => 'Printing',
                'DELIVERED' => 'Delivered', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id', 'delivery_status'],
            'deliverables' => ['Invitation cards', 'Envelopes', 'Digital proof'],
        ],
        'clothing-fashion' => [
            'label' => 'Tailoring & Delivery',
            'stages' => ['ORDER', 'FITTING', 'TAILORING', 'DELIVERED', 'CLOSED'],
            'stage_labels' => [
                'ORDER' => 'Order', 'FITTING' => 'Fitting', 'TAILORING' => 'Tailoring',
                'DELIVERED' => 'Delivered', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id', 'delivery_status'],
            'deliverables' => ['Outfit', 'Alterations', 'Accessories'],
        ],
        'equipment-rentals' => [
            'label' => 'Rental Dispatch',
            'stages' => ['BOOKED', 'ISSUED', 'RETURNED', 'INSPECTION', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'ISSUED' => 'Issued', 'RETURNED' => 'Returned',
                'INSPECTION' => 'Inspection', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Equipment units', 'Accessories', 'Damage report'],
        ],
        'cakes-desserts' => [
            'label' => 'Bakery Orders',
            'stages' => ['ORDER', 'BAKING', 'DECORATION', 'DELIVERED', 'CLOSED'],
            'stage_labels' => [
                'ORDER' => 'Order', 'BAKING' => 'Baking', 'DECORATION' => 'Decoration',
                'DELIVERED' => 'Delivered', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id', 'delivery_status'],
            'deliverables' => ['Cake', 'Dessert platter', 'Setup'],
        ],
        'travel-hospitality' => [
            'label' => 'Guest Hospitality',
            'stages' => ['BOOKED', 'RESERVATION_CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'RESERVATION_CONFIRMED' => 'Reservation confirmed',
                'CHECKED_IN' => 'Checked in', 'CHECKED_OUT' => 'Checked out', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Rooms', 'Transport', 'Itinerary'],
        ],
        'event-services' => [
            'label' => 'On-site Services',
            'stages' => ['BOOKED', 'STAFF_ASSIGNED', 'EVENT_DAY', 'REPORT_SUBMITTED', 'CLOSED'],
            'stage_labels' => [
                'BOOKED' => 'Booked', 'STAFF_ASSIGNED' => 'Staff assigned', 'EVENT_DAY' => 'Event day',
                'REPORT_SUBMITTED' => 'Report submitted', 'CLOSED' => 'Closed',
            ],
            'fields' => ['scheduled_at', 'assigned_user_id'],
            'deliverables' => ['Security team', 'Ushers', 'Cleaning', 'First aid'],
        ],
    ];

    /** @return array{label: string, stages: array<int, string>, stage_labels: array<string, string>, fields: array<int, string>, deliverables: array<int, string>}|null */
    public static function for(?string $categorySlug): ?array
    {
        if ($categorySlug === null) {
            return null;
        }

        return self::WORKFLOWS[$categorySlug] ?? null;
    }

    /** @return array<int, string> */
    public static function stages(?string $categorySlug): array
    {
        return self::for($categorySlug)['stages'] ?? [];
    }
}
