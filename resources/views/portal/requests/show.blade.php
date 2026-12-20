@extends('portal.layout')
@section('title', $r->reference)
@section('content')
@php
    $tz = config('portal.timezone');
    $fmt = fn ($d) => $d?->timezone($tz)->translatedFormat('j M Y · H:i');
    $maxMb = (int) config('portal.requests.max_file_mb', 10);
    $maxN = (int) config('portal.requests.max_files', 10);
    $accept = implode(',', array_map(fn ($e) => '.'.$e, array_keys(config('portal.requests.file_types', []))));
    $docs = \App\Portal\Requests\RequestTypes::settings($client, $r->type)['documents'];
@endphp
<header class="pt-head pt-head--row">
    <div>
        <p class="pt-eyebrow"><a href="{{ route('client.requests.mine') }}" class="pt-crumb">{{ __('portal.nav5.requests') }}</a> · <span class="pt-mono">{{ $r->reference }}</span></p>
        <h1 class="pt-head__withicon"><span class="pt-service__icon">@include('portal.partials.icon', ['name' => $def['icon'], 'size' => 24])</span>{{ $r->typeLabel() }}
            @if ($r->isUrgent())<em class="pt-urgent">{{ __('portal.req.urgent_badge') }}</em>@endif</h1>
        @if ($r->subject_name)<p class="pt-head__intro">{{ $r->subject_name }}@if ($r->subject_member_no) · <span class="pt-mono">{{ $r->subject_member_no }}</span>@endif</p>@endif
    </div>
    <div class="pt-head__actions">
        @if ($r->canClientEdit() && $r->submitted_by === $user->id)
            <a class="pt-btn pt-btn--primary" href="{{ route('client.requests.show', [$r->reference, 'edit' => 1]) }}">{{ __('portal.req.edit_draft') }}</a>
        @endif
    </div>
</header>
@include('portal.requests.partials.flash')
@if (session('portal_submitted'))
    <section class="pt-confirm" role="status">
        <span class="pt-confirm__icon">@include('portal.partials.icon', ['name' => 'check', 'size' => 28])</span>
        <div><h2>{{ __('portal.req.confirm_title') }}</h2><p>{{ __('portal.req.confirm_text', ['reference' => $r->reference]) }}</p></div>
    </section>
@endif

<section class="pt-reqstatus">
    <div class="pt-reqstatus__main">
        <span class="pt-reqstatus__label">{{ __('portal.req.col.status') }}</span>
        @include('portal.requests.partials.status', ['status' => $r->status])
        @if ($r->status === 'completed' && $r->outcome)<span class="pt-reqstatus__outcome">{{ __('portal.req.outcome_label') }}: <strong>{{ __('portal.req.outcome.'.$r->outcome) }}</strong></span>@endif
    </div>
    <dl class="pt-reqstatus__meta">
        <div><dt>{{ __('portal.req.submitted_on') }}</dt><dd>{{ $fmt($r->submitted_at) ?? '—' }}</dd></div>
        <div><dt>{{ __('portal.req.last_update') }}</dt><dd>{{ $fmt($r->client_updated_at ?? $r->updated_at) }}</dd></div>
        @if ($r->required_by)<div><dt>{{ __('portal.req.required_by') }}</dt><dd>{{ $fmt($r->required_by) }}</dd></div>@endif
        <div class="pt-reqstatus__next"><dt>{{ __('portal.req.next_action') }}</dt><dd>{{ __('portal.req.next.'.$r->status) }}</dd></div>
    </dl>
</section>
@if ($r->status === 'info_required' && $r->client_action)
    <div class="pt-note pt-note--warn">@include('portal.partials.icon', ['name' => 'info', 'size' => 18])<span><strong>{{ __('portal.req.next_action') }}:</strong> {{ $r->client_action }}</span></div>
@endif
@if (in_array($r->status, ['rejected', 'completed', 'cancelled'], true) && $r->outcome_reason)
    <div class="pt-note">@include('portal.partials.icon', ['name' => 'info', 'size' => 18])<span>{{ $r->outcome_reason }}</span></div>
@endif
@if ($r->status === 'completed')<p class="pt-hint">{{ __('portal.req.completed_note') }}</p>@endif

