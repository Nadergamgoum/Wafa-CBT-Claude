@extends('portal.layout')
@section('title', $ticket->reference)
@section('content')
@php
    $accept = implode(',', array_map(fn ($e) => '.'.$e, array_keys(config('portal.requests.file_types', []))));
    $fmt = fn ($d) => $d?->timezone(config('portal.timezone'))->format('d M Y, H:i');
@endphp
<header class="pt-head">
    <p class="pt-eyebrow"><a class="pt-link" href="{{ route('client.support.mine') }}">{{ __('portal.support.mine') }}</a> · <span dir="ltr">{{ $ticket->reference }}</span></p>
    <h1>{{ $ticket->subject }}</h1>
    <p class="pt-head__intro">{{ $ticket->categoryLabel() }} · {{ __('portal.support.priorities.'.$ticket->priority) }} ·
        <span @class(['pt-status', 'is-closed' => $ticket->isClosed()])>{{ $ticket->statusLabel() }}</span></p>
</header>
@include('portal.requests.partials.flash')
<section class="pt-card" aria-labelledby="tl-h">
    <header class="pt-card__head"><div><h2 id="tl-h">{{ __('portal.support.timeline') }}</h2></div></header>
    <ol class="pt-thread">
        @foreach ($events as $e)
            <li @class(['pt-thread__item', 'is-wafa' => $e->actor_type !== 'client'])>
                <p class="pt-thread__meta"><strong>{{ $e->actor_type === 'client' ? __('portal.support.you') : __('portal.support.wafa') }}</strong>
                    · {{ __('portal.support.event.'.$e->kind, ['status' => \App\Portal\Support\SupportDesk::statusLabel($e->data['to'] ?? $ticket->status)]) }} · {{ $fmt($e->created_at) }}</p>
                @if ($e->body)<p class="pt-thread__body">{!! nl2br(e($e->body)) !!}</p>@endif
                @foreach ($e->files as $f)
                    <a class="pt-file" href="{{ route('client.support.file', [$ticket->reference, $f->id]) }}">@include('portal.partials.icon', ['name' => 'clip', 'size' => 16])<span>{{ $f->original_name }}</span><small>{{ $f->sizeLabel() }}</small></a>
                @endforeach
            </li>
        @endforeach
    </ol>
    @if ($ticket->isClosed())
        <p class="pt-hint">{{ __('portal.support.closed_reply') }}</p>
    @else
        <form class="pt-reply" method="post" action="{{ route('client.support.reply', $ticket->reference) }}" enctype="multipart/form-data">
            @csrf
            <label for="reply-body">{{ __('portal.support.fields.body') }}</label>
            <textarea id="reply-body" name="body" rows="3" maxlength="4000">{{ old('body') }}</textarea>
            @error('body')<small class="pt-error">{{ $message }}</small>@enderror
            @error('files')<small class="pt-error">{{ $message }}</small>@enderror
            <div class="pt-reply__bar">
                <input type="file" name="files[]" multiple accept="{{ $accept }}" aria-label="{{ __('portal.support.fields.files') }}">
                <button type="submit" class="pt-btn pt-btn--primary">{{ __('portal.support.send') }}</button>
            </div>
        </form>
    @endif
</section>
@endsection
