<?php

namespace App\Http\Controllers;

use App\Models\InvitationToken;
use App\Rules\PasswordRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AccountInvitationController extends Controller
{
    public function create(Request $request, string $token): View
    {
        $hash = hash('sha256', $token);
        $invitation = InvitationToken::query()->where('token_hash', $hash)->with('user')->firstOrFail();

        abort_unless($invitation->isUsable(), 410, 'This invitation has expired or has already been used.');

        return view('auth.activate-account', [
            'token' => $token,
            'user' => $invitation->user,
        ]);
    }

    public function store(Request $request, string $token)
    {
        $key = 'account-invitation:'.hash('sha256', $request->ip().'|'.$token);
        if (RateLimiter::tooManyAttempts($key, 10)) {
            abort(429, 'Too many activation attempts. Please try again later.');
        }
        RateLimiter::hit($key, 60);

        $validated = $request->validate([
            'password' => ['required', 'string', PasswordRules::strong(), 'confirmed'],
        ]);

        $invitation = InvitationToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->with('user')
            ->firstOrFail();

        abort_unless($invitation->isUsable(), 410, 'This invitation has expired or has already been used.');

        DB::transaction(function () use ($invitation, $validated): void {
            $invitation = InvitationToken::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            abort_unless($invitation->isUsable(), 410, 'This invitation has expired or has already been used.');

            $invitation->user->forceFill([
                'password' => Hash::make($validated['password']),
                'account_status' => 'active',
                'email_verified_at' => now(),
                'officer_status' => 'active',
                'archived_at' => null,
            ])->save();

            $invitation->update(['accepted_at' => now()]);

            activity('admin_users')
                ->performedOn($invitation->user)
                ->withProperties(['user_id' => $invitation->user_id])
                ->log('account.activated');
        });

        return redirect()->route('login')->with('status', 'Your account is active. You can now sign in.');
    }
}
