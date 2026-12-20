@extends('portal.layout')
@section('title', __('portal.req.types.'.$type.'.title'))
@section('content')
@php
    use App\Portal\Requests\RequestTypes;
    $steps = $def['steps'];
    $stepKeys = array_merge(array_keys($steps), ['documents', 'review']);
    $action = $request ? route('client.requests.update', $request->reference) : route('client.requests.store', $type);
    $val = fn ($k) => old('data.'.$k, $data[$k] ?? '');
    $maxMb = (int) config('portal.requests.max_file_mb', 10);
    $maxN = (int) config('portal.requests.max_files', 10);
    $accept = implode(',', array_map(fn ($e) => '.'.$e, array_keys(config('portal.requests.file_types', []))));
@endphp
<header class="pt-head">
    <p class="pt-eyebrow"><a href="{{ route('client.requests.index') }}" class="pt-crumb">{{ __('portal.req.title') }}</a>@if ($request) · <span class="pt-mono">{{ $request->reference }}</span> · {{ __('portal.req.status.draft') }}@endif</p>
    <h1 class="pt-head__withicon"><span class="pt-service__icon">@include('portal.partials.icon', ['name' => $def['icon'], 'size' => 24])</span>{{ __('portal.req.types.'.$type.'.title') }}</h1>
    <p class="pt-head__intro">{{ __('portal.req.types.'.$type.'.desc') }}</p>
</header>
@include('portal.requests.partials.flash')
@if ($type === 'urgent')<p class="pt-note pt-note--warn">@include('portal.partials.icon', ['name' => 'urgent', 'size' => 18]){{ __('portal.req.urgent_note') }}</p>@endif
@if (RequestTypes::isClaim($type))<p class="pt-note">@include('portal.partials.icon', ['name' => 'info', 'size' => 18]){{ __('portal.req.claim_note') }}</p>@endif
@if ($type === 'member_deletion')<p class="pt-note">@include('portal.partials.icon', ['name' => 'info', 'size' => 18]){{ __('portal.req.deletion_note') }}</p>@endif
@if ($settings['instructions'])<p class="pt-note">{{ $settings['instructions'] }}</p>@endif

@if ($errors->any() && ! $errors->has('form'))
    <div class="pt-flash pt-flash--err" role="alert">@include('portal.partials.icon', ['name' => 'info', 'size' => 18])
        <span>{{ __('portal.req.errors.form') }} @if ($errors->has('duplicate'))<strong>{{ $errors->first('duplicate') }}</strong>@endif @if ($errors->has('files')) {{ $errors->first('files') }}@endif
            @foreach ($errors->get('files.*') as $msgs) {{ implode(' ', $msgs) }}@endforeach</span></div>
@endif

