<?php

namespace App\Models;

use Database\Factories\PortalLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Route;

#[Fillable(['request_id', 'token_hash', 'token_encrypted', 'expires_at', 'revoked_at', 'last_accessed_at'])]
#[Hidden(['token_encrypted'])]
class PortalLink extends Model
{
    /** @use HasFactory<PortalLinkFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class, 'request_id');
    }

    public static function findByToken(string $token): ?self
    {
        return static::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * Resolve the request for a portal visitor. The portal has no logged-in
     * office member, so tenant scopes are bypassed explicitly and the tenant
     * is derived only from the link's request chain.
     */
    public function resolveRequest(): ?DocumentRequest
    {
        return DocumentRequest::withoutGlobalScope('office')
            ->with([
                'office',
                'client' => fn ($query) => $query->withoutGlobalScope('office'),
                'items.files' => fn ($query) => $query->withoutGlobalScope('office'),
            ])
            ->find($this->request_id);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function plainToken(): string
    {
        return (string) $this->token_encrypted;
    }

    public function url(?string $locale = null): string
    {
        // The public portal route is registered in the portal milestone; fall
        // back to the same /p/{token} shape so links can be shared before then.
        $url = Route::has('portal.show')
            ? route('portal.show', ['token' => $this->plainToken()])
            : rtrim(url('/'), '/').'/p/'.$this->plainToken();

        if ($locale) {
            $url .= (str_contains($url, '?') ? '&' : '?').'lang='.$locale;
        }

        return $url;
    }
}
