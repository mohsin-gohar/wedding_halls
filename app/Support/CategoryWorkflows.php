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

    /**
     * Category-specific operational record definitions.
     *
     * These are real, persisted records (service_booking_operation_records) —
     * not labels. Each type declares the scalar/meta fields the UI captures.
     *
     * @return array<int, array{type:string,label:string,fields:array<int,string>}>
     */
    public static function recordTypes(?string $categorySlug): array
    {
        return match ($categorySlug) {
            'transport' => [
                ['type' => 'vehicle_dispatch', 'label' => 'Vehicle dispatch', 'fields' => ['vehicle', 'driver_name', 'driver_phone', 'route', 'departure_at', 'return_at', 'odometer_out', 'odometer_in']],
                ['type' => 'maintenance', 'label' => 'Maintenance record', 'fields' => ['vehicle', 'maintenance_type', 'service_at', 'cost', 'vendor']],
            ],
            'equipment-rentals' => [
                ['type' => 'rental_issuance', 'label' => 'Rental issuance / return', 'fields' => ['item_name', 'quantity', 'issued_at', 'returned_at', 'condition_out', 'condition_in']],
                ['type' => 'damage_inspection', 'label' => 'Inspection / damage', 'fields' => ['item_name', 'inspected_at', 'damage_found', 'damage_note', 'charge_amount']],
            ],
            'travel-hospitality' => [
                ['type' => 'room_reservation', 'label' => 'Room reservation', 'fields' => ['property_name', 'room_number', 'guest_name', 'check_in_at', 'check_out_at', 'confirmation_ref']],
                ['type' => 'guest_transfer', 'label' => 'Guest transfer / itinerary', 'fields' => ['pickup_location', 'dropoff_location', 'transfer_at', 'guest_name', 'vehicle']],
            ],
            'invitations-printing' => [
                ['type' => 'print_proof', 'label' => 'Design proof', 'fields' => ['proof_version', 'proof_status', 'approved_at', 'approved_by']],
                ['type' => 'production_run', 'label' => 'Production run', 'fields' => ['quantity', 'paper_stock', 'finish', 'production_status', 'printed_at', 'delivered_at']],
            ],
            'clothing-fashion' => [
                ['type' => 'measurement', 'label' => 'Measurement record', 'fields' => ['garment', 'measurements', 'measured_at', 'measured_by']],
                ['type' => 'fitting', 'label' => 'Fitting / alteration', 'fields' => ['garment', 'fitting_at', 'fit_status', 'alteration_notes', 'delivery_at']],
            ],
            'entertainment' => [
                ['type' => 'rehearsal', 'label' => 'Rehearsal / sound check', 'fields' => ['session_type', 'scheduled_at', 'location', 'crew', 'sound_check_status']],
                ['type' => 'performance_log', 'label' => 'Performance log', 'fields' => ['performance_at', 'setlist', 'duration_minutes', 'notes']],
            ],
            'photography' => [
                ['type' => 'shoot_session', 'label' => 'Shoot session', 'fields' => ['location', 'shoot_at', 'crew', 'shot_list']],
                ['type' => 'delivery_item', 'label' => 'Delivery item', 'fields' => ['item_name', 'delivery_status', 'delivered_at', 'link']],
            ],
            'catering' => [
                ['type' => 'menu_plan', 'label' => 'Menu plan', 'fields' => ['menu_name', 'guest_count', 'service_style', 'approved_at']],
                ['type' => 'service_batch', 'label' => 'Service batch', 'fields' => ['batch_name', 'served_at', 'headcount', 'notes']],
            ],
            'decoration' => [
                ['type' => 'setup_teardown', 'label' => 'Setup / teardown', 'fields' => ['area', 'setup_at', 'teardown_at', 'team']],
                ['type' => 'design_approval', 'label' => 'Design approval', 'fields' => ['design_name', 'approved_at', 'approved_by', 'notes']],
            ],
            'beauty-bridal' => [
                ['type' => 'appointment', 'label' => 'Appointment / trial', 'fields' => ['service_name', 'appointment_at', 'artist', 'result_notes']],
            ],
            'wedding-planners' => [
                ['type' => 'coordination_checkpoint', 'label' => 'Coordination checkpoint', 'fields' => ['checkpoint', 'due_at', 'owner', 'status_note']],
            ],
            'cakes-desserts' => [
                ['type' => 'production_batch', 'label' => 'Production batch', 'fields' => ['item_name', 'quantity', 'baked_at', 'decorated_at', 'delivered_at']],
            ],
            'event-services' => [
                ['type' => 'staff_deployment', 'label' => 'Staff deployment', 'fields' => ['role', 'staff_name', 'start_at', 'end_at', 'report_note']],
            ],
            default => [],
        };
    }

    /** @return array<int, string> */
    public static function recordTypeKeys(?string $categorySlug): array
    {
        return array_values(array_map(static fn (array $r) => $r['type'], self::recordTypes($categorySlug)));
    }
}
