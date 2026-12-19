{{--
    The company's printed format for tax invoices, sales orders, credit / debit notes, purchase orders and
    delivery notes. Expects $d from App\Support\DocumentPrint, $back, $edit.
    Sizes are the units of the original documents, scaled once to A4 by .sheet's zoom.
--}}
@use('App\Support\DocumentPrint')
@use('App\Support\Money')
@php $name = trim(($d['kind'] === 'credit_note' ? 'Credit Note' : ucwords(strtolower($d['title']))).' '.$d['number']); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ str_replace('/', '-', $name) }}</title>
    <style>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: #000; font: 13.5px/15.5px Arial, "Liberation Sans", Helvetica, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .bar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 20px; background: #fff; border-bottom: 1px solid #cbd5e1; font-size: 14px; }
        .bar strong { flex: 1; }
        .bar a, .bar button { font: 600 13px/18px Arial, sans-serif; padding: 7px 14px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #1e293b; text-decoration: none; cursor: pointer; }
        .bar button { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .bar select { font-size: 13px; padding: 7px; border-radius: 6px; border: 1px solid #cbd5e1; }
        .ok { padding: 8px 20px; background: #dcfce7; color: #166534; font-size: 14px; }
        /* 210 × 297 mm at zoom .916 */
        .sheet { zoom: .916; width: 866px; min-height: 1220px; margin: 20px auto; padding: 22px 0 10px; background: #fff; page-break-after: always; break-after: page; display: flex; flex-direction: column; }
        .sheet:last-of-type { page-break-after: auto; break-after: auto; }
        .invoice { --w: 710px; --left: 354px; } .order { --w: 728px; --left: 370px; }
        .wrap { width: var(--w, 748px); margin: 0 auto; }
        .head { position: relative; } .head.e { height: 185px; } .order .head.e { height: 225px; } .head.plain { height: 44px; }
        .head h1 { margin: 0; text-align: center; font-size: 18px; line-height: 22px; font-weight: bold; }
        .invoice .head h1 { position: absolute; left: 226px; font-size: 16px; } .invoice .head.plain h1 { left: 0; right: 0; }
        .order .head.e h1 { position: absolute; left: 218px; }
        .copy { position: absolute; left: 366px; top: 0; font-style: italic; font-size: 13px; } .head.plain .copy { left: auto; right: 0; }
        .elabel { position: absolute; left: 551px; width: 154px; text-align: center; font-weight: bold; font-size: 13px; }
        .qr { position: absolute; left: 551px; top: 26px; width: 154px; height: 154px; } .order .qr { width: 182px; height: 182px; left: 541px; } .order .elabel { width: 182px; left: 541px; }
        .qr svg { display: block; width: 100%; height: 100%; }
        .irn { position: absolute; bottom: 14px; left: 4px; width: 440px; } .irn div { display: flex; } .irn span { width: 78px; white-space: nowrap; flex: none; } .irn b { word-break: break-all; }
        .box { border: 1px solid #000; display: flex; flex-direction: column; min-height: 962px; } .order .box { min-height: 1000px; } .order .head.e + .box { min-height: 822px; }
        .top { display: flex; border-bottom: 1px solid #000; min-height: 362px; } .order .top { min-height: 424px; }
        .l { width: var(--left); flex: none; border-right: 1px solid #000; display: flex; flex-direction: column; }
        .party { padding: 2px 4px 1px; border-bottom: 1px solid #000; } .party:last-child { border: 0; flex: 1; }
        .order .party:not(:first-child) { flex: 1; }
        .party .n { font-weight: bold; font-size: 15px; line-height: 19px; }
        .invoice .party { line-height: 14.6px; } .invoice .party ~ .party { font-size: 12.5px; line-height: 12.4px; padding-bottom: 0; } .invoice .party ~ .party .kv, .invoice .party ~ .party > div:first-child { font-size: 13.5px; line-height: 14.2px; } .invoice .party ~ .party .n { font-size: 14.5px; line-height: 17px; }
        /* Text too long for its box is narrowed, not wrapped, as in the original. */
        .fit { display: inline-block; white-space: nowrap; }
        .kv { display: flex; } .kv span:first-child { width: 117px; flex: none; }
        .r { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .cells { display: flex; border-bottom: 1px solid #000; min-height: 33px; } .order .cells { min-height: 40px; }
        .cells > div { width: 50%; padding: 0 4px; overflow: hidden; } .cells > div + div { border-left: 1px solid #000; }
        .cells .lab { white-space: nowrap; } .cells b { display: block; overflow-wrap: anywhere; } .order .cells b { padding-top: 6px; }
        .cells .two { display: flex; justify-content: space-between; gap: 6px; } .cells .two b { font-size: 11px; white-space: nowrap; letter-spacing: -.2px; }
        .tod { padding: 0 4px 6px; } .tod b { display: block; padding-top: 5px; white-space: pre-line; }
        .items { position: relative; flex: 1; min-height: 190px; display: flex; flex-direction: column; }
        .vl { position: absolute; top: 0; bottom: 0; width: 0; border-left: 1px solid #000; }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; position: relative; }
        td, th { padding: 0 4px; vertical-align: top; font-weight: normal; }
        .items thead th { height: 36px; border-bottom: 1px solid #000; text-align: center; } .items thead th:first-child { text-align: left; padding: 0 2px; } .small { font-size: 11px; line-height: 13px; }
        .items tbody:first-of-type tr:first-child td { padding-top: 9px; }
        .items tbody tr { break-inside: avoid; }
        .d { font-weight: bold; font-size: 14.5px; line-height: 17px; } .sub { font-style: italic; padding-left: 16px; white-space: pre-line; }
        .num { text-align: right; } .b { font-weight: bold; } .i { font-style: italic; } .c { text-align: center; } .nw { white-space: nowrap; }
        .p { padding-left: 2px; padding-right: 2px; } .items td.p:last-of-type { padding-right: 4px; }
        .rule { border-top: 1px solid #000; } .gap td { height: 12px; }
        .total { border-top: 1px solid #000; border-bottom: 1px solid #000; } .total td { height: 19px; border-left: 1px solid #000; } .total td:first-child { border-left: 0; } .total .amt { font-size: 17px; line-height: 19px; font-weight: bold; text-align: right; white-space: nowrap; }
        .words { padding: 0 4px 3px; position: relative; } .words em { position: absolute; right: 4px; top: 0; } .words b { display: block; padding-top: 3px; font-size: 14px; }
        .hsn { border-top: 1px solid #000; border-bottom: 1px solid #000; } .hsn th { text-align: center; } .hsn td, .hsn th { border-left: 1px solid #000; } .hsn tr > :first-child { border-left: 0; } .hsn .ln { border-top: 1px solid #000; } .hsn tr.s > * { border-top: 1px solid #000; } .hsn tr.b td { font-weight: bold; }
        .taxw { padding: 4px 4px 0; } .taxw b { font-size: 14px; padding-left: 6px; }
        .bot { display: flex; margin-top: auto; } .spacer { min-height: 12px; }
        .bl { width: var(--left); flex: none; padding: 0 4px 2px; display: flex; flex-direction: column; justify-content: flex-end; }
        .br { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: flex-end; }
        .bank { padding: 0 0 3px 4px; font-size: 13px; line-height: 14.5px; } .order .bank { padding-left: 0; } .bank div { display: flex; } .bank span { width: 121px; flex: none; white-space: nowrap; } .bank b { overflow-wrap: anywhere; }
        .sign { border-top: 1px solid #000; border-left: 1px solid #000; padding: 1px 4px 2px; min-height: 66px; display: flex; flex-direction: column; justify-content: space-between; text-align: right; }
        .sign.v { min-height: 92px; display: grid; grid-template-columns: 50% 50%; text-align: left; justify-content: stretch; align-content: space-between; }
        .u { text-decoration: underline; } .tc { font-size: 13px; line-height: 14.5px; white-space: pre-line; }
        .foot { text-align: center; font-size: 13px; padding-top: 7px; }
        .eway { --w: 748px; } .eway h1 { position: static; text-align: center; font-size: 17px; margin: 0; text-decoration: underline; }
        .eway section { border-top: 1px solid #000; padding: 7px 4px 9px; } .eway h2 { font-size: 13px; margin: 0 0 7px; } .g3 { display: grid; grid-template-columns: 32% 33% 35%; white-space: nowrap; row-gap: 3px; } .g2 { display: grid; grid-template-columns: 50% 50%; column-gap: 8px; row-gap: 4px; }
        .eway th { text-align: left; font-weight: bold; border-bottom: 1px solid #000; padding-bottom: 4px; } .eway .goods { flex: 1; } .eway td { padding-top: 3px; }
        @media print { body { background: #fff; } .bar, .ok { display: none; } .sheet { margin: 0; } }
    </style>
</head>
<body>
<div class="bar">
    <strong>{{ $name }}</strong>
    @if (count($d['copies']) > 1)
        <select id="copies" aria-label="Copies to print">
            <option value="all">All copies{{ $d['eway'] ? ' + e-Way bill' : '' }}</option>
            @foreach ($d['copies'] as $i => $copy)<option value="{{ $i }}">{{ ucfirst(strtolower($copy)) }}</option>@endforeach
            @if ($d['eway'])<option value="eway">e-Way bill only</option>@endif
        </select>
    @endif
    <a href="{{ $back }}">Back</a>
    @if ($edit)<a href="{{ $edit }}">{{ in_array($d['kind'], ['invoice', 'sales_order'], true) ? 'Edit printed details' : 'Edit' }}</a>@endif
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
</div>
@if (session('success'))<div class="ok">{{ session('success') }}</div>@endif

@foreach ($d['copies'] as $copyIndex => $copy)
    @include('print._page', ['copy' => $copy, 'copyIndex' => $copyIndex])
    @if ($loop->first && $d['eway'])
        @include('print._eway', ['e' => $d['eway']])
    @endif
@endforeach

@if (($d['einvoice']['qr'] ?? null) || ($d['eway']['details']['eway_qr'] ?? null))
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
<script>
    document.querySelectorAll('[data-qr]').forEach((box) => {
        if (typeof qrcode === 'undefined') { box.textContent = 'QR needs internet'; return; }
        const qr = qrcode(0, 'L');
        qr.addData(box.dataset.qr);
        qr.make();
        box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
    });
</script>
@endif
<script>
    document.getElementById('copies')?.addEventListener('change', (e) => {
        document.querySelectorAll('[data-copy]').forEach((s) => { s.style.display = ['all', s.dataset.copy].includes(e.target.value) ? '' : 'none'; });
    });
</script>
</body>
</html>
