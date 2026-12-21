@extends('portal.layout')
@section('title', __('portal.support.new'))
@section('content')
@php
    $accept = implode(',', array_map(fn ($e) => '.'.$e, array_keys(config('portal.requests.file_types', []))));
    $loc = app()->getLocale() === 'ar' ? 'ar' : 'en';
@endphp
<header class="pt-head">
    <p class="pt-eyebrow"><a class="pt-link" href="{{ route('client.support.index') }}">{{ __('portal.support.title') }}</a></p>
    <h1>{{ __('portal.support.new') }}</h1>
</header>
<form class="pt-card pt-form" method="post" action="{{ route('client.support.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="pt-fields">
        <div @class(['pt-field', 'has-error' => $errors->has('category')])><label for="s-cat">{{ __('portal.support.fields.category') }}</label>
            <select id="s-cat" name="category" required>@foreach ($categories as $k => $c)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $c[$loc] }}</option>@endforeach</select>
            @error('category')<small class="pt-error">{{ $message }}</small>@enderror</div>
        @if ($priority)
        <div class="pt-field"><label for="s-pri">{{ __('portal.support.fields.priority') }}</label>
            <select id="s-pri" name="priority">@foreach (\App\Portal\Support\SupportDesk::PRIORITIES as $p)<option value="{{ $p }}" @selected(old('priority', 'normal') === $p)>{{ __('portal.support.priorities.'.$p) }}</option>@endforeach</select></div>
        @endif
        <div @class(['pt-field', 'pt-field--wide', 'has-error' => $errors->has('subject')])><label for="s-sub">{{ __('portal.support.fields.subject') }}</label>
            <input id="s-sub" type="text" name="subject" maxlength="160" required value="{{ old('subject') }}">
            @error('subject')<small class="pt-error">{{ $message }}</small>@enderror</div>
        <div @class(['pt-field', 'pt-field--wide', 'has-error' => $errors->has('description')])><label for="s-desc">{{ __('portal.support.fields.description') }}</label>
            <textarea id="s-desc" name="description" rows="6" maxlength="4000" required>{{ old('description') }}</textarea>
            @error('description')<small class="pt-error">{{ $message }}</small>@enderror</div>
        <div @class(['pt-field', 'pt-field--wide', 'has-error' => $errors->has('files')])><label for="s-files">{{ __('portal.support.fields.files') }}</label>
            <input id="s-files" type="file" name="files[]" multiple accept="{{ $accept }}">
            <small class="pt-hint">{{ __('portal.support.files_hint', ['mb' => config('portal.requests.max_file_mb', 10), 'n' => config('portal.requests.max_files', 10)]) }}</small>
            @error('files')<small class="pt-error">{{ $message }}</small>@enderror</div>
    </div>
    <div class="pt-form__bar"><a class="pt-btn pt-btn--ghost" href="{{ route('client.support.index') }}">{{ __('portal.support.back') }}</a>
        <button type="submit" class="pt-btn pt-btn--primary">{{ __('portal.support.submit') }}</button></div>
</form>
@endsection
