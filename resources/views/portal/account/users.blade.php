@extends('portal.layout')
@section('title', __('portal.acct.users'))
@section('content')
<header class="pt-head">
    <p class="pt-eyebrow"><a href="{{ route('client.account') }}" class="pt-crumb">{{ __('portal.acct.title') }}</a></p>
    <h1>{{ __('portal.acct.users') }}</h1>
    <p class="pt-head__intro">{{ __('portal.acct.users_sub') }}</p>
</header>
@include('portal.requests.partials.flash')
<div class="pt-grid">
    <section class="pt-card pt-span-7">
        <div class="pt-userlist">
            @foreach ($users as $u)
                <div class="pt-userrow">
                    <span class="pt-user__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                    <span class="pt-userrow__main"><strong>{{ $u->name }}@if ($u->id === $user->id) <em class="pt-tag">{{ __('portal.acct.you') }}</em>@endif</strong>
                        <small dir="ltr">{{ $u->email }}</small></span>
                    <span class="pt-userrow__role">{{ __('portal.acct.roles.'.$u->role) }}</span>
                    <span @class(['pt-status', 'pt-status--completed' => $u->is_active && ! $u->pendingSetup(), 'pt-status--info_required' => $u->pendingSetup(), 'pt-status--cancelled' => ! $u->is_active])>
                        {{ ! $u->is_active ? __('portal.acct.inactive') : ($u->pendingSetup() ? __('portal.acct.pending') : __('portal.acct.active')) }}</span>
                    @if ($u->id !== $user->id && in_array($u->role, \App\Models\Portal\ClientUser::INVITABLE_ROLES, true))
                        <form method="post" action="{{ route('client.account.users.toggle', $u->id) }}">@csrf
                            <button class="pt-btn pt-btn--ghost pt-btn--sm" type="submit">{{ $u->is_active ? __('portal.acct.deactivate') : __('portal.acct.activate') }}</button></form>
                    @else<span></span>@endif
                </div>
            @endforeach
        </div>
    </section>
    <section class="pt-card pt-span-5">
        <header class="pt-card__head"><div><h2>{{ __('portal.acct.invite') }}</h2><p>{{ __('portal.acct.invite_note') }}</p></div></header>
        <form method="post" action="{{ route('client.account.users.invite') }}" class="pt-formgrid pt-formgrid--1">@csrf
            <label class="pt-field"><span>{{ __('portal.acct.name') }}</span><input type="text" name="name" required maxlength="120" value="{{ old('name') }}">@error('name', 'invite')<small class="pt-error">{{ $message }}</small>@enderror</label>
            <label class="pt-field"><span>{{ __('portal.acct.email') }}</span><input type="email" name="email" required maxlength="190" dir="ltr" value="{{ old('email') }}">@error('email', 'invite')<small class="pt-error">{{ $message }}</small>@enderror</label>
            <label class="pt-field"><span>{{ __('portal.acct.role') }}</span><select name="role">@foreach (\App\Models\Portal\ClientUser::INVITABLE_ROLES as $r)<option value="{{ $r }}">{{ __('portal.acct.roles.'.$r) }}</option>@endforeach</select></label>
            <label class="pt-field"><span>{{ __('portal.acct.language') }}</span><select name="locale"><option value="en">English</option><option value="ar">العربية</option></select></label>
            <div class="pt-formgrid__actions"><button class="pt-btn pt-btn--primary" type="submit">{{ __('portal.acct.invite_send') }}</button></div>
        </form>
    </section>
</div>
@endsection
