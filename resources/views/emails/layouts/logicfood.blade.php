<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>@yield('title', 'LogicFood')</title>
</head>
<body style="margin:0;padding:0;background-color:#FFF8F0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1F0A08;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FFF8F0;padding:28px 14px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#FFFFFF;border:2px solid #E6CCBA;">
                    <!-- Brand Header -->
                    <tr>
                        <td style="background-color:#230B0B;padding:24px 28px;border-bottom:4px solid #C8102E;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td>
                                        <span style="font-size:22px;font-weight:900;letter-spacing:-0.4px;color:#FFFFFF;">
                                            Logic<span style="color:#FF9800;">Food</span>
                                        </span>
                                    </td>
                                    <td align="right">
                                        @hasSection('badge')
                                            <span style="display:inline-block;padding:5px 12px;border-radius:999px;background-color:#C8102E;color:#FFFFFF;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;">
                                                @yield('badge')
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body Content -->
                    <tr>
                        <td style="padding:28px 28px 24px 28px;font-size:14px;line-height:1.65;color:#1F0A08;">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#FFF0E0;padding:18px 28px;border-top:1px solid #E6CCBA;text-align:center;font-size:12px;color:#5C3D35;">
                            <p style="margin:0 0 6px 0;font-weight:700;color:#1F0A08;">LogicFood — Freshly Made, Delivered Hot</p>
                            <p style="margin:0;color:#9E7D75;">This is an automated email from LogicFood. Please do not reply directly to this message.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