<div class="pt-grid">
    <section class="pt-card pt-span-7" id="timeline" aria-labelledby="tl-h">
        <header class="pt-card__head"><div><h2 id="tl-h">{{ __('portal.req.timeline') }}</h2></div></header>
        @if ($r->canClientReply())
            <form class="pt-reply" method="post" action="{{ route('client.requests.reply', $r->reference) }}" enctype="multipart/form-data" data-reply>
                @csrf
                <label for="reply-body" class="pt-sr">{{ __('portal.req.reply') }}</label>
                <textarea id="reply-body" name="body" rows="3" maxlength="4000" placeholder="{{ __('portal.req.reply_ph') }}">{{ old('body') }}</textarea>
                @error('body')<small class="pt-error">{{ $message }}</small>@enderror
                @foreach ($errors->get('files.*') as $msgs)<small class="pt-error">{{ implode(' ', $msgs) }}</small>@endforeach
                <div class="pt-filerows" data-files data-max="{{ $maxN }}" data-max-mb="{{ $maxMb }}">
                    <div class="pt-filerow" data-filerow>
                        <select name="labels[]" aria-label="{{ __('portal.req.doc_type') }}">@foreach ($docs as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach</select>
                        <input type="file" name="files[]" accept="{{ $accept }}" aria-label="{{ __('portal.req.attach') }}">
                        <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-file-remove hidden>{{ __('portal.req.remove') }}</button>
                    </div>
                </div>
                <div class="pt-reply__bar">
                    <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-file-add>+ {{ __('portal.req.attach_more') }}</button>
                    <small class="pt-hint">{{ __('portal.req.attach_hint', ['mb' => $maxMb, 'n' => $maxN]) }}</small>
                    <button type="submit" class="pt-btn pt-btn--primary">{{ __('portal.req.send') }}</button>
                </div>
                <small class="pt-error" data-file-error hidden></small>
            </form>
        @elseif ($r->isClosed())
            <p class="pt-hint">{{ __('portal.req.closed_note') }}</p>
        @endif
        <ol class="pt-timeline">
            @forelse (array_reverse($timeline) as $item)
                @php $e = $item['event']; $mine = $e->actor_type === 'client' && $e->actor_id === $user->id; @endphp
                <li @class(['pt-tl', 'pt-tl--wafa' => $e->actor_type === 'admin', 'pt-tl--status' => in_array($e->kind, ['status', 'submitted', 'cancelled', 'documents_requested'], true)])>
                    <div class="pt-tl__head"><strong>{{ $mine ? __('portal.req.you') : $e->authorName() }}</strong>
                        <span>{{ __('portal.req.event.'.$e->kind) }}@if ($e->kind === 'status' && ($e->data['to'] ?? null)) → {{ __('portal.req.status.'.$e->data['to']) }}@endif</span>
                        <time datetime="{{ $e->created_at?->toIso8601String() }}">{{ $fmt($e->created_at) }}</time></div>
                    @if ($e->body)<p class="pt-tl__body">{{ $e->body }}</p>@endif
                    @if ($e->kind === 'status' && ($e->data['outcome'] ?? null))<p class="pt-tl__body">{{ __('portal.req.outcome_label') }}: {{ __('portal.req.outcome.'.$e->data['outcome']) }}</p>@endif
                    @foreach ($item['files'] as $f)
                        <div class="pt-tl__file">@include('portal.partials.icon', ['name' => 'clip', 'size' => 16])
                            @if ($f->available())<a href="{{ $sign($f) }}" rel="nofollow">{{ $f->original_name }}</a>@else<span>{{ $f->original_name }}</span>@endif<small>{{ $f->sizeLabel() }}</small></div>
                    @endforeach
                </li>
            @empty
                <li class="pt-hint">{{ __('portal.req.timeline_empty') }}</li>
            @endforelse
        </ol>
    </section>
    <aside class="pt-span-5 pt-stack">
        <section class="pt-card">
            <header class="pt-card__head"><div><h2>{{ __('portal.req.submitted_info') }}</h2></div></header>
            @foreach ($fields as $step => $rows)
                <h3 class="pt-subtitle">{{ __('portal.req.steps.'.$step) }}</h3>
                <dl class="pt-dl">@foreach ($rows as [$label, $value, $multi])<div><dt>{{ $label }}</dt><dd @class(['is-multi' => $multi])>{{ $value }}</dd></div>@endforeach</dl>
            @endforeach
        </section>
        <section class="pt-card">
            <header class="pt-card__head"><div><h2>{{ __('portal.req.attached') }}</h2></div></header>
            <ul class="pt-filelist">
                @forelse ($files as $f)
                    <li>@include('portal.partials.icon', ['name' => 'clip', 'size' => 16])
                        @if ($f->available())<a href="{{ $sign($f) }}" rel="nofollow">{{ $f->original_name }}</a>@else<span>{{ $f->original_name }}</span>@endif
                        <small>{{ $f->label }}@if ($f->uploader_type === 'admin') · {{ __('portal.req.wafa_team') }}@endif · {{ $f->sizeLabel() }}</small></li>
                @empty
                    <li class="pt-hint">—</li>
                @endforelse
            </ul>
        </section>
        @if ($r->canClientCancel() && ($r->submitted_by === $user->id || $user->may('requests_all')))
            <details class="pt-card pt-cancel">
                <summary>{{ __('portal.req.cancel_request') }}</summary>
                <form method="post" action="{{ route('client.requests.cancel', $r->reference) }}" data-confirm="{{ __('portal.req.cancel_confirm') }}">@csrf
                    <label for="cancel-reason">{{ __('portal.req.cancel_reason') }}</label>
                    <textarea id="cancel-reason" name="reason" rows="2" maxlength="1000"></textarea>
                    <button type="submit" class="pt-btn pt-btn--danger">{{ __('portal.req.cancel_request') }}</button>
                </form>
            </details>
        @endif
    </aside>
</div>
<script type="application/json" id="req-i18n">{!! json_encode(['too_big' => __('portal.req.file_errors.size'), 'type' => __('portal.req.file_errors.type'),
    'types' => array_keys(config('portal.requests.file_types', []))], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection
