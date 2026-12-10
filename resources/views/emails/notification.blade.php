<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $notification->title }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F8F5EF;font-family:Arial,Helvetica,sans-serif;color:#171513;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F8F5EF;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background-color:#ffffff;border:1px solid #E7E5E4;">
                    <tr>
                        <td style="background-color:#171513;padding:20px 28px;">
                            <a href="{{ config('app.url') }}" style="color:#C6A15B;font-size:20px;font-weight:bold;text-decoration:none;letter-spacing:1px;">
                                {{ config('app.name', 'Riwaj Grand') }}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;color:#171513;">{{ $notification->title }}</h1>

                            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;">Hello {{ $user->name }},</p>

                            <p style="margin:0 0 20px;font-size:14px;line-height:1.6;">{{ $notification->message }}</p>

                            @if (!empty($notification->data['action_url']))
                                <p style="margin:0 0 20px;">
                                    <a href="{{ $notification->data['action_url'] }}"
                                       style="display:inline-block;padding:10px 22px;background-color:#C6A15B;color:#171513;font-size:13px;font-weight:bold;text-decoration:none;">
                                        View Details
                                    </a>
                                </p>
                            @endif

                            <p style="margin:0;font-size:14px;line-height:1.6;">Best regards,<br>The Riwaj Grand Team</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;border-top:1px solid #E7E5E4;font-size:11px;line-height:1.5;color:#8F7239;">
                            &copy; {{ date('Y') }} Riwaj Grand Technologies (Pvt) Ltd. All rights reserved. &bull; Riwayat bhi, Jiddat bhi
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
