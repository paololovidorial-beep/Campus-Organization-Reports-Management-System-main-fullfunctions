<?php

namespace App\Services;

use App\Mail\AccountInvitationMail;
use App\Models\InvitationToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class AccountInvitationService
{
    public function issue(User $user, User $actor, ?string $assignmentLabel = null): InvitationToken
    {
        $token = bin2hex(random_bytes(32));

        $invitation = DB::transaction(function () use ($user, $actor, $token): InvitationToken {
            InvitationToken::query()->where('user_id', $user->id)->whereNull('accepted_at')->delete();

            $invitation = $user->invitations()->create([
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(72),
                'created_by' => $actor->id,
                'resent_at' => now(),
            ]);

            $user->touch();

            activity('admin_users')
                ->performedOn($user)
                ->causedBy($actor)
                ->withProperties(['invitation_id' => $invitation->id])
                ->log('account.invitation_sent');

            return $invitation;
        });

        $url = URL::temporarySignedRoute('account.invitation.activate', now()->addHours(72), ['token' => $token]);

        try {
            Mail::to($user->email)->send(new AccountInvitationMail($user, $url, 72, $assignmentLabel));
        } catch (\Throwable $exception) {
            Log::error('OrgTrack account invitation email failed.', [
                'user_id' => $user->id,
                'invitation_id' => $invitation->id,
                'exception_class' => get_class($exception),
            ]);
            throw new \RuntimeException('The account was saved, but the invitation email could not be delivered.');
        }

        return $invitation;
    }

    public function findUsable(string $token): ?InvitationToken
    {
        return InvitationToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->with('user')
            ->first();
    }
}
