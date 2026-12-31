<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Summary - {{ $booking->booking_reference }} - Riwaj Grand</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 15mm;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #171513;
            line-height: 1.4;
            font-size: 12px;
            margin: 0;
            padding: 0;
            background: #fff;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            border-bottom: 2px solid #C6A15B;
            padding-bottom: 12px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .brand-title {
            font-size: 24px;
            font-weight: bold;
            color: #171513;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .brand-subtitle {
            font-size: 11px;
            color: #78716C;
            margin-top: 3px;
        }
        .contract-badge {
            background-color: #171513;
            color: #C6A15B;
            padding: 6px 14px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 13px;
            text-align: right;
        }
        .section-title {
            font-size: 13px;
            font-weight: bold;
            color: #171513;
            border-bottom: 1px solid #E7E5E4;
            padding-bottom: 4px;
            margin-top: 15px;
            margin-bottom: 10px;
            text-transform: uppercase;
        }
        .grid {
            display: flex;
            justify-content: space-between;
            gap: 20px;
        }
        .col {
            flex: 1;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }
        .info-table td {
            padding: 4px 6px;
            border-bottom: 1px solid #F5F5F4;
        }
        .info-table td.label {
            font-weight: 600;
            color: #44403C;
            width: 40%;
        }
        .finance-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }
        .finance-table th {
            background: #171513;
            color: #ffffff;
            padding: 6px 8px;
            text-align: left;
            font-size: 11px;
        }
        .finance-table td {
            padding: 6px 8px;
            border-bottom: 1px solid #E7E5E4;
        }
        .finance-table tr.total-row {
            font-weight: bold;
            background: #FAFAF9;
        }
        .terms {
            font-size: 9.5px;
            color: #44403C;
            margin-top: 12px;
            line-height: 1.35;
        }
        .terms ol {
            padding-left: 18px;
            margin: 4px 0;
        }
        .signatures {
            margin-top: 30px;
            display: flex;
            justify-content: space-between;
            padding-top: 10px;
        }
        .sig-box {
            width: 45%;
            border-top: 1px dashed #78716C;
            text-align: center;
            padding-top: 6px;
            font-size: 11px;
            font-weight: 600;
        }
        .no-print {
            background: #F5F5F4;
            padding: 12px;
            text-align: center;
            margin-bottom: 20px;
            border-radius: 6px;
        }
        .btn {
            background: #171513;
            color: #fff;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: bold;
            margin: 0 5px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-gold {
            background: #C6A15B;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            .container {
                padding: 0;
            }
        }
    </style>
</head>
<body>

<div class="no-print">
    <button onclick="window.print()" class="btn btn-gold"> Print Booking Summary (A4)</button>
    <a href="{{ url()->current() }}?pdf=1" class="btn"> Download Summary PDF</a>
    <button onclick="window.history.back()" class="btn" style="background: #44403C;">Back</button>
</div>

