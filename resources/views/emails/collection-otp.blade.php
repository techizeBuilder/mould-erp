@php
    $c = $collection;
    $e = $c->employee;
    $bill = $c->bill;
    $amount = '₹'.\App\Support\Money::format($c->amount);
@endphp
<!doctype html>
<html>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;border:1px solid #e2e8f0;">
    <tr><td style="padding:20px 24px;border-bottom:1px solid #e2e8f0;">
        <div style="font-size:18px;font-weight:bold;color:#0f2a4a;">{{ config('company.name') }}</div>
        <div style="font-size:13px;color:#64748b;">Payment collection verification</div>
    </td></tr>
    <tr><td style="padding:24px;font-size:14px;line-height:1.6;">
        <p style="margin:0 0 12px;">Dear {{ $c->ledger->contact_person ?: $c->ledger->name }},</p>
        <p style="margin:0 0 16px;">Our employee is coming to collect <strong>{{ $amount }}</strong> against bill
            <strong>{{ $bill->reference ?: $bill->code }}</strong> dated {{ $bill->voucher_date->format('d M Y') }}.</p>

        <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:16px;">
            <tr><td style="padding:12px 16px;font-size:13px;color:#64748b;width:40%;">Employee name</td><td style="padding:12px 16px;font-size:16px;font-weight:bold;">{{ $e->name }}</td></tr>
            <tr><td style="padding:0 16px 12px;font-size:13px;color:#64748b;">Employee ID</td><td style="padding:0 16px 12px;">{{ $e->code }}</td></tr>
            @if ($e->designation)<tr><td style="padding:0 16px 12px;font-size:13px;color:#64748b;">Designation</td><td style="padding:0 16px 12px;">{{ $e->designation }}</td></tr>@endif
            @if ($e->phone)<tr><td style="padding:0 16px 12px;font-size:13px;color:#64748b;">Phone</td><td style="padding:0 16px 12px;">{{ $e->phone }}</td></tr>@endif
        </table>

        <div style="text-align:center;margin:20px 0;">
            <div style="font-size:13px;color:#64748b;">Your one-time code</div>
            <div style="font-size:34px;font-weight:bold;letter-spacing:8px;color:#0f2a4a;">{{ $code }}</div>
            <div style="font-size:12px;color:#64748b;">Valid till {{ $c->expires_at->format('d M Y, h:i A') }}</div>
        </div>

        <p style="margin:0 0 8px;font-weight:bold;">How to verify before you pay:</p>
        <ol style="margin:0 0 16px;padding-left:20px;">
            <li>Check that the person's name is <strong>{{ $e->name }}</strong>.</li>
            <li>Read this code to them. They enter it on their phone in our system.</li>
            <li>Pay only when their screen shows a green <strong>"Verified"</strong> with the same name and amount.</li>
        </ol>
        <p style="margin:0;font-size:12px;color:#b91c1c;">Don't share this code with anyone else. If someone else comes, or the screen doesn't say Verified, please don't pay. Call us{{ config('company.phone') ? ' on '.config('company.phone') : '' }}.</p>
    </td></tr>
</table>
</body>
</html>
