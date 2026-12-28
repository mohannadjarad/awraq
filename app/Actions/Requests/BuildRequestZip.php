<?php

namespace App\Actions\Requests;

use App\Models\DocumentRequest;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BuildRequestZip
{
    /**
     * Build a ZIP archive of all files of a request (organised by item folder).
     * Returns the absolute path to the temporary ZIP file.
     */
    public function handle(DocumentRequest $request): string
    {
        $request->loadMissing(['items', 'files']);

        $zipPath = tempnam(sys_get_temp_dir(), 'awraq_zip_');

        if ($zipPath === false) {
            throw new \RuntimeException('Unable to create temporary file for ZIP archive.');
        }

        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to open ZIP archive.');
        }

        $disk = Storage::disk(config('portal.disk', 'local'));
        $items = $request->items->keyBy('id');
        $used = [];

        foreach ($request->files as $file) {
            if (! $disk->exists($file->path)) {
                continue;
            }

            $item = $items->get($file->request_item_id);
            $folder = sprintf('%02d', ($item?->sort_order ?? 0) + 1).' - '.$this->sanitize($item?->title ?? 'files');
            $name = $this->sanitize($file->original_name) ?: 'file-'.$file->id;
            $candidate = $folder.'/'.$name;

            if (isset($used[$candidate])) {
                $info = pathinfo($name);
                $base = $info['filename'] ?? 'file';
                $ext = isset($info['extension']) ? '.'.$info['extension'] : '';
                $counter = 2;

                while (isset($used[$candidate])) {
                    $candidate = $folder.'/'.$base.' ('.$counter.')'.$ext;
                    $counter++;
                }
            }

            $used[$candidate] = true;
            $zip->addFromString($candidate, (string) $disk->get($file->path));
        }

        $zip->close();

        return $zipPath;
    }

    private function sanitize(string $value): string
    {
        $value = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '_', $value) ?? '';
        $value = trim($value, " .\t\n\r\0\x0B");

        return mb_substr($value, 0, 80);
    }
}