<div class="container">
    <div class="header">
        <div>
            <h1 class="brand-title">{{ $booking->tenant->name }}</h1>
            <div class="brand-subtitle">
                @if($booking->hall->venue?->name)
                    Venue: {{ $booking->hall->venue->name }}
                @endif
                @if($booking->tenant->phone)
                    @if($booking->hall->venue?->name)
                        |
                    @endif
                    Phone: {{ $booking->tenant->phone }}
                @endif
            </div>
        </div>
        <div class="contract-badge">
            BOOKING SUMMARY<br>
            <span style="font-size: 11px; font-weight: normal; color: #fff;">Ref: {{ $booking->booking_reference }}</span>
        </div>
    </div>

    <p><strong>Generated from current booking records on {{ now()->format('Y-m-d H:i') }} {{ config('app.timezone') }}.</strong>
        This summary is not a signed agreement, proof of acceptance, or a payment receipt. It does not replace any agreement previously signed by the client and venue.</p>
    <div class="grid">
        <div class="col">
            <div class="section-title">Host & Client Information</div>
            <table class="info-table">
                <tr><td class="label">Host Name:</td><td><strong>{{ $booking->customer_name }}</strong></td></tr>
                <tr><td class="label">Contact Phone:</td><td>{{ $booking->customer_phone }}</td></tr>
                <tr><td class="label">CNIC / ID:</td><td>{{ $booking->customer_cnic ?? 'N/A' }}</td></tr>
                <tr><td class="label">Email Address:</td><td>{{ $booking->customer_email ?? 'N/A' }}</td></tr>
            </table>
        </div>
        <div class="col">
            <div class="section-title">Reservation Details</div>
            <table class="info-table">
                <tr><td class="label">Banquet Hall:</td><td><strong>{{ $booking->hall->name }}</strong></td></tr>
                <tr><td class="label">Event Date:</td><td><strong>{{ \Carbon\Carbon::parse($booking->event_date)->format('l, d F Y') }}</strong></td></tr>
                <tr><td class="label">Booking Status:</td><td><strong>{{ $booking->status }}</strong></td></tr>
                <tr><td class="label">Recorded Shift:</td><td><strong style="color: #C6A15B;">{{ $booking->slot_type }}</strong></td></tr>
                <tr><td class="label">Current Shift Schedule:</td><td>{{ \App\Support\ShiftWindows::labelForSlot($booking->hall?->tenant?->shift_windows, $booking->slot_type) }} (not a historical agreed time)</td></tr>
                <tr><td class="label">Event Function:</td><td>{{ $booking->event_type }} ({{ $booking->guest_count }} Guests)</td></tr>
            </table>
        </div>
    </div>

    <div class="section-title">Financial Calculation & Billing Summary</div>
    <table class="finance-table">
        <thead>
            <tr>
                <th>Description</th>
                <th style="text-align: center;">Rate / Basis</th>
                <th style="text-align: center;">Units / Headcount</th>
                <th style="text-align: right;">Amount (PKR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Catering Menu Package ({{ $booking->package->name ?? 'No package recorded' }})</td>
                <td style="text-align: center;">PKR {{ number_format($booking->per_head_rate, 2) }}</td>
                <td style="text-align: center;">{{ $booking->guest_count }} Heads</td>
                <td style="text-align: right;">{{ number_format($booking->per_head_rate * $booking->guest_count, 2) }}</td>
            </tr>
            <tr>
                <td>Hall Base Rent</td>
                <td style="text-align: center;">Standard</td>
                <td style="text-align: center;">1 Shift</td>
                <td style="text-align: right;">{{ number_format($booking->hall_rent, 2) }}</td>
            </tr>
            @if($booking->addons_total > 0)
            <tr>
                <td>Decor, Lighting, Audio Stage & Addons</td>
                <td style="text-align: center;">Custom Addons</td>
                <td style="text-align: center;">-</td>
                <td style="text-align: right;">{{ number_format($booking->addons_total, 2) }}</td>
            </tr>
            @endif
            @if($booking->discount_amount > 0)
            <tr style="color: #171513;">
                <td>Recorded Discount</td>
                <td style="text-align: center;">Concession</td>
                <td style="text-align: center;">-</td>
                <td style="text-align: right;">- {{ number_format($booking->discount_amount, 2) }}</td>
            </tr>
            @endif
            @if($booking->tax_amount > 0)
            <tr>
                <td>Recorded Tax</td>
                <td style="text-align: center;">Tax</td>
                <td style="text-align: center;">-</td>
                <td style="text-align: right;">+ {{ number_format($booking->tax_amount, 2) }}</td>
            </tr>
            @endif
            <tr class="total-row" style="font-size: 13px; background: #F5F5F4;">
                <td colspan="3"><strong>RECORDED BOOKING TOTAL</strong></td>
                <td style="text-align: right; color: #171513;"><strong>PKR {{ number_format($booking->grand_total, 2) }}</strong></td>
            </tr>
            <tr style="color: #8F7239; font-weight: 600;">
                <td colspan="3">Net Recorded Payment Amount</td>
                <td style="text-align: right;">PKR {{ number_format($booking->advance_paid, 2) }}</td>
            </tr>
            <tr style="font-size: 13px; background: #E7E5E4; color: #171513; font-weight: bold;">
                <td colspan="3">RECORDED BALANCE DUE</td>
                <td style="text-align: right;">PKR {{ number_format($booking->balance_due, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-title">Venue Agreement & Refund Terms</div>
    <div class="terms">
        <p>Payment deadlines, cancellation and refund terms (including notice exactly 14 days before the event),
            guest-count rules and venue service commitments must be confirmed in the applicable signed venue agreement.
            This generated summary does not specify those terms or verify an agreed version of them.</p>
        <p>Keep the signed venue agreement separately. Check its agreed shift and terms before accepting a payment or
            relying on this summary for a cancellation calculation. Any existing signed agreement is unchanged.</p>
    </div>
</div>

</body>
</html>
