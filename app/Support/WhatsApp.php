<?php

namespace App\Support;

use App\Models\Client;
use App\Models\DocumentRequest;

class WhatsApp
{
    /**
     * Build a wa.me click-to-chat link with a pre-filled reminder message.
     */
    public static function reminderUrl(Client $client, DocumentRequest $request, string $portalUrl, ?string $locale = null): ?string
    {
        $number = $client->whatsappNumber();

        if (! $number) {
            return null;
        }

        $locale ??= $request->locale ?: 'ar';
        $locale = in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';

        $message = __('app.whatsapp.message', [
            'client' => $client->name,
            'office' => $request->office?->name ?? config('app.name'),
            'url' => $portalUrl,
        ], $locale);

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }
}
