<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Database\Factories\DocumentFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'office_id', 'request_id', 'request_item_id', 'original_name', 'path',
    'disk', 'mime', 'size', 'checksum', 'scan_status', 'uploaded_at',
])]
class DocumentFile extends Model
{
    use BelongsToOffice;

    /** @use HasFactory<DocumentFileFactory> */
    use HasFactory;

    protected $table = 'uploaded_files';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class, 'request_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(RequestItem::class, 'request_item_id');
    }

    public function isPreviewable(): bool
    {
        $mime = strtolower((string) $this->mime);
        $extension = strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION));

        return $mime === 'application/pdf'
            || str_starts_with($mime, 'image/')
            || in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    public function humanSize(): string
    {
        $bytes = $this->size;

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0).' KB';
        }

        return $bytes.' B';
    }
}
