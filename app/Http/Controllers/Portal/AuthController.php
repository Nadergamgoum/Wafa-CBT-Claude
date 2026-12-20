<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Portal\AuditLog;
use App\Models\Portal\ClientUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Hash of a random, discarded value: unknown e-mails cost the same time as wrong passwords. */
    private const DUMMY_HASH = '$2y$12$UHs0AheQ8pV79OC44xsRBOSWsGLlKZeZ4m309aayFW9iT08r6ffNa';

    public function show(Request $request)
    {
        if (auth('client')->check()) {
            return redirect()->route('client.dashboard');
        }

        return view('portal.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200']);
        $user = ClientUser::query()->where('email', mb_strtolower(trim($data['email'])))->first();

        // Same message and similar timing whether or not the account exists.
        $ok = $user ? Hash::check($data['password'], $user->password) : Hash::check($data['password'], self::DUMMY_HASH);
        if (! $ok || ! $user->is_active || $user->pendingSetup() || ! $user->client?->usable()) {
            if ($user) {
                AuditLog::record('login.failed', $user->client_id, ['user' => $user->id]);
            }
            throw ValidationException::withMessages(['email' => __('portal.login_failed')]);
        }

        Auth::guard('client')->login($user);
        $request->session()->regenerate();
        $request->session()->put('portal_epoch', (int) $user->session_epoch);
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('login', $user->client_id, ['user' => $user->id]);

        return redirect()->intended(route('client.dashboard'));
    }

    public function logout(Request $request)
    {
        $user = auth('client')->user();
        if ($user) {
            AuditLog::record('logout', $user->client_id, ['user' => $user->id]);
        }
        Auth::guard('client')->logout();
        $request->session()->forget('portal_locale');
        $request->session()->regenerateToken();

        return redirect()->route('client.login');
    }

    public function locale(Request $request, string $locale)
    {
        $request->session()->put('portal_locale', $locale);
        if ($user = auth('client')->user()) {
            $user->forceFill(['locale' => $locale])->save();
        }
        $back = url()->previous();

        return redirect(str_starts_with($back, url('/client')) ? $back : route('client.dashboard'));
    }
}
