<?php

namespace Database\Factories;

use App\Models\DocumentRequest;
use App\Models\PortalLink;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PortalLink>
 */
class PortalLinkFactory extends Factory
{
    public function definition(): array
    {
        $token = Str::random(64);

        return [
            'request_id' => DocumentRequest::factory(),
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => $token,
            'expires_at' => now()->addDays(30),
            'revoked_at' => null,
            'last_accessed_at' => null,
        ];
    }
}
