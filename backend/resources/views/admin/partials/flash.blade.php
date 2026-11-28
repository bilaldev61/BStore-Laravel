{{-- Flash + validation messages, shared by every list screen. --}}
@if (session('status'))
<div class="flash flash-ok">{{ session('status') }}</div>
@endif
@if (session('error'))
<div class="flash flash-error">{{ session('error') }}</div>
@endif
@if ($errors->any())
<div class="flash flash-error">{{ $errors->first() }}</div>
@endif