<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwaj Grand mail diagnostics</title>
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
                            <h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;color:#171513;">Mail delivery is configured</h1>
                            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;">
                                This is an automated diagnostics message from {{ config('app.name', 'Riwaj Grand') }}.
                            </p>
                            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;">
                                Generated at {{ now()->toIso8601String() }} using the
                                <strong>{{ config('mail.default') }}</strong> mailer.
                            </p>
                            <p style="margin:0;font-size:14px;line-height:1.6;">
                                If you received this message, outbound email delivery is working.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
