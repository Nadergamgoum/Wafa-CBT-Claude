@if (session('portal_status'))
    <div class="pt-flash" role="status">@include('portal.partials.icon', ['name' => 'check', 'size' => 18])<span>{{ session('portal_status') }}</span></div>
@endif
@if ($errors->has('form') || $errors->has('users'))
    <div class="pt-flash pt-flash--err" role="alert">@include('portal.partials.icon', ['name' => 'info', 'size' => 18])<span>{{ $errors->first('form') ?: $errors->first('users') }}</span></div>
@endif
