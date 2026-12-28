<?php

namespace App\Actions\Portal;

use App\Models\DocumentRequest;
use App\Models\PortalLink;
use Illuminate\Support\Str;

class GeneratePortalLink
{
    /**
     * Create a fresh portal link and revoke any previous active links.
     */
    public function handle(DocumentRequest $request): PortalLink
    {
        $request->portalLinks()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $token = Str::random(64);
        $ttl = (int) config('portal.token_ttl_days', 30);
        $base = $request->due_date && $request->due_date->isFuture() ? $request->due_date->copy() : now();

        return $request->portalLinks()->create([
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => $token,
            'expires_at' => $base->copy()->addDays($ttl),
        ]);
    }
}
