<!doctype html>
<html>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
<div style="max-width:480px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;padding:24px;font-size:14px;line-height:1.6;">
    <p>Dear {{ $user->name }},</p>
    <p>Use this code to set a new password for {{ config('app.name') }}:</p>
    <p style="text-align:center;font-size:32px;font-weight:bold;letter-spacing:8px;color:#0f2a4a;">{{ $code }}</p>
    <p>It works for {{ $minutes }} minutes. If you did not ask for it, ignore this email: your password stays the same.</p>
</div>
</body>
</html>
