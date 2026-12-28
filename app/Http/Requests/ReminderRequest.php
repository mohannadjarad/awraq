<?php

namespace App\Http\Requests;

use App\Models\DocumentRequest;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Throwable;

class ReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $documentRequest = $this->route('request');

        return $documentRequest instanceof DocumentRequest
            && ($this->user()?->can('manage', $documentRequest) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $parsed = $this->parseScheduledAt((string) $value);

                if (! $parsed) {
                    $fail(__('app.requests.reminder_invalid_date'));

                    return;
                }

                if ($parsed->lessThanOrEqualTo(now())) {
                    $fail(__('app.requests.reminder_must_be_future'));
                }
            }],
        ];
    }

    /**
     * The submitted date/time (entered in the office timezone) converted to UTC.
     */
    public function scheduledAtUtc(): CarbonInterface
    {
        return $this->parseScheduledAt((string) $this->validated('scheduled_at'))->utc();
    }

    private function parseScheduledAt(string $value): ?Carbon
    {
        $timezone = $this->user()?->office?->timezone ?: config('app.timezone', 'UTC');

        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value, $timezone);
            } catch (Throwable) {
                continue;
            }

            if ($date !== false && $date->format($format) === $value) {
                return $date;
            }
        }

        return null;
    }
}
