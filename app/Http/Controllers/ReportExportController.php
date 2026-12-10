<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Support\PermissionMatrix;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report exports (CSV + PDF).
 *
 * Exports are always tenant-scoped and permission-checked. Super Admin and
 * platform finance may export across tenants; everyone else is limited to
 * their own tenant. No tenant identifier is ever taken from the request, so
 * exports cannot be pointed at another tenant by manipulating parameters.
 *
 * CSV values are escaped against spreadsheet formula injection; PDF output is
 * rendered through Blade, which escapes all user-provided content.
 */
class ReportExportController extends Controller
{
    /**
     * Payments ledger export (CSV).
     */
    public function payments(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            abort_unless(PermissionMatrix::userCan($user, 'reports.export'), 403, 'Unauthorized. Missing permission: reports.export');
            abort_unless($user->tenant?->planAllows('accounting_reports') ?? true, 403, 'Your subscription plan does not include advanced accounting reports.');
        }

        $query = Payment::query()
            ->with(['booking:id,booking_reference,customer_name'])
            ->orderBy('created_at');

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $query->where('tenant_id', $user->tenant_id);
        }

        $this->applyDateRange($query, $request, 'created_at');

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
     * Bookings export (CSV).
     */
    public function bookings(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            abort_unless(PermissionMatrix::userCan($user, 'reports.export'), 403, 'Unauthorized. Missing permission: reports.export');
            abort_unless($user->tenant?->planAllows('accounting_reports') ?? true, 403, 'Your subscription plan does not include advanced accounting reports.');
        }

        $query = Booking::query()
            ->with(['hall:id,name', 'tenant:id,name'])
            ->orderBy('event_date');

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $query->where('tenant_id', $user->tenant_id);
        }

        $this->applyDateRange($query, $request, 'event_date');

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
     * Payments ledger export (PDF).
     */
    public function paymentsPdf(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            abort_unless(PermissionMatrix::userCan($user, 'reports.export'), 403, 'Unauthorized. Missing permission: reports.export');
            abort_unless($user->tenant?->planAllows('accounting_reports') ?? true, 403, 'Your subscription plan does not include advanced accounting reports.');
        }

        $query = Payment::query()
            ->with(['booking:id,booking_reference,customer_name'])
            ->orderBy('created_at');

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $query->where('tenant_id', $user->tenant_id);
        }

        $this->applyDateRange($query, $request, 'created_at');

        $payments = $query->limit(5000)->get();

        $pdf = Pdf::loadView('documents.payments-export', [
            'payments' => $payments,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('riwaj-grand-payments-'.now()->format('Ymd-His').'.pdf');
    }

    /**
     * Bookings export (PDF).
     */
    public function bookingsPdf(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            abort_unless(PermissionMatrix::userCan($user, 'reports.export'), 403, 'Unauthorized. Missing permission: reports.export');
            abort_unless($user->tenant?->planAllows('accounting_reports') ?? true, 403, 'Your subscription plan does not include advanced accounting reports.');
        }

        $query = Booking::query()
            ->with(['hall:id,name', 'tenant:id,name'])
            ->orderBy('event_date');

        if (! $user->isSuperAdmin() && ! $user->isPlatformFinance()) {
            $query->where('tenant_id', $user->tenant_id);
        }

        $this->applyDateRange($query, $request, 'event_date');

        $bookings = $query->limit(5000)->get();

        $pdf = Pdf::loadView('documents.bookings-export', [
            'bookings' => $bookings,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('riwaj-grand-bookings-'.now()->format('Ymd-His').'.pdf');
    }

    /**
     * Optional `from` / `to` date filters (Y-m-d), validated server-side.
     */
    private function applyDateRange(Builder $query, Request $request, string $column): void
    {
        $from = $request->query('from');
        $to = $request->query('to');

        if ($from !== null) {
            if (! $this->isValidDate((string) $from)) {
                abort(422, 'Invalid "from" date. Expected Y-m-d.');
            }

            $query->whereDate($column, '>=', (string) $from);
        }

        if ($to !== null) {
            if (! $this->isValidDate((string) $to)) {
                abort(422, 'Invalid "to" date. Expected Y-m-d.');
            }

            $query->whereDate($column, '<=', (string) $to);
        }

        if ($from !== null && $to !== null && (string) $from > (string) $to) {
            abort(422, '"from" must not be after "to".');
        }
    }

    private function isValidDate(string $value): bool
    {
        $date = \DateTime::createFromFormat('!Y-m-d', $value);

        return $date instanceof \DateTime && $date->format('Y-m-d') === $value;
    }

    /**
     * Neutralise spreadsheet formula injection and normalise nulls.
     */
    private function cell(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            $value = "'".$value;
        }

        return $value;
    }
}
