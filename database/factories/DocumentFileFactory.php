<?php

namespace Database\Factories;

use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\RequestItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DocumentFile>
 */
class DocumentFileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'office_id' => function (array $attributes) {
                return DocumentRequest::withoutGlobalScopes()->find($attributes['request_id'])?->office_id
                    ?? Office::factory()->create()->id;
            },
            'request_id' => DocumentRequest::factory(),
            'request_item_id' => function (array $attributes) {
                return RequestItem::factory()->create(['request_id' => $attributes['request_id']])->id;
            },
            'original_name' => 'document.pdf',
            'path' => 'offices/test/requests/test/'.Str::uuid().'.pdf',
            'disk' => 'local',
            'mime' => 'application/pdf',
            'size' => 1024,
            'checksum' => null,
            'scan_status' => 'clean',
            'uploaded_at' => now(),
        ];
    }
}
