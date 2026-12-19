{{-- One copy of a document. Expects $d, $copy, $copyIndex. --}}
@use('App\Support\DocumentPrint')
@use('App\Support\Money')
@php
    $invoice = $d['layout'] === 'invoice';
    $widths = $invoice
        ? ['sl' => 21, 'hsn' => 69, 'due' => 65, 'qty' => 70, 'rate_incl' => 70, 'rate' => 70, 'per' => 30, 'amount' => 102]
        : ['sl' => 22, 'hsn' => 73, 'due' => 65, 'qty' => 74, 'rate' => 73, 'per' => 32, 'amount' => 107];
    $cols = $d['columns'];
    $inner = ($invoice ? 710 : 728) - 2;
    $fixed = $widths['sl'] + $widths['amount'] + array_sum(array_map(fn ($c) => $widths[$c], $cols));
    $desc = $inner - $fixed;
    $all = ['sl' => $widths['sl'], 'desc' => $desc] + collect($cols)->mapWithKeys(fn ($c) => [$c => $widths[$c]])->all() + ['amount' => $widths['amount']];
    $heads = ['hsn' => 'HSN/SAC', 'due' => 'Due on', 'qty' => 'Quantity', 'rate_incl' => 'Rate', 'rate' => 'Rate', 'per' => 'per'];
    $cell = ['hsn' => '', 'due' => 'i nw p', 'qty' => 'num b nw p', 'rate_incl' => 'num', 'rate' => 'num', 'per' => 'p nw'];
    $key = ['hsn' => 'hsn', 'due' => 'due', 'qty' => 'qty', 'rate_incl' => 'rate_incl', 'rate' => 'rate', 'per' => 'per'];
    $co = $d['company'];
    $bank = config('company.bank');
    // A row under the items (tax, round off): its label sits in the description column, its rate beside "%".
    $extraRow = fn (string $label, ?string $rate, float $amount) => compact('label', 'rate', 'amount');
    $under = [];
    foreach ($d['extras'] as $label => $amount) { $under[] = $extraRow($label, null, $amount); }
    foreach ($d['charges'] as $c) { $under[] = $extraRow($c['label'], $c['rate'], $c['amount']); }
    if ((float) $d['round_off'] != 0) { $under[] = $extraRow('Round Off', null, (float) $d['round_off']); }
    // Narrows text with more characters than its box holds, down to 60%; longer still, it wraps.
    $fit = function (?string $text, float $room, string $origin = 'left') {
        $length = mb_strlen((string) $text);
        if ($length <= $room || $length > $room / .6) {
            return e($text);
        }
        // A right-aligned float spills to the left, so its right edge stays in place when narrowed.
        $float = $origin === 'right' ? 'float: right; ' : '';

        return new \Illuminate\Support\HtmlString('<span class="fit" style="'.$float.'transform: scaleX('.round($room / $length, 3).'); transform-origin: '.$origin.'">'.e($text).'</span>');
    };
    $signed = fn (float $v) => $v < 0 ? '(-)'.Money::format(abs($v)) : Money::format($v);
