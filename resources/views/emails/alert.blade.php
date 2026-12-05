<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:24px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#16498c;padding:20px 24px;">
                            <p style="margin:0;color:#ffffff;font-size:18px;font-weight:bold;">Biometric Attendance — FAST NUCES CFD</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#0284c7;height:4px;line-height:4px;font-size:0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <h1 style="margin:0 0 16px;font-size:18px;color:#0f172a;">{{ $subjectLine }}</h1>
                            @foreach ($lines as $line)
                                <p style="margin:0 0 10px;font-size:14px;line-height:1.6;color:#334155;">{{ $line }}</p>
                            @endforeach
                            @if($actionUrl && $actionLabel)
                                <p style="margin:20px 0 0;">
                                    <a href="{{ $actionUrl }}" style="display:inline-block;background-color:#0284c7;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;padding:10px 18px;border-radius:8px;">{{ $actionLabel }}</a>
                                </p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px;border-top:1px solid #e2e8f0;">
                            <p style="margin:0;font-size:12px;color:#64748b;">This is an automated alert from the Biometric Attendance system (FAST NUCES, CFD Campus). Please do not reply to this email. &middot; <a href="https://cfd.nu.edu.pk/" style="color:#0284c7;text-decoration:none;">cfd.nu.edu.pk</a></p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
