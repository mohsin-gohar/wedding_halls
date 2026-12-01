<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report exports (CSV).
 *
 * Exports are always tenant-scoped and permission-checked. Super Admin and
 * platform finance may export across tenants; everyone else is limited to
 * their own tenant. Values are escaped against spreadsheet formula injection.
 */
class ReportExportController extends Controller
{
    /**
     * Payments ledger export.
     */
    public function payments(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $this->assertPermission($user, 'reports.export');
        }

        $query = Payment::query()
            ->with(['booking:id,booking_reference,customer_name'])
            ->orderBy('created_at');

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $query->where('tenant_id', $user->tenant_id);
        }

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="riwaj-grand-payments-'.now()->format('Ymd-His').'.csv"',
        ];

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, [
                'Receipt No',
                'Tenant ID',
                'Booking Reference',
                'Customer',
                'Amount (PKR)',
                'Payment Type',
                'Method',
                'Status',
                'Date',
            ]);

            $query->chunk(500, function ($payments) use ($out): void {
                foreach ($payments as $payment) {
                    fputcsv($out, [
                        $this->cell($payment->receipt_no),
                        $this->cell($payment->tenant_id),
                        $this->cell($payment->booking?->booking_reference),
                        $this->cell($payment->booking?->customer_name),
                        number_format((float) $payment->amount, 2, '.', ''),
                        $this->cell($payment->payment_type),
                        $this->cell($payment->payment_method),
                        $this->cell($payment->status),
                        $this->cell(optional($payment->created_at)->toDateTimeString()),
                    ]);
                }
            });

            fclose($out);
        }, 'riwaj-grand-payments.csv', $headers);
    }

    /**
     * Bookings export.
     */
    public function bookings(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $this->assertPermission($user, 'reports.export');
        }

        $query = Booking::query()
            ->with(['hall:id,name', 'tenant:id,name'])
            ->orderBy('event_date');

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $query->where('tenant_id', $user->tenant_id);
        }

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="riwaj-grand-bookings-'.now()->format('Ymd-His').'.csv"',
        ];

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, [
                'Booking Reference',
                'Tenant',
                'Hall',
                'Customer',
                'Event Type',
                'Event Date',
                'Slot',
                'Grand Total (PKR)',
                'Advance Paid (PKR)',
                'Balance Due (PKR)',
                'Status',
            ]);

            $query->chunk(500, function ($bookings) use ($out): void {
                foreach ($bookings as $booking) {
                    fputcsv($out, [
                        $this->cell($booking->booking_reference),
                        $this->cell($booking->tenant?->name),
                        $this->cell($booking->hall?->name),
                        $this->cell($booking->customer_name),
                        $this->cell($booking->event_type),
                        $this->cell($booking->event_date),
                        $this->cell($booking->slot_type),
                        number_format((float) $booking->grand_total, 2, '.', ''),
                        number_format((float) $booking->advance_paid, 2, '.', ''),
                        number_format((float) $booking->balance_due, 2, '.', ''),
                        $this->cell($booking->status),
                    ]);
                }
            });

            fclose($out);
        }, 'riwaj-grand-bookings.csv', $headers);
    }

    /**
     * Neutralise spreadsheet formula injection and normalise nulls.
     */
    private function cell(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'".$value;
        }

        return $value;
    }
}