@endphp
<div class="sheet {{ $d['layout'] }}" data-copy="{{ $copyIndex }}">
    <div class="wrap head {{ $d['einvoice'] ? 'e' : 'plain' }}">
        <h1>{{ $d['title'] }}</h1>
        @if ($copy)<div class="copy">({{ $copy }})</div>@endif
        @if ($d['einvoice'])
            <div class="elabel">e-Invoice</div>
            @if ($d['einvoice']['qr'])<div class="qr" data-qr="{{ $d['einvoice']['qr'] }}"></div>@endif
            <div class="irn">
                <div><span>IRN</span>:&nbsp;<b>{{ $d['einvoice']['irn'] }}</b></div>
                <div><span>Ack No.</span>:&nbsp;<b>{{ $d['einvoice']['ack_no'] }}</b></div>
                <div><span>Ack Date</span>:&nbsp;<b>{{ $d['einvoice']['ack_date'] }}</b></div>
            </div>
        @endif
    </div>

    <div class="wrap box">
        <div class="top">
            <div class="l">
                <div class="party">
                    @if ($d['company_label'])<div>{{ $d['company_label'] }}</div>@endif
                    @include('print._company', ['co' => $co])
                </div>
                @foreach ($d['parties'] as [$label, $p])
                    <div class="party">
                        <div>{{ $label }}</div>
                        @if ($p['own'] ?? false)
                            @include('print._company', ['co' => $co, 'split' => true])
                        @else
                            <div class="n">{!! $fit($p['name'], 37) !!}</div>
                            <div style="white-space: pre-line">{{ $p['address'] }}</div>
                            @if ($p['gstin'])<div class="kv"><span>GSTIN/UIN</span><span>:&nbsp; {{ $p['gstin'] }}</span></div>@endif
                            @if ($p['state_line'])<div class="kv"><span>State Name</span><span>:&nbsp; {{ $p['state_line'] }}</span></div>@endif
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="r">
                @foreach ($d['cells'] as $row)
                    <div class="cells">
                        @foreach ($row as $c)
                            <div>
                                @if (count($c) === 4)
                                    <div class="two"><span class="lab">{{ $c[0] }}</span><span class="lab">{{ $c[2] }}</span></div>
                                    <div class="two"><b>{{ $c[1] }}</b><b>{{ $c[3] }}</b></div>
                                @else
                                    <div class="lab">{{ $c[0] }}&nbsp;</div><b>{!! $fit($c[1], 21) !!}</b>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
                <div class="tod">{{ $d['terms_label'] }}<b>{{ $d['terms_of_delivery'] }}</b></div>
            </div>
        </div>

        <div class="items">
            @php $x = 0; @endphp
            @foreach ($all as $w)@php $x += $w; @endphp @if (! $loop->last)<div class="vl" style="left: {{ $x }}px"></div>@endif @endforeach
            <table>
                <colgroup>@foreach ($all as $w)<col style="width: {{ $w }}px">@endforeach</colgroup>
                <thead><tr>
                    <th>Sl<br><span class="small">No.</span></th>
                    <th>Description of Goods</th>
                    @foreach ($cols as $c)<th class="nw">{{ $heads[$c] }}@if ($c === 'rate_incl')<br><span class="small">(Incl. of Tax)</span>@endif</th>@endforeach
                    <th>Amount</th>
                </tr></thead>
                <tbody>
                @foreach ($d['items'] as $i => $item)
                    <tr>
                        <td class="num" style="padding-right: 3px">{{ $i + 1 }}</td>
                        <td><div class="d">{{ $item['description'] }}</div>@if ($item['detail'])<div class="sub">{{ $item['detail'] }}</div>@endif</td>
                        @foreach ($cols as $c)<td class="{{ $cell[$c] }}">{!! $fit($item[$key[$c]] ?? '', ['qty' => $invoice ? 8.8 : 9.4, 'per' => 2.7, 'due' => 8.6][$c] ?? 9, $c === 'qty' || str_starts_with($c, 'rate') ? 'right' : 'left') !!}</td>@endforeach
                        <td class="num d">{!! $fit(Money::format($item['amount']), 12, 'right') !!}</td>
                    </tr>
                @endforeach
                </tbody>
                <tbody>
                <tr class="gap"><td colspan="{{ count($all) }}"></td></tr>
                @if ($d['subtotal'] !== null)
                    <tr><td colspan="{{ count($all) - 1 }}"></td><td class="num"><div class="rule">{{ Money::format($d['subtotal']) }}</div></td></tr>
                    <tr class="gap"><td colspan="{{ count($all) }}"></td></tr>
                @endif
                @foreach ($under as $u)
                    <tr>
                        <td></td>
                        <td class="num d i">{{ $u['label'] }}</td>
                        @foreach ($cols as $c)<td class="i {{ $c === 'rate' ? 'num' : '' }}">{{ $u['rate'] !== null ? ($c === 'rate' ? $u['rate'] : ($c === 'per' ? '%' : '')) : '' }}</td>@endforeach
                        <td class="num d">{{ $signed($u['amount']) }}</td>
                    </tr>
                @endforeach
                <tr class="gap"><td colspan="{{ count($all) }}"></td></tr>
                </tbody>
            </table>
        </div>

        <table class="total">
            <colgroup>@foreach ($all as $w)<col style="width: {{ $w }}px">@endforeach</colgroup>
            <tr>
                <td></td><td class="num">Total</td>
                @foreach ($cols as $c)<td class="num b nw p">{!! $c === 'qty' && $d['show_total_qty'] ? $fit($d['total_qty'], 9.4, 'right') : '' !!}</td>@endforeach
                <td class="amt">{!! $fit(Money::format($d['total']).' ₹', 11, 'right') !!}</td>
            </tr>
        </table>

        <div class="words">Amount Chargeable (in words)<em>E. &amp; O.E</em><b>{{ DocumentPrint::words($d['total']) }}</b></div>

        @if ($d['hsn_summary'])
            @php $parts = $d['interstate'] ? ['igst' => 'IGST'] : ['cgst' => 'CGST', 'sgst' => 'SGST/UTGST']; @endphp
            <table class="hsn">
                <colgroup><col><col style="width: 80px">@foreach ($parts as $p)<col style="width: 46px"><col style="width: 76px">@endforeach<col style="width: 80px"></colgroup>
                <thead>
                <tr><th>HSN/SAC</th><th>Taxable</th>@foreach ($parts as $label)<th colspan="2">{{ $label }}</th>@endforeach<th>Total</th></tr>
                <tr><th></th><th>Value</th>@foreach ($parts as $label)<th class="ln">Rate</th><th class="ln">Amount</th>@endforeach<th class="nw" style="padding: 0">Tax Amount</th></tr>
                </thead>
                <tbody>
                @foreach ($d['hsn_rows'] as $h)
                    <tr class="{{ $loop->first ? 's' : '' }}">
                        <td>{{ $h['hsn'] }}</td><td class="num">{{ Money::format($h['taxable']) }}</td>
                        @foreach ($parts as $p => $label)<td class="num">{{ (float) ($p === 'igst' ? $h['rate'] : $h['rate'] / 2) }}%</td><td class="num">{{ Money::format($h[$p]) }}</td>@endforeach
                        <td class="num">{{ Money::format($h['tax']) }}</td>
                    </tr>
                @endforeach
                <tr class="s b">
                    <td class="num">Total</td><td class="num">{{ Money::format($d['taxable']) }}</td>
                    @foreach ($parts as $p => $label)<td></td><td class="num">{{ Money::format($d[$p]) }}</td>@endforeach
                    <td class="num">{{ Money::format($d['tax']) }}</td>
                </tr>
                </tbody>
            </table>
            <div class="taxw">Tax Amount (in words) &nbsp;:<b>{{ DocumentPrint::words($d['tax']) }}</b></div>
        @endif

        <div class="spacer" style="min-height: {{ $invoice ? ($d['kind'] === 'invoice' ? 0 : 14) : ($d['bank'] ? ($d['einvoice'] ? 0 : 80) : ($d['hsn_summary'] ? 84 : 184)) }}px"></div>

        @if ($d['sign'] === 'received')
            <div style="padding: 0 4px 4px" class="kv"><span style="width: 161px">Company's PAN</span><span>: &nbsp;<b>{{ $co['pan'] }}</b></span></div>
            <div style="display: flex; border-top: 1px solid #000; min-height: 66px">
                <div style="width: var(--left); padding: 0 4px">Recd. in Good Condition</div>
                <div class="sign" style="flex: 1; border-top: 0"><b>for {{ $co['name'] }}</b><span>Authorised Signatory</span></div>
            </div>
        @else
            <div class="bot" style="margin-top: 0">
                <div class="bl">
                    <div class="kv" style="padding-bottom: {{ $d['declaration'] ? 2 : 46 }}px"><span style="width: {{ $invoice ? 154 : 161 }}px">Company's PAN</span><span>: &nbsp;<b>{{ $co['pan'] }}</b></span></div>
                    @if ($d['declaration'])<div class="tc"><span class="u">Declaration</span><br>{{ $d['declaration'] }}</div>@endif
                    @if ($d['terms'])<div class="tc" style="padding-top: 8px">Terms &amp; Conditions<br>{{ $d['terms'] }}</div>@endif
                </div>
                <div class="br">
                    @if ($d['bank'])
                        <div class="bank">
                            Company's Bank Details
                            <div><span>A/c Holder's Name</span>:&nbsp;<b>{{ $bank['account_name'] ?: $co['name'] }}</b></div>
                            <div><span>Bank Name</span>:&nbsp;<b>{{ $bank['name'] }}</b></div>
                            <div><span>A/c No.</span>:&nbsp;<b>{{ $bank['account_number'] }}</b></div>
                            <div><span>Branch &amp; IFS Code</span>:&nbsp;<b>{{ collect([$bank['branch'], $bank['ifsc']])->filter()->join(' & ') }}</b></div>
                            <div><span>SWIFT Code</span>:&nbsp;<b>{{ $bank['swift'] ?? '' }}</b></div>
                        </div>
                    @endif
                    @if ($d['sign'] === 'invoice')
                        <div class="sign v">
                            <div>Pre Authenticated by</div><b>for {{ $co['name'] }}</b>
                            <div>Authorised Signatory<br>Name &nbsp; &nbsp; &nbsp; &nbsp; &nbsp;:<br>Designation :</div>
                            <div>Issuing Signatory<br>Name &nbsp; &nbsp; &nbsp; &nbsp; &nbsp;:<br>Designation :</div>
                        </div>
                    @else
                        <div class="sign"><b>for {{ $co['name'] }}</b><span>Authorised Signatory</span></div>
                    @endif
                </div>
            </div>
        @endif
    </div>
    <div class="foot">{{ $d['footer'] }}</div>
</div>
