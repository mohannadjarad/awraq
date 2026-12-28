<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use Database\Factories\OfficeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'name', 'slug', 'country', 'default_locale', 'timezone', 'logo_path',
    'brand_color', 'trial_ends_at', 'plan', 'plan_ends_at', 'settings',
])]
class Office extends Model
{
    /** @use HasFactory<OfficeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'plan_ends_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Office $office) {
            if (empty($office->slug)) {
                $base = Str::slug((string) $office->name) ?: 'office';
                $office->slug = $base.'-'.Str::lower(Str::random(6));
            }

            $office->country ??= 'sa';
            $office->default_locale ??= 'ar';
            $office->timezone ??= self::timezoneForCountry($office->country);
            $office->trial_ends_at ??= now()->addDays((int) config('plans.trial_days', 14));
        });
    }

    public static function timezoneForCountry(?string $country): string
    {
        return match ($country) {
            'sa' => 'Asia/Riyadh',
            'eg' => 'Africa/Cairo',
            default => 'UTC',
        };
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function templates(): HasMany
    {
        return $this->hasMany(Template::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class, 'office_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(DocumentFile::class, 'office_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function owner(): ?User
    {
        return $this->users()->where('role', UserRole::Owner->value)->first()
            ?? $this->users()->first();
    }

    /**
     * The paid plan key when it is known and its period has not ended
     * (a null plan_ends_at means the plan has no fixed end date).
     */
    public function activePaidPlanKey(): ?string
    {
        if (! $this->plan || ! is_array(config("plans.plans.{$this->plan}"))) {
            return null;
        }

        if ($this->plan_ends_at !== null && ! $this->plan_ends_at->isFuture()) {
            return null;
        }

        return $this->plan;
    }

    public function isOnPlan(): bool
    {
        return $this->activePaidPlanKey() !== null;
    }

    /**
     * Whether the office had a paid plan whose period has ended.
     */
    public function hasExpiredPlan(): bool
    {
        return $this->plan !== null && $this->activePaidPlanKey() === null;
    }

    /**
     * Trials only apply while no paid plan has been activated.
     */
    public function isOnTrial(): bool
    {
        return $this->plan === null
            && $this->trial_ends_at !== null
            && $this->trial_ends_at->isFuture();
    }

    /**
     * The plan key currently in effect: an active paid plan wins, then a
     * running trial (which uses the trial plan), otherwise none (read-only).
     */
    public function currentPlanKey(): ?string
    {
        if ($this->plan !== null) {
            return $this->activePaidPlanKey();
        }

        if ($this->isOnTrial()) {
            return config('plans.trial_plan', 'pro');
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function planConfig(): ?array
    {
        $key = $this->currentPlanKey();

        return $key ? config("plans.plans.{$key}") : null;
    }

    public function planName(): string
    {
        $config = $this->planConfig();

        if (! $config) {
            return __('app.plans.none');
        }

        return app()->getLocale() === 'ar' ? $config['name_ar'] : $config['name_en'];
    }

    public function isReadOnly(): bool
    {
        return $this->currentPlanKey() === null;
    }

    /**
     * @return array{users: int, active_requests: int, storage_mb: int}
     */
    public function limits(): array
    {
        return $this->planConfig()['limits'] ?? ['users' => 0, 'active_requests' => 0, 'storage_mb' => 0];
    }

    public function activeRequestsCount(): int
    {
        return $this->requests()
            ->withoutGlobalScope('office')
            ->where('status', RequestStatus::Active->value)
            ->count();
    }

    public function storageUsedBytes(): int
    {
        return (int) $this->files()->withoutGlobalScope('office')->sum('size');
    }

    public function canCreateRequest(): bool
    {
        return ! $this->isReadOnly()
            && $this->activeRequestsCount() < $this->limits()['active_requests'];
    }

    public function trialDaysLeft(): int
    {
        if (! $this->trial_ends_at || ! $this->isOnTrial()) {
            return 0;
        }

        return max(0, (int) ceil(now()->floatDiffInDays($this->trial_ends_at)));
    }

    public function currency(): string
    {
        return match ($this->country) {
            'sa' => 'SAR',
            'eg' => 'EGP',
            default => 'USD',
        };
    }

    public function logoUrl(): ?string
    {
        if (blank($this->logo_path)) {
            return null;
        }

        return route('branding.logo', [
            'office' => $this->slug,
            'v' => $this->updated_at?->timestamp ?? 0,
        ]);
    }

    public function priceFor(string $planKey): int
    {
        $plan = config("plans.plans.{$planKey}");

        if (! $plan) {
            return 0;
        }

        return match ($this->country) {
            'sa' => $plan['price_sar'],
            'eg' => $plan['price_egp'],
            default => $plan['price_usd'],
        };
    }
}
