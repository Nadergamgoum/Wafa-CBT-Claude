<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Portal\AuditLog;
use App\Models\Portal\ClientUser;
use App\Portal\Requests\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * My Profile & Security, and (Client Administrators only) the organisation's portal users. A client user can never
 * change their own organisation, role or permissions; Client Administrators can invite only Analysts and Viewers and
 * cannot change other administrators or themselves. Passwords are never e-mailed; tokens are stored as hashes.
 */
class AccountController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user('client');

        return view('portal.account.show', ['user' => $user, 'client' => $user->client]);
    }

    public function profile(Request $request)
    {
        $user = $request->user('client');
        $data = $request->validate(['name' => 'required|string|min:2|max:120', 'locale' => 'required|in:en,ar']);
        $user->forceFill(['name' => trim(strip_tags($data['name'])), 'locale' => $data['locale']])->save();
        $request->session()->put('portal_locale', $data['locale']);
        AuditLog::record('account.profile_updated', $user->client_id, ['user' => $user->id]);

        return redirect()->route('client.account')->with('portal_status', __('portal.acct.saved', [], $data['locale']));
    }

    public function password(Request $request)
    {
        $user = $request->user('client');
        $data = $request->validateWithBag('password', [
            'current_password' => 'required|string|max:200',
            'password' => ['required', 'string', 'max:200', 'confirmed', 'different:current_password', Password::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ]);
        if (! Hash::check($data['current_password'], $user->password)) {
            AuditLog::record('account.password_failed', $user->client_id, ['user' => $user->id]);
            throw ValidationException::withMessages(['current_password' => __('portal.acct.password_wrong')])->errorBag('password');
        }
        $user->forceFill(['password' => Hash::make($data['password']), 'password_changed_at' => now(),
            'session_epoch' => (int) $user->session_epoch + 1, 'remember_token' => Str::random(60)])->save();
        // Keep this session; every other session fails the epoch check in PortalContext.
        $request->session()->put('portal_epoch', (int) $user->session_epoch);
        $request->session()->regenerate();
        AuditLog::record('account.password_changed', $user->client_id, ['user' => $user->id]);
        Notifier::mail($user->email, 'password_changed', $user->locale ?: 'en', [], route('client.login'));

        return redirect()->route('client.account')->with('portal_status', __('portal.acct.password_saved'));
    }

    public function email(Request $request)
    {
        $user = $request->user('client');
        $data = $request->validateWithBag('email', ['email' => 'required|email:rfc|max:190', 'current_password' => 'required|string|max:200']);
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('portal.acct.password_wrong')])->errorBag('email');
        }
        $email = mb_strtolower(trim($data['email']));
        if ($email === $user->email || ClientUser::query()->withoutGlobalScopes()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('portal.acct.email_taken')])->errorBag('email');
        }
        $token = Str::random(64);
        $user->forceFill(['pending_email' => $email, 'email_token_hash' => hash('sha256', $token), 'email_token_expires_at' => now()->addMinutes(60)])->save();
        AuditLog::record('account.email_change_requested', $user->client_id, ['user' => $user->id]);
        Notifier::mail($email, 'email_verify', $user->locale ?: 'en', [], route('client.account.email.verify', $token));

        return redirect()->route('client.account')->with('portal_status', __('portal.acct.email_sent'));
    }

    public function verifyEmail(Request $request, string $token)
    {
        $user = ClientUser::query()->withoutGlobalScopes()->where('email_token_hash', hash('sha256', $token))->first();
        if (! $user || ! $user->pending_email || ! $user->email_token_expires_at || $user->email_token_expires_at->isPast()
            || ClientUser::query()->withoutGlobalScopes()->where('email', $user->pending_email)->whereKeyNot($user->id)->exists()) {
            return redirect()->route(auth('client')->check() ? 'client.account' : 'client.login')->withErrors(['email' => __('portal.acct.email_invalid')]);
        }
        $old = $user->email;
        $user->forceFill(['email' => $user->pending_email, 'pending_email' => null, 'email_token_hash' => null, 'email_token_expires_at' => null])->save();
        AuditLog::record('account.email_changed', $user->client_id, ['user' => $user->id]);
        Notifier::mail($old, 'email_changed', $user->locale ?: 'en', [], route('client.login'));

        return redirect()->route(auth('client')->check() ? 'client.account' : 'client.login')->with('portal_status', __('portal.acct.email_done'));
    }

    // ------------------------------------------------------------------ Client Administrator: portal users

    protected function admin(Request $request): ClientUser
    {
        $user = $request->user('client');
        abort_unless($user->may('users_manage'), 403);

        return $user;
    }

    public function users(Request $request)
    {
        $user = $this->admin($request);
        $users = ClientUser::query()->where('client_id', $user->client_id)->orderBy('name')->get();

        return view('portal.account.users', ['user' => $user, 'client' => $user->client, 'users' => $users]);
    }

    public function invite(Request $request)
    {
        $user = $this->admin($request);
        $data = $request->validateWithBag('invite', ['name' => 'required|string|min:2|max:120', 'email' => 'required|email:rfc|max:190',
            'role' => ['required', Rule::in(ClientUser::INVITABLE_ROLES)], 'locale' => 'required|in:en,ar']);
        $email = mb_strtolower(trim($data['email']));
        if (ClientUser::query()->withoutGlobalScopes()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('portal.acct.email_taken')])->errorBag('invite');
        }
        $token = Str::random(64);
        DB::transaction(function () use ($user, $data, $email, $token) {
            $new = new ClientUser;
            $new->forceFill(['client_id' => $user->client_id, 'name' => trim(strip_tags($data['name'])), 'email' => $email, 'role' => $data['role'],
                'locale' => $data['locale'], 'is_active' => true, 'password' => Hash::make(Str::random(48)), 'invited_by' => $user->id,
                'setup_token_hash' => hash('sha256', $token), 'setup_expires_at' => now()->addHours(72)])->save();
            AuditLog::record('account.user_invited', $user->client_id, ['by' => $user->id, 'user' => $new->id, 'role' => $data['role']]);
        });
        Notifier::mail($email, 'invite', $data['locale'], [], route('client.setup', $token));

        return redirect()->route('client.account.users')->with('portal_status', __('portal.acct.invited', ['email' => $email]));
    }

    public function toggle(Request $request, int $id)
    {
        $user = $this->admin($request);
        $target = ClientUser::query()->where('client_id', $user->client_id)->whereKey($id)->firstOrFail();
        if ($target->id === $user->id || ! in_array($target->role, ClientUser::INVITABLE_ROLES, true)) {
            return back()->withErrors(['users' => __('portal.acct.user_forbidden')]);
        }
        $target->forceFill(['is_active' => ! $target->is_active, 'session_epoch' => (int) $target->session_epoch + 1])->save();
        AuditLog::record($target->is_active ? 'account.user_activated' : 'account.user_deactivated', $user->client_id, ['by' => $user->id, 'user' => $target->id]);

        return back()->with('portal_status', __('portal.acct.user_saved'));
    }

    // ------------------------------------------------------------------ invitation: choose a password (guest)

    protected function invitee(string $token): ?ClientUser
    {
        $u = ClientUser::query()->withoutGlobalScopes()->where('setup_token_hash', hash('sha256', $token))->first();

        return $u && $u->is_active && $u->setup_expires_at && $u->setup_expires_at->isFuture() && $u->client?->usable() ? $u : null;
    }

    public function setupForm(Request $request, string $token)
    {
        $u = $this->invitee($token);
        if ($u && ! $request->session()->has('portal_locale')) {
            app()->setLocale($u->locale ?: 'en');
        }

        return view('portal.account.setup', ['invitee' => $u, 'token' => $token]);
    }

    public function setup(Request $request, string $token)
    {
        $u = $this->invitee($token);
        abort_unless($u, 404);
        $data = $request->validate(['password' => ['required', 'string', 'max:200', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()->symbols()]]);
        $u->forceFill(['password' => Hash::make($data['password']), 'password_changed_at' => now(), 'setup_token_hash' => null, 'setup_expires_at' => null,
            'session_epoch' => (int) $u->session_epoch + 1])->save();
        AuditLog::record('account.setup_completed', $u->client_id, ['user' => $u->id]);
        Auth::guard('client')->logout();

        return redirect()->route('client.login')->with('portal_status', __('portal.acct.setup_done'));
    }
}