<form class="pt-wizard" method="post" action="{{ $action }}" enctype="multipart/form-data" data-wizard novalidate
      data-search="{{ route('client.api.request.members') }}">
    @csrf
    <ol class="pt-steps" data-steps>
        @foreach ($stepKeys as $i => $s)
            <li class="pt-steps__item" data-step-tab="{{ $i }}"><span class="pt-steps__n">{{ $i + 1 }}</span><span class="pt-steps__label">{{ __('portal.req.steps.'.$s) }}</span></li>
        @endforeach
    </ol>

    @foreach ($steps as $stepKey => $fields)
        <fieldset class="pt-step" data-step="{{ $loop->index }}">
            <legend class="pt-step__title">{{ __('portal.req.steps.'.$stepKey) }}</legend>
            <div class="pt-fields">
            @foreach ($fields as $key => $f)
                @php
                    [$kind, $required, $extra] = $f + [2 => []];
                    $show = $extra['show_if'] ?? [];
                    $err = $errors->first('data.'.$key) ?: $errors->first('data.'.$key.'_name');
                    $id = 'f-'.$key;
                    $wide = in_array($kind, ['textarea', 'member'], true);
                @endphp
                <div @class(['pt-field', 'pt-field--wide' => $wide, 'has-error' => $err]) data-field="{{ $key }}" @if ($show) data-show-if='@json($show)' @endif>
                    <label for="{{ $id }}">{{ __('portal.req.fields.'.$key) }}@if ($required)<span class="pt-req" aria-hidden="true">*</span>@else<span class="pt-opt">{{ __('portal.req.optional') }}</span>@endif</label>
                    @switch($kind)
                        @case('textarea')
                            <textarea id="{{ $id }}" name="data[{{ $key }}]" rows="4" maxlength="{{ $extra['max'] ?? 4000 }}" @if($required) data-required @endif>{{ $val($key) }}</textarea>
                            @break
                        @case('date')
                            <input id="{{ $id }}" type="date" name="data[{{ $key }}]" value="{{ $val($key) }}" @if(! empty($extra['past'])) max="{{ now(config('portal.timezone'))->toDateString() }}" @endif @if($required) data-required @endif>
                            @break
                        @case('datetime')
                            <input id="{{ $id }}" type="datetime-local" name="data[{{ $key }}]" value="{{ $val($key) }}" @if($required) data-required @endif>
                            @break
                        @case('select')
                        @case('plan')
                        @case('region')
                            <select id="{{ $id }}" name="data[{{ $key }}]" @if($required) data-required @endif>
                                <option value="">—</option>
                                @foreach (RequestTypes::options($client, $key, $f) as $v => $label)
                                    <option value="{{ $v }}" @selected((string) $val($key) === (string) $v)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @break
                        @case('member')
                            @php $token = $val($key); $label = old('data.'.$key.'_label', $data[$key.'_label'] ?? null); @endphp
                            <div class="pt-picker" data-picker>
                                <input type="hidden" name="data[{{ $key }}]" value="{{ $token }}" data-picker-value @if($required && empty($extra['manual'])) data-required @endif>
                                <input type="hidden" name="data[{{ $key }}_label]" value="{{ $label }}" data-picker-labelinput>
                                <div class="pt-picker__chosen" data-picker-chosen @if(! $token) hidden @endif>
                                    @include('portal.partials.icon', ['name' => 'check', 'size' => 18])<span data-picker-label>{{ $label ?: '✓' }}</span>
                                    <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-picker-clear>{{ __('portal.req.change') }}</button>
                                </div>
                                <div class="pt-picker__search" data-picker-search @if($token) hidden @endif>
                                    <input id="{{ $id }}" type="search" autocomplete="off" placeholder="{{ __('portal.req.search_member') }}" aria-describedby="{{ $id }}-h" data-picker-input>
                                    <ul class="pt-picker__list" role="listbox" data-picker-list hidden></ul>
                                </div>
                                <small id="{{ $id }}-h" class="pt-hint">{{ $key === 'principal' ? __('portal.req.hint.principal') : __('portal.req.hint.member') }}</small>
                                @if (! empty($extra['manual']))
                                    <div class="pt-picker__manual" data-picker-manual>
                                        <small class="pt-hint">{{ __('portal.req.hint.manual') }}</small>
                                        <div class="pt-fields pt-fields--inner">
                                            <div class="pt-field"><label for="{{ $id }}-n">{{ __('portal.req.fields.manual_name') }}</label><input id="{{ $id }}-n" type="text" name="data[{{ $key }}_name]" maxlength="160" value="{{ $val($key.'_name') }}"></div>
                                            <div class="pt-field"><label for="{{ $id }}-s">{{ __('portal.req.fields.member_staff_no') }}<span class="pt-opt">{{ __('portal.req.optional') }}</span></label><input id="{{ $id }}-s" type="text" name="data[{{ $key }}_staff_no]" maxlength="40" value="{{ $val($key.'_staff_no') }}"></div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                            @break
                        @default
                            <input id="{{ $id }}" type="text" name="data[{{ $key }}]" value="{{ $val($key) }}" maxlength="{{ $extra['max'] ?? 160 }}" @if($required) data-required @endif>
                    @endswitch
                    @if (in_array($key, ['policy_kind'], true))<small class="pt-hint">{{ __('portal.req.hint.policy_kind') }}</small>@endif
                    @if ($err)<small class="pt-error">{{ $err }}</small>@endif
                    <small class="pt-error" data-error hidden>{{ __('validation.required', ['attribute' => __('portal.req.fields.'.$key)]) }}</small>
                </div>
            @endforeach
            </div>
            @if ($stepKey === 'claimant')<p class="pt-hint">{{ __('portal.req.hint.claimant') }}</p>@endif
            @if (! empty($def['sensitive']) && $loop->first)<p class="pt-hint">@include('portal.partials.icon', ['name' => 'account', 'size' => 16]) {{ __('portal.req.sensitive_note') }}</p>@endif
        </fieldset>
    @endforeach

    <fieldset class="pt-step" data-step="{{ count($steps) }}">
        <legend class="pt-step__title">{{ __('portal.req.steps.documents') }}</legend>
        <div class="pt-docs">
            <div class="pt-docs__list"><h3>{{ __('portal.req.docs_expected') }}</h3>
                <ul>@foreach ($settings['documents'] as $d)<li>@include('portal.partials.icon', ['name' => 'requests', 'size' => 16]){{ $d }}</li>@endforeach</ul>
                @if ($settings['require_documents'])<p class="pt-note pt-note--sm">{{ __('portal.req.docs_required') }}</p>@endif
            </div>
            <div class="pt-docs__upload">
                @if ($files->count())
                    <h3>{{ __('portal.req.attached') }}</h3>
                    <ul class="pt-filelist">@foreach ($files as $f)<li>@include('portal.partials.icon', ['name' => 'clip', 'size' => 16])<span>{{ $f->original_name }}</span><small>{{ $f->label }} · {{ $f->sizeLabel() }}</small></li>@endforeach</ul>
                @endif
                <h3>{{ __('portal.req.attach') }}</h3>
                <div class="pt-filerows" data-files data-max="{{ $maxN }}" data-max-mb="{{ $maxMb }}" data-has-files="{{ $files->count() }}">
                    <div class="pt-filerow" data-filerow>
                        <select name="labels[]" aria-label="{{ __('portal.req.doc_type') }}">@foreach ($settings['documents'] as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach</select>
                        <input type="file" name="files[]" accept="{{ $accept }}" aria-label="{{ __('portal.req.attach') }}">
                        <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-file-remove hidden>{{ __('portal.req.remove') }}</button>
                    </div>
                </div>
                <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-file-add>+ {{ __('portal.req.attach_more') }}</button>
                <small class="pt-hint">{{ __('portal.req.attach_hint', ['mb' => $maxMb, 'n' => $maxN]) }}</small>
                <small class="pt-error" data-file-error hidden></small>
            </div>
        </div>
    </fieldset>

    <fieldset class="pt-step" data-step="{{ count($steps) + 1 }}">
        <legend class="pt-step__title">{{ __('portal.req.steps.review') }}</legend>
        <p class="pt-hint">{{ __('portal.req.review_intro') }}</p>
        <div class="pt-review" data-review></div>
    </fieldset>

    <div class="pt-wizard__bar">
        <button type="button" class="pt-btn pt-btn--ghost" data-prev hidden>{{ __('portal.req.back') }}</button>
        <span class="pt-wizard__spacer"></span>
        <button type="submit" name="action" value="draft" class="pt-btn pt-btn--ghost" formnovalidate>{{ __('portal.req.save_draft') }}</button>
        <button type="button" class="pt-btn pt-btn--primary" data-next hidden>{{ __('portal.req.continue') }}</button>
        <button type="submit" name="action" value="submit" class="pt-btn pt-btn--primary" data-submit>{{ __('portal.req.submit') }}</button>
    </div>
</form>
<script type="application/json" id="req-i18n">{!! json_encode(['no_match' => __('portal.req.no_match'), 'too_big' => __('portal.req.file_errors.size'), 'type' => __('portal.req.file_errors.type'),
    'count' => __('portal.req.file_errors.count', ['n' => $maxN]), 'docs_required' => __('portal.req.errors.documents_required'), 'required' => __('portal.req.required'),
    'steps' => collect($stepKeys)->map(fn ($s) => __('portal.req.steps.'.$s))->all(), 'none' => '—', 'loading' => __('portal.loading'),
    'require_documents' => $settings['require_documents'], 'types' => array_keys(config('portal.requests.file_types', []))], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection
