@extends('emails.layouts.logicfood')

@section('title', 'Reset Your LogicFood Password')
@section('badge', 'Security')

@section('content')
    <h1 style="margin:0 0 12px 0;font-size:22px;font-weight:900;color:#1F0A08;">
        Reset Your Password
    </h1>

    <p style="margin:0 0 14px 0;color:#5C3D35;">
        Hi <strong style="color:#1F0A08;">{{ $username }}</strong>,
    </p>

    <p style="margin:0 0 22px 0;color:#5C3D35;">
        We received a request to reset the password for your LogicFood account. Click the button below to choose a new password:
    </p>

    <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 24px 0;">
        <tr>
            <td align="center" style="border-radius:999px;background-color:#C8102E;">
                <a href="{{ $resetUrl }}" target="_blank" rel="noopener noreferrer"
                   style="display:inline-block;padding:13px 30px;font-size:13px;font-weight:800;letter-spacing:0.6px;text-transform:uppercase;color:#FFFFFF;text-decoration:none;border-radius:999px;">
                    Reset Password
                </a>
            </td>
        </tr>
    </table>

    <div style="background-color:#FFF8F0;border:1px solid #F3E1D3;padding:14px 16px;margin:0 0 20px 0;font-size:13px;color:#5C3D35;">
        <p style="margin:0 0 6px 0;"><strong style="color:#1F0A08;">Link expiration:</strong> This secure link will expire in <strong>{{ $expiresInMinutes }} minutes</strong> and can only be used once.</p>
        <p style="margin:0;">If you did not request a password reset, you can safely ignore this email — your password will remain unchanged.</p>
    </div>

    <p style="margin:0 0 6px 0;font-size:12px;color:#9E7D75;">
        If the button above doesn't work, copy and paste this link into your browser:
    </p>
    <p style="margin:0;font-size:12px;word-break:break-all;color:#C8102E;">
        <a href="{{ $resetUrl }}" style="color:#C8102E;text-decoration:underline;">{{ $resetUrl }}</a>
    </p>
@endsection
