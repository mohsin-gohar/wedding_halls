<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Your Email Address</title>
</head>
<body style="margin:0;padding:0;background-color:#F8F5EF;font-family:Arial,Helvetica,sans-serif;color:#171513;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F8F5EF;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background-color:#ffffff;border:1px solid #E7E5E4;">
                    <tr>
                        <td style="background-color:#171513;padding:20px 28px;">
                            <span style="color:#C6A15B;font-size:20px;font-weight:bold;letter-spacing:1px;">
                                {{ config('app.name', 'Riwaj Grand') }}
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;color:#171513;">Verify Your Email Address</h1>
                            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;">Hello {{ $user->name }},</p>
                            <p style="margin:0 0 20px;font-size:14px;line-height:1.6;">Welcome to Riwaj Grand. Please verify your email address by clicking the button below. The link expires in one hour.</p>
                            <p style="margin:0 0 20px;">
                                <a href="{{ $verificationUrl }}" style="display:inline-block;padding:10px 22px;background-color:#C6A15B;color:#171513;border-radius:6px;font-size:13px;font-weight:bold;text-decoration:none;">
                                    Verify Email Address
                                </a>
                            </p>
                            <p style="margin:0 0 20px;font-size:14px;line-height:1.6;">If you did not create an account or request this email, no further action is required.</p>
                            <p style="margin:0;font-size:14px;line-height:1.6;">Best regards,<br>The Riwaj Grand Team</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;border-top:1px solid #E7E5E4;background-color:#F8F5EF;color:#78716c;font-size:11px;">
                            &copy; {{ date('Y') }} Riwaj Grand. All rights reserved.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
