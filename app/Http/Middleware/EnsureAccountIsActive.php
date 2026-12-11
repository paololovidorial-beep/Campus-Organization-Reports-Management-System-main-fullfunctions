<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            $user->refresh();
        }

        $explicitlyBlocked = in_array($user?->account_status, ['pending_invitation', 'inactive', 'suspended'], true)
            || $user?->officer_status === 'archived'
            || $user?->archived_at !== null;

        if (! $explicitlyBlocked && ! $user?->isTermEnded() && $user?->isAccountActive()) {
            if ($user?->isSecretary() && $user->organization_id && $user->organization?->is_active === false) {
                activity('auth')
                    ->performedOn($user)
                    ->withProperties(['organization_id' => $user->organization_id])
                    ->log('login blocked: organization inactive');

                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'email' => 'This organization account is inactive. Contact the OSDW office for assistance.',
                ]);
            }

            return $next($request);
        }

        $message = match ($user?->account_status) {
            'pending_invitation' => 'This account is awaiting invitation activation. Contact the OSDW office.',
            'suspended' => 'This account is suspended. Please contact the OSDW office.',
            'inactive' => ($user?->officer_status === 'archived' || $user?->archived_at !== null)
                ? User::TERM_ENDED_MESSAGE
                : 'This account is inactive. Please contact the OSDW office.',
            default => ($user?->officer_status === 'archived' || $user?->archived_at !== null)
                ? User::TERM_ENDED_MESSAGE
                : ($user?->isTermEnded() ? User::TERM_ENDED_MESSAGE : 'This account is inactive. Please contact the OSDW office.'),
        };

        activity('auth')
            ->performedOn($user)
            ->withProperties(['user_id' => $user->id])
            ->log('account access blocked: inactive, suspended, pending, or term ended');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}