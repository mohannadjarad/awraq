<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['office_id', 'name', 'email', 'phone', 'company', 'notes', 'locale'])]
class Client extends Model
{
    use BelongsToOffice;

    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    public function requests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class);
    }

    /**
     * Normalize the phone number into international digits for wa.me links.
     */
    public function whatsappNumber(): ?string
    {
        if (blank($this->phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $this->phone);

        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        $code = match ($this->office?->country) {
            'sa' => '966',
            'eg' => '20',
            default => null,
        };

        if ($code === null) {
            return $digits;
        }

        if (str_starts_with($digits, $code)) {
            return $digits;
        }

        if (str_starts_with($digits, '0')) {
            return $code.substr($digits, 1);
        }

        return strlen($digits) <= 10 ? $code.$digits : $digits;
    }
}
