<?php

namespace App\Actions\Templates;

use App\Models\Office;
use App\Models\Template;
use Illuminate\Support\Facades\DB;

class DuplicateTemplate
{
    /**
     * Copy a template (system or office-owned) and all of its items into a new
     * office-owned template that the office can edit freely.
     */
    public function handle(Template $source, Office $office): Template
    {
        return DB::transaction(function () use ($source, $office) {
            $copy = Template::create([
                'office_id' => $office->id,
                'market' => $source->market,
                'category' => $source->category,
                'is_system' => false,
                'name_ar' => $source->name_ar.__('app.templates.copy_suffix', locale: 'ar'),
                'name_en' => $source->name_en
                    ? $source->name_en.__('app.templates.copy_suffix', locale: 'en')
                    : null,
                'description_ar' => $source->description_ar,
                'description_en' => $source->description_en,
            ]);

            foreach ($source->items()->get() as $item) {
                $copy->items()->create([
                    'title_ar' => $item->title_ar,
                    'title_en' => $item->title_en,
                    'description_ar' => $item->description_ar,
                    'description_en' => $item->description_en,
                    'type' => $item->type,
                    'required' => $item->required,
                    'options' => $item->options,
                    'accepted_types' => $item->accepted_types,
                    'max_files' => $item->max_files,
                    'sort_order' => $item->sort_order,
                ]);
            }

            return $copy->loadCount('items');
        });
    }
}
