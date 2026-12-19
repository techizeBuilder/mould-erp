{{-- Our own details. Expects $co; $split puts GSTIN and state in two columns, as under "Ship to". --}}
<div class="n">{{ $co['name'] }}</div>
<div style="white-space: pre-line">{{ $co['address'] }}</div>
@if ($co['msme'])<div>MSME RC NO: {{ $co['msme'] }}</div>@endif
@if ($co['phone'])<div>Phone No. {{ $co['phone'] }}</div>@endif
@if ($split ?? false)
    @if ($co['email'])<div>e-mail : {{ $co['email'] }}</div>@endif
    @if ($co['gstin'])<div class="kv"><span>GSTIN/UIN</span><span>:&nbsp; {{ $co['gstin'] }}</span></div>@endif
    @if ($co['state_line'])<div class="kv"><span>State Name</span><span>:&nbsp; {{ $co['state_line'] }}</span></div>@endif
@else
    @if ($co['gstin'])<div>GSTIN/UIN: {{ $co['gstin'] }}</div>@endif
    @if ($co['state_line'])<div>State Name : &nbsp;{{ $co['state_line'] }}</div>@endif
    @if ($co['email'])<div>E-Mail : {{ $co['email'] }}</div>@endif
@endif
