<?php

namespace App\Support;

use App\Models\Office;

/**
 * Single entry point for reading and enforcing the plan limits defined in
 * config/plans.php (active requests, team users, storage).
 */
class PlanLimits
{
    public const ACTIVE_REQUESTS = 'active_requests';

    public const USERS = 'users';

    public const STORAGE_MB = 'storage_mb';

    public function limit(Office $office, string $key): int
    {
        return (int) ($office->limits()[$key] ?? 0);
    }

    public function used(Office $office, string $key): int
    {
        return match ($key) {
            self::ACTIVE_REQUESTS => $office->activeRequestsCount(),
            self::USERS => $office->users()->count(),
            self::STORAGE_MB => (int) ceil($office->storageUsedBytes() / 1048576),
            default => 0,
        };
    }

    public function remaining(Office $office, string $key): int
    {
        return max(0, $this->limit($office, $key) - $this->used($office, $key));
    }

    public function reached(Office $office, string $key): bool
    {
        return $this->used($office, $key) >= $this->limit($office, $key);
    }

    /**
     * Share of the plan limit that is in use (0–100), for usage meters.
     */
    public function percent(Office $office, string $key): int
    {
        $limit = $this->limit($office, $key);

        if ($limit <= 0) {
            return 0;
        }

        return min(100, (int) round($this->used($office, $key) / $limit * 100));
    }

    /**
     * Whether the office may store an additional file of the given size.
     */
    public function withinStorage(Office $office, int $additionalBytes): bool
    {
        $limitBytes = $this->limit($office, self::STORAGE_MB) * 1048576;

        return $office->storageUsedBytes() + $additionalBytes <= $limitBytes;
    }

    /**
     * Whether the office may add one more active request right now.
     */
    public function canActivateRequest(Office $office): bool
    {
        return ! $office->isReadOnly() && ! $this->reached($office, self::ACTIVE_REQUESTS);
    }

    /**
     * Whether the office may add one more team user right now.
     */
    public function canAddUser(Office $office): bool
    {
        return ! $office->isReadOnly() && ! $this->reached($office, self::USERS);
    }

    /**
     * Whether the office may still change data (trial has not ended).
     */
    public function canWrite(Office $office): bool
    {
        return ! $office->isReadOnly();
    }
}
