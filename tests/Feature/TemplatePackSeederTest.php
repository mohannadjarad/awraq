<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Enums\Market;
use App\Models\Office;
use App\Models\Template;
use App\Models\TemplateItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TemplatePackSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplatePackSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_the_saudi_egypt_and_general_packs(): void
    {
        $this->seed(TemplatePackSeeder::class);

        $this->assertSame(12, Template::query()->count());
        $this->assertSame(5, Template::query()->where('market', Market::Sa->value)->count());
        $this->assertSame(5, Template::query()->where('market', Market::Eg->value)->count());
        $this->assertSame(2, Template::query()->where('market', Market::General->value)->count());

        $categories = fn (Market $market) => Template::query()
            ->where('market', $market->value)
            ->orderBy('id')
            ->pluck('category')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['audit', 'payroll', 'setup', 'vat', 'zakat'], $categories(Market::Sa));
        $this->assertSame(['audit', 'e_invoicing', 'income', 'setup', 'vat'], $categories(Market::Eg));
        $this->assertSame(['finance', 'onboarding'], $categories(Market::General));
    }

    public function test_every_pack_template_is_system_owned_and_bilingual(): void
    {
        $this->seed(TemplatePackSeeder::class);

        $knownCategories = array_keys((array) __('app.templates.categories', locale: 'en'));
        $allowedMimes = config('portal.accepted_mimes', []);
        $maxFiles = (int) config('portal.max_files_per_item', 10);

        foreach (Template::query()->with('items')->get() as $template) {
            $this->assertTrue($template->is_system, "Template {$template->id} must be a system template.");
            $this->assertNull($template->office_id, "Template {$template->id} must not belong to an office.");
            $this->assertContains($template->category, $knownCategories);

            $this->assertNotSame('', trim((string) $template->name_ar));
            $this->assertNotSame('', trim((string) $template->name_en));
            $this->assertNotSame('', trim((string) $template->description_ar));
            $this->assertNotSame('', trim((string) $template->description_en));

            $items = $template->items;

            $this->assertGreaterThanOrEqual(4, $items->count(), "Template {$template->name_en} needs a useful checklist.");

            foreach ($items as $index => $item) {
                $this->assertInstanceOf(TemplateItem::class, $item);
                $this->assertInstanceOf(ItemType::class, $item->type);
                $this->assertNotSame('', trim((string) $item->title_ar));
                $this->assertNotSame('', trim((string) $item->title_en));
                $this->assertSame($index, $item->sort_order);

                if ($item->type === ItemType::File) {
                    $this->assertGreaterThanOrEqual(1, $item->max_files);
                    $this->assertLessThanOrEqual($maxFiles, $item->max_files);

                    if ($item->accepted_types !== null) {
                        $this->assertNotEmpty($item->accepted_types);
                        $this->assertSame([], array_diff($item->accepted_types, $allowedMimes));
                    }
                } else {
                    $this->assertSame(1, $item->max_files);
                    $this->assertNull($item->accepted_types);
                }

                if ($item->type === ItemType::Select) {
                    $this->assertIsArray($item->options);
                    $this->assertGreaterThanOrEqual(2, count($item->options));
                } else {
                    $this->assertNull($item->options);
                }
            }
        }
    }

    public function test_pack_content_matches_the_prd_checklists(): void
    {
        $this->seed(TemplatePackSeeder::class);

        $saVat = Template::query()
            ->where('market', Market::Sa->value)
            ->where('category', 'vat')
            ->with('items')
            ->firstOrFail();

        $this->assertStringContainsString('VAT', $saVat->name_en);
        $this->assertContains('Sales invoices', $saVat->items->pluck('title_en')->all());
        $this->assertContains('Purchase invoices', $saVat->items->pluck('title_en')->all());
        $this->assertContains('Bank statement', $saVat->items->pluck('title_en')->all());

        $saPayroll = Template::query()
            ->where('market', Market::Sa->value)
            ->where('category', 'payroll')
            ->with('items')
            ->firstOrFail();

        $this->assertContains('Payroll register', $saPayroll->items->pluck('title_en')->all());
        $this->assertStringContainsString('GOSI', $saPayroll->items->pluck('title_en')->implode(' | '));

        $egEInvoicing = Template::query()
            ->where('market', Market::Eg->value)
            ->where('category', 'e_invoicing')
            ->with('items')
            ->firstOrFail();

        $this->assertStringContainsString('ETA', $egEInvoicing->name_en);
        $this->assertContains('E-invoice export', $egEInvoicing->items->pluck('title_en')->all());

        $generalOnboarding = Template::query()
            ->where('market', Market::General->value)
            ->where('category', 'onboarding')
            ->with('items')
            ->firstOrFail();

        $this->assertContains(ItemType::Textarea, $generalOnboarding->items->pluck('type')->all());
        $this->assertContains(ItemType::Checkbox, $generalOnboarding->items->pluck('type')->all());
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(TemplatePackSeeder::class);

        $templateCount = Template::query()->count();
        $itemCount = TemplateItem::query()->count();

        $this->seed(TemplatePackSeeder::class);

        $this->assertSame($templateCount, Template::query()->count());
        $this->assertSame($itemCount, TemplateItem::query()->count());
        $this->assertSame(12, $templateCount);
        $this->assertGreaterThan(50, $itemCount);
    }

    public function test_seeded_templates_render_in_the_library_and_on_their_show_pages(): void
    {
        $this->seed(TemplatePackSeeder::class);

        $office = Office::factory()->create(['country' => 'sa']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);

        $this->actingAs($owner)->get(route('app.templates.index'))
            ->assertOk()
            ->assertSee('مستندات إقرار ضريبة القيمة المضافة (شهري/ربع سنوي)');

        foreach (Market::cases() as $market) {
            $templates = Template::query()->where('market', $market->value)->get();

            $this->assertNotEmpty($templates);

            foreach ($templates as $template) {
                $this->actingAs($owner)->get(route('app.templates.show', $template))
                    ->assertOk()
                    ->assertSee($template->name_ar)
                    ->assertSee($template->description_ar)
                    ->assertSee($template->items()->firstOrFail()->title_ar)
                    ->assertSee(__('app.templates.read_only_system', locale: 'ar'));
            }
        }

        $owner->update(['locale' => 'en']);

        $this->actingAs($owner->fresh())->get(route('app.templates.index'))
            ->assertOk()
            ->assertSee('VAT return documents (monthly / quarterly)');

        $this->actingAs($owner->fresh())->get(route('app.templates.show', Template::query()->firstOrFail()))
            ->assertOk()
            ->assertSee(__('app.templates.read_only_system', locale: 'en'));
    }

    public function test_database_seeder_creates_the_demo_office_and_the_template_library(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, Office::query()->count());
        $this->assertSame(1, User::query()->where('email', 'owner@awraq.test')->count());
        $this->assertSame(12, Template::query()->where('is_system', true)->count());
        $this->assertSame(1, Template::query()->whereNotNull('office_id')->count());
    }
}
