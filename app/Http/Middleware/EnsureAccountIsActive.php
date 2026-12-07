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

        if (! $user?->isTermEnded()) {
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

        activity('auth')
            ->performedOn($user)
            ->withProperties(['user_id' => $user->id])
            ->log('login blocked: term ended');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => User::TERM_ENDED_MESSAGE,
        ]);
    }
}