<?php

namespace App\Models;

use App\Mail\ConfirmIdentityMail;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use App\Models\OrganizationWorkflow;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, MustVerifyEmailTrait;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_DEAN = 'dean';
    public const ROLE_ADVISER = 'organization_adviser';
    public const ROLE_SECRETARY = 'organization_secretary';

    public const ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_DEAN,
        self::ROLE_ADVISER,
        self::ROLE_SECRETARY,
    ];

    public const ROLE_LABELS = [
        self::ROLE_ADMIN => 'OSDW Head (Admin)',
        self::ROLE_DEAN => 'Dean',
        self::ROLE_ADVISER => 'Organization Adviser',
        self::ROLE_SECRETARY => 'Organization Secretary',
    ];

    public const TERM_ENDED_MESSAGE = "This account is no longer active because its term of service has ended. If you are the outgoing officer, your organization's newly appointed Secretary should have received updated login credentials from OSDW. For assistance or inquiries, please contact us at osdwcsuaparri@gmail.com or send us a message through the CSUAparri-OSDW Facebook page.";

    // Sensitive fields such as role, organization_id, officer_status, archived_at,
    // and archived_reason must only ever be set via explicit, authorized controller
    // logic (for example OfficerController archive/restore/onboarding or admin-only
    // flows). They should never be mass-assigned from general user-submitted forms.
    protected $fillable = [
        'name', 'email', 'contact_number', 'password',
        'profile_photo_path', 'theme_color',
        'term', 'school_year', 'sc_president',
        'position', 'org_name', 'org_type', 'college',
        'username', 'student_number', 'organization_id',
        'officer_status', 'archived_at', 'archived_reason',
    ];

    protected $guarded = [
        'role', 'account_status',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $appends = ['avatar_url'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'terms_accepted_at' => 'datetime',
        'last_login_at' => 'datetime',
        'archived_at'       => 'datetime',
    ];

    public function getAvatarUrlAttribute(): ?string
    {
        $photoPath = $this->profile_photo_path;
        $organizationLogo = $this->organization?->logo_path;

        foreach ([$photoPath, $organizationLogo] as $imagePath) {
            if (empty($imagePath)) {
                continue;
            }

            $path = str_replace('\\', '/', $imagePath);
            if (Storage::disk('public')->exists($path)) {
                $baseUrl = app()->runningInConsole() ? '' : request()->getBaseUrl();

                return $baseUrl . '/storage/' . ltrim($path, '/');
            }
        }

        return asset('images/osdw.logo.jpg');
    }

    public function gpoas()
    {
        return $this->hasMany(Gpoa::class);
    }

    public function gpoaSubmissionStatus(): array
    {
        if ($this->isAdmin()) {
            return ['allowed' => true, 'blockingGpoa' => null, 'unfinishedCount' => 0];
        }

        $gpoas = $this->gpoas()
            ->with(['activities' => fn ($query) => $query->withMonitoringData()])
            ->orderBy('created_at')
            ->get();

        foreach ($gpoas as $gpoa) {
            $unfinishedCount = $gpoa->activities
                ->filter(fn ($activity) => ! in_array($activity->monitoringStatus()['status'], ['Completed', 'Archived'], true))
                ->count();

            if ($unfinishedCount > 0) {
                return ['allowed' => false, 'blockingGpoa' => $gpoa, 'unfinishedCount' => $unfinishedCount];
            }
        }

        return ['allowed' => true, 'blockingGpoa' => null, 'unfinishedCount' => 0];
    }

    public function activityRequests()
    {
        return $this->hasMany(ActivityRequest::class);
    }

    public function organizationWorkflows()
    {
        return $this->hasMany(OrganizationWorkflow::class);
    }

    public function organizationAssignments()
    {
        return $this->hasMany(OrganizationAssignment::class);
    }

    public function collegeDeanAssignments()
    {
        return $this->hasMany(CollegeDeanAssignment::class);
    }

    public function notifications()
    {
        return $this->hasMany(UserNotification::class);
    }

    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->whereNull('read_at')->count();
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isDean(): bool
    {
        return $this->role === self::ROLE_DEAN;
    }

    public function isAdviser(): bool
    {
        return $this->role === self::ROLE_ADVISER;
    }

    public function isSecretary(): bool
    {
        return $this->role === self::ROLE_SECRETARY;
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? 'Unassigned';
    }

    public function setRoleAttribute(?string $value): void
    {
        $this->attributes['role'] = $value === 'user' ? self::ROLE_SECRETARY : $value;
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->isAdmin() || $this->email_verified_at !== null;
    }

    public function sendEmailVerificationNotification(): bool
    {
        if ($this->isAdmin() || $this->hasVerifiedEmail()) {
            return false;
        }

        $key = 'identity-verification-resend:'.$this->getKey();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return false;
        }
        RateLimiter::hit($key, 3600);

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $this->getKey(), 'hash' => sha1($this->getEmailForVerification())],
        );
        try {
            $mailer = Mail::to($this->getEmailForVerification());
            $message = new ConfirmIdentityMail($this->name, $verificationUrl);

            if (config('queue.default') === 'sync') {
                $mailer->send($message);
            } else {
                $mailer->queue($message);
            }
        } catch (\Throwable $exception) {
            Log::error('Failed to dispatch identity verification email.', [
                'user_id' => $this->getKey(),
                'exception' => $exception,
            ]);

            return false;
        }

        return true;
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (! filled($user->role)) {
                $user->role = self::ROLE_SECRETARY;
            }
        });

        static::saving(function (User $user): void {
            if ($user->isAdmin() && $user->email_verified_at === null) {
                $user->email_verified_at = now();
            }

            if ($user->officer_status === 'archived' || $user->archived_at !== null) {
                $user->account_status = 'inactive';
            } elseif ($user->account_status === null) {
                $user->account_status = 'active';
            }

            if ($user->officer_status === null && $user->account_status === 'active') {
                $user->officer_status = 'active';
            }
        });
    }

    public function isTermEnded(): bool
    {
        if ($this->isAdmin()) {
            return false;
        }

        if ($this->officer_status === 'archived' || $this->archived_at !== null) {
            return true;
        }

        if (! filled($this->term) || ! filled($this->school_year)) {
            return false;
        }

        $currentPeriod = $this->currentPeriod();
        if (! $currentPeriod) {
            return false;
        }

        return $this->periodKey($this->term, $this->school_year)
            < $this->periodKey($currentPeriod[0], $currentPeriod[1]);
    }

    public function currentPeriod(): ?array
    {
        if ($this->organization && filled($this->organization->term) && filled($this->organization->school_year)) {
            return [$this->organization->term, $this->organization->school_year];
        }

        return $this->currentPeriodWithoutOrganization();
    }

    private function currentPeriodWithoutOrganization(): ?array
    {
        $workflow = OrganizationWorkflow::query()->latest()->first(['term', 'school_year']);
        if ($workflow && filled($workflow->term) && filled($workflow->school_year)) {
            return [$workflow->term, $workflow->school_year];
        }

        $month = now()->month;
        $schoolYearStart = $month >= 8 ? now()->year : now()->year - 1;
        $term = match (true) {
            $month >= 8 => '1st Term',
            $month <= 5 => '2nd Term',
            default => 'Summer',
        };

        return [$term, $schoolYearStart.'-'.($schoolYearStart + 1)];
    }

    private function periodKey(string $term, string $schoolYear): int
    {
        preg_match('/(\d{4})/', $schoolYear, $yearMatch);
        $year = (int) ($yearMatch[1] ?? 0);
        $normalizedTerm = strtolower($term);
        $termRank = match (true) {
            str_contains($normalizedTerm, '1st'), str_contains($normalizedTerm, 'first') => 1,
            str_contains($normalizedTerm, '2nd'), str_contains($normalizedTerm, 'second') => 2,
            str_contains($normalizedTerm, '3rd'), str_contains($normalizedTerm, 'third') => 3,
            str_contains($normalizedTerm, '4th'), str_contains($normalizedTerm, 'fourth') => 4,
            str_contains($normalizedTerm, 'summer') => 5,
            default => 0,
        };

        return ($year * 10) + $termRank;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function scopeActive($query)
    {
        return $query->where('officer_status', 'active');
    }

    public function scopeArchived($query)
    {
        return $query->where('officer_status', 'archived');
    }

    public function invitations()
    {
        return $this->hasMany(InvitationToken::class);
    }

    public function currentInvitation()
    {
        return $this->hasOne(InvitationToken::class)->latestOfMany();
    }

    public function accountStatusLabel(): string
    {
        return match ($this->account_status) {
            'pending_invitation' => 'Pending Invitation',
            'inactive' => 'Inactive',
            'suspended' => 'Suspended',
            default => 'Active',
        };
    }

    public function isAccountActive(): bool
    {
        $status = $this->account_status;
        $isKnownInactive = in_array($status, ['pending_invitation', 'inactive', 'suspended'], true);

        return ! $isKnownInactive
            && $this->archived_at === null
            && $this->officer_status !== 'archived';
    }
}
