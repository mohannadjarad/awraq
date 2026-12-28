<?php

namespace Tests\Feature;

use App\Actions\Requests\CreateRequest;
use App\Actions\Templates\DuplicateTemplate;
use App\Enums\ItemType;
use App\Enums\Market;
use App\Models\Client;
use App\Models\Office;
use App\Models\Template;
use App\Models\TemplateItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_items_are_snapshotted_from_the_template_in_the_request_locale(): void
    {
        $office = Office::factory()->create(['default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);
        $client = Client::factory()->create(['office_id' => $office->id, 'locale' => 'ar']);

        $template = Template::factory()->ownedBy($office->id, 'sa')->create();

        $file = TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'فواتير المبيعات',
            'title_en' => 'Sales invoices',
            'description_ar' => 'جميع الفواتير',
            'description_en' => 'All invoices',
            'type' => ItemType::File,
            'required' => true,
            'accepted_types' => ['pdf', 'xlsx'],
            'max_files' => 4,
            'sort_order' => 0,
        ]);
        $select = TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'نوع الإقرار',
            'title_en' => 'Return type',
            'description_ar' => null,
            'description_en' => null,
            'type' => ItemType::Select,
            'required' => false,
            'options' => ['Monthly', 'Quarterly'],
            'max_files' => 1,
            'sort_order' => 1,
        ]);
        $fallback = TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'ملاحظات إضافية',
            'title_en' => null,
            'description_ar' => 'أي ملاحظات',
            'description_en' => null,
            'type' => ItemType::Textarea,
            'required' => false,
            'sort_order' => 2,
        ]);

        $action = app(CreateRequest::class);

        $arabicRequest = $action->handle($office, $client, ['title' => 'طلب عربي', 'locale' => 'ar'], $template, $owner);
        $englishRequest = $action->handle($office, $client, ['title' => 'English request', 'locale' => 'en'], $template, $owner);

        $arabicItems = $arabicRequest->items()->get();
        $englishItems = $englishRequest->items()->get();

        $this->assertCount(3, $arabicItems);
        $this->assertCount(3, $englishItems);

        // Arabic request uses the Arabic fields.
        $this->assertSame('فواتير المبيعات', $arabicItems[0]->title);
        $this->assertSame('جميع الفواتير', $arabicItems[0]->description);
        $this->assertSame('نوع الإقرار', $arabicItems[1]->title);
        $this->assertSame('ملاحظات إضافية', $arabicItems[2]->title);
        $this->assertSame('أي ملاحظات', $arabicItems[2]->description);

        // English request uses the English fields and falls back to Arabic when missing.
        $this->assertSame('Sales invoices', $englishItems[0]->title);
        $this->assertSame('All invoices', $englishItems[0]->description);
        $this->assertSame('Return type', $englishItems[1]->title);
        $this->assertSame('ملاحظات إضافية', $englishItems[2]->title);
        $this->assertSame('أي ملاحظات', $englishItems[2]->description);

        // Every other field is copied as-is.
        $this->assertSame($file->id, $arabicItems[0]->source_template_item_id);
        $this->assertSame(ItemType::File, $arabicItems[0]->type);
        $this->assertTrue($arabicItems[0]->required);
        $this->assertSame(['pdf', 'xlsx'], $arabicItems[0]->accepted_types);
        $this->assertSame(4, $arabicItems[0]->max_files);
        $this->assertSame(0, $arabicItems[0]->sort_order);

        $this->assertSame($select->id, $arabicItems[1]->source_template_item_id);
        $this->assertSame(ItemType::Select, $arabicItems[1]->type);
        $this->assertFalse($arabicItems[1]->required);
        $this->assertSame(['Monthly', 'Quarterly'], $arabicItems[1]->options);
        $this->assertSame(1, $arabicItems[1]->sort_order);

        $this->assertSame($fallback->id, $arabicItems[2]->source_template_item_id);
        $this->assertSame(ItemType::Textarea, $arabicItems[2]->type);
        $this->assertSame(2, $arabicItems[2]->sort_order);
    }

    public function test_editing_a_template_afterwards_does_not_change_existing_requests(): void
    {
        $office = Office::factory()->create(['default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $template = Template::factory()->ownedBy($office->id, 'sa')->create(['name_ar' => 'القالب الأصلي']);

        $fileItem = TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'فواتير المبيعات',
            'title_en' => 'Sales invoices',
            'description_ar' => 'الوصف الأصلي',
            'type' => ItemType::File,
            'required' => true,
            'accepted_types' => ['pdf'],
            'max_files' => 5,
            'sort_order' => 0,
        ]);
        $selectItem = TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'نوع الإقرار',
            'title_en' => 'Return type',
            'type' => ItemType::Select,
            'required' => false,
            'options' => ['شهري', 'ربع سنوي'],
            'max_files' => 1,
            'sort_order' => 1,
        ]);
        $textItem = TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'اسم المسؤول',
            'title_en' => 'Contact name',
            'type' => ItemType::Text,
            'required' => true,
            'max_files' => 1,
            'sort_order' => 2,
        ]);

        $documentRequest = app(CreateRequest::class)->handle(
            $office,
            $client,
            ['title' => 'إقرار الربع الرابع', 'locale' => 'ar'],
            $template,
            $owner,
        );

        $before = $documentRequest->items()->get()->map(fn ($item) => [
            'title' => $item->title,
            'description' => $item->description,
            'type' => $item->type,
            'required' => $item->required,
            'options' => $item->options,
            'accepted_types' => $item->accepted_types,
            'max_files' => $item->max_files,
            'sort_order' => $item->sort_order,
        ])->all();

        // The office now edits the template heavily.
        $template->update(['name_ar' => 'قالب معدل']);

        $fileItem->update([
            'title_ar' => 'فواتير معدلة',
            'title_en' => 'Edited invoices',
            'description_ar' => 'وصف معدل',
            'type' => ItemType::Textarea,
            'required' => false,
            'accepted_types' => null,
            'max_files' => 1,
        ]);
        $selectItem->update(['options' => ['سنوي'], 'title_ar' => 'عنوان معدل']);
        $textItem->delete();

        TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'بند جديد',
            'type' => ItemType::Date,
            'sort_order' => 1,
        ]);

        // The existing request keeps the original snapshot untouched.
        $after = $documentRequest->fresh()->items()->get();

        $this->assertCount(3, $after);
        $this->assertSame($before, $after->map(fn ($item) => [
            'title' => $item->title,
            'description' => $item->description,
            'type' => $item->type,
            'required' => $item->required,
            'options' => $item->options,
            'accepted_types' => $item->accepted_types,
            'max_files' => $item->max_files,
            'sort_order' => $item->sort_order,
        ])->all());

        $this->assertSame('فواتير المبيعات', $after[0]->title);
        $this->assertSame(ItemType::File, $after[0]->type);
        $this->assertTrue($after[0]->required);
        $this->assertSame(['pdf'], $after[0]->accepted_types);
        $this->assertSame(5, $after[0]->max_files);
        $this->assertSame(['شهري', 'ربع سنوي'], $after[1]->options);
        $this->assertSame('اسم المسؤول', $after[2]->title);

        // The deleted source item no longer resolves, but its snapshot remains.
        $this->assertNull($after[2]->source_template_item_id);

        // A new request created from the edited template picks up the new content.
        $newRequest = app(CreateRequest::class)->handle(
            $office,
            $client,
            ['title' => 'طلب جديد', 'locale' => 'ar'],
            $template->fresh(),
            $owner,
        );

        $newItems = $newRequest->items()->get();

        $this->assertCount(3, $newItems);
        $this->assertSame('فواتير معدلة', $newItems[0]->title);
        $this->assertSame(ItemType::Textarea, $newItems[0]->type);
        $this->assertSame('عنوان معدل', $newItems[1]->title);
        $this->assertSame(['سنوي'], $newItems[1]->options);
        $this->assertSame('بند جديد', $newItems[2]->title);
        $this->assertSame(ItemType::Date, $newItems[2]->type);
    }

    public function test_deleting_a_template_keeps_existing_request_items(): void
    {
        $office = Office::factory()->create(['default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $template = Template::factory()->ownedBy($office->id, 'sa')->create();
        TemplateItem::factory()->count(2)->create(['template_id' => $template->id]);

        $documentRequest = app(CreateRequest::class)->handle(
            $office,
            $client,
            ['title' => 'طلب', 'locale' => 'ar'],
            $template,
            $owner,
        );

        $this->actingAs($owner)->delete(route('app.templates.destroy', $template))
            ->assertRedirect(route('app.templates.index'));

        $this->assertDatabaseMissing('templates', ['id' => $template->id]);

        $documentRequest->refresh();

        $this->assertNull($documentRequest->template_id);
        $this->assertSame(2, $documentRequest->items()->count());
        $this->assertNull($documentRequest->items()->first()->source_template_item_id);
    }

    public function test_editing_a_duplicated_template_does_not_affect_the_source_template(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $source = Template::factory()->create(['market' => Market::Sa, 'name_ar' => 'نموذج نظامي']);
        $sourceItem = TemplateItem::factory()->create([
            'template_id' => $source->id,
            'title_ar' => 'فواتير المبيعات',
            'title_en' => 'Sales invoices',
            'type' => ItemType::File,
            'accepted_types' => ['pdf'],
            'max_files' => 3,
            'sort_order' => 0,
        ]);

        $copy = app(DuplicateTemplate::class)->handle($source, $office);
        $copyItem = $copy->items()->firstOrFail();

        $this->assertNotSame($sourceItem->id, $copyItem->id);
        $this->assertNotSame($source->id, $copy->id);

        $this->actingAs($owner)->put(
            route('app.templates.items.update', [$copy, $copyItem]),
            [
                'title_ar' => 'نسختي من الفواتير',
                'title_en' => 'My invoices',
                'type' => 'file',
                'required' => '1',
                'max_files' => '7',
                'accepted_types' => ['pdf', 'zip'],
                'options_text' => '',
            ],
        )->assertRedirect(route('app.templates.show', $copy));

        $sourceItem->refresh();
        $copyItem->refresh();

        $this->assertSame('Sales invoices', $sourceItem->title_en);
        $this->assertSame(['pdf'], $sourceItem->accepted_types);
        $this->assertSame(3, $sourceItem->max_files);

        $this->assertSame('My invoices', $copyItem->title_en);
        $this->assertSame(['pdf', 'zip'], $copyItem->accepted_types);
        $this->assertSame(7, $copyItem->max_files);

        // Deleting the copy leaves the system template in place.
        $this->actingAs($owner)->delete(route('app.templates.destroy', $copy))
            ->assertRedirect(route('app.templates.index'));

        $this->assertDatabaseHas('templates', ['id' => $source->id, 'is_system' => true]);
        $this->assertDatabaseHas('template_items', ['id' => $sourceItem->id]);
    }
}
