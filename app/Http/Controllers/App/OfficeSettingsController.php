<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\OfficeSettingsRequest;
use App\Models\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OfficeSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var Office $office */
        $office = $request->user()->office;

        return view('app.settings.office', [
            'office' => $office,
            'timezones' => $this->timezoneOptions($office->timezone),
            'isOwner' => $request->user()->isOwner(),
            'brandColor' => $office->brand_color ?: '#0f766e',
        ]);
    }

    public function update(OfficeSettingsRequest $request): RedirectResponse
    {
        /** @var Office $office */
        $office = $request->user()->office;

        if ($office->isReadOnly()) {
            return redirect()
                ->route('app.settings.office')
                ->with('error', __('app.billing.read_only_action'));
        }

        $data = $request->validated();

        $diskName = config('portal.disk', 'local');
        $disk = Storage::disk($diskName);

        $office->fill([
            'name' => $data['name'],
            'country' => $data['country'],
            'default_locale' => $data['default_locale'],
            'timezone' => $data['timezone'],
            'brand_color' => $data['brand_color'] ?? null,
        ]);

        if ($request->boolean('remove_logo') && $office->logo_path) {
            $disk->delete($office->logo_path);
            $office->logo_path = null;
        }

        if ($request->hasFile('logo')) {
            if ($office->logo_path) {
                $disk->delete($office->logo_path);
            }

            $file = $request->file('logo');
            $extension = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'png');
            $path = $file->storeAs(
                "offices/{$office->id}/branding",
                'logo-'.Str::uuid().'.'.$extension,
                ['disk' => $diskName],
            );

            if ($path !== false) {
                $office->logo_path = $path;
            }
        }

        $office->save();

        return redirect()
            ->route('app.settings.office')
            ->with('success', __('app.settings.office_updated'));
    }

    /**
     * @return array<string, string>
     */
    private function timezoneOptions(?string $current): array
    {
        $zones = [
            'Asia/Riyadh',
            'Africa/Cairo',
            'Asia/Dubai',
            'Asia/Kuwait',
            'Asia/Qatar',
            'Asia/Bahrain',
            'Asia/Muscat',
            'Asia/Amman',
            'Asia/Beirut',
            'Asia/Baghdad',
            'UTC',
            'Europe/London',
            'Europe/Paris',
            'America/New_York',
            'America/Toronto',
        ];

        if ($current && ! in_array($current, $zones, true)) {
            array_unshift($zones, $current);
        }

        return array_combine($zones, $zones);
    }
}
