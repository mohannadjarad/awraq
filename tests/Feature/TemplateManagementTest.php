<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Enums\Market;
use App\Models\Office;
use App\Models\Template;
use App\Models\TemplateItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $system = Template::factory()->create();

        $this->get(route('app.templates.index'))->assertRedirect(route('login'));
        $this->get(route('app.templates.create'))->assertRedirect(route('login'));
        $this->post(route('app.templates.store'), $this->templatePayload())->assertRedirect(route('login'));
        $this->post(route('app.templates.duplicate', $system))->assertRedirect(route('login'));

        $this->assertDatabaseCount('templates', 1);
    }

    public function test_index_shows_office_templates_and_system_library_for_the_office_market(): void
    {
        $office = Office::factory()->create(['country' => 'sa']);
        $otherOffice = Office::factory()->create(['country' => 'sa']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $myTemplate = Template::factory()->ownedBy($office->id, 'sa')->create([
            'name_ar' => 'قالب مكتبي خاص',
            'name_en' => 'My Office Template',
        ]);
        $saSystem = Template::factory()->create([
            'market' => Market::Sa,
            'name_ar' => 'نموذج سعودي',
            'name_en' => 'Saudi System Template',
        ]);
        $egSystem = Template::factory()->create([
            'market' => Market::Eg,
            'name_ar' => 'نموذج مصري',
            'name_en' => 'Egypt System Template',
        ]);
        $otherOfficeTemplate = Template::factory()->ownedBy($otherOffice->id, 'sa')->create([
            'name_ar' => 'قالب مكتب آخر',
            'name_en' => 'Other Office Template',
        ]);

        TemplateItem::factory()->count(2)->create(['template_id' => $myTemplate->id]);

        $response = $this->actingAs($owner)->get(route('app.templates.index'));

        $response->assertOk();
        $response->assertSee('My Office Template');
        $response->assertSee('Saudi System Template');
        $response->assertDontSee('Egypt System Template');
        $response->assertDontSee('Other Office Template');
        $response->assertSee(__('app.templates.office_badge', locale: 'en'));
        $response->assertSee(__('app.templates.system_badge', locale: 'en'));
        $response->assertSee('2 items');

        $response = $this->actingAs($owner)->get(route('app.templates.index', ['market' => 'eg']));

        $response->assertOk();
        $response->assertSee('Egypt System Template');
        $response->assertDontSee('Saudi System Template');
        $response->assertSee('My Office Template');

        $this->assertNotSame($myTemplate->id, $otherOfficeTemplate->id);
        $this->assertNotSame($saSystem->id, $egSystem->id);
    }

    public function test_templates_can_be_searched_in_both_languages(): void
    {
        $office = Office::factory()->create(['country' => 'sa']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        Template::factory()->ownedBy($office->id, 'sa')->create([
            'name_ar' => 'مستندات الرواتب',
            'name_en' => 'Payroll Documents',
        ]);
        Template::factory()->ownedBy($office->id, 'sa')->create([
            'name_ar' => 'مستندات القيمة المضافة',
            'name_en' => 'VAT Documents',
        ]);
        Template::factory()->create([
            'market' => Market::Sa,
            'name_ar' => 'نموذج نظامي للرواتب',
            'name_en' => 'System Payroll Pack',
        ]);
        Template::factory()->create([
            'market' => Market::Sa,
            'name_ar' => 'نموذج نظامي للمراجعة',
            'name_en' => 'System Audit Pack',
        ]);

        $response = $this->actingAs($owner)->get(route('app.templates.index', ['q' => 'Payroll']));

        $response->assertOk();
        $response->assertSee('Payroll Documents');
        $response->assertSee('System Payroll Pack');
        $response->assertDontSee('VAT Documents');
        $response->assertDontSee('System Audit Pack');

        $response = $this->actingAs($owner)->get(route('app.templates.index', ['q' => 'القيمة المضافة']));

        $response->assertOk();
        $response->assertSee('VAT Documents');
        $response->assertDontSee('Payroll Documents');
        $response->assertDontSee('System Payroll Pack');
    }

    public function test_owner_can_create_a_template(): void
    {
        $office = Office::factory()->create(['country' => 'sa']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $this->actingAs($owner)->get(route('app.templates.create'))
            ->assertOk()
            ->assertSee(__('app.templates.create_title', locale: 'en'));

        $response = $this->actingAs($owner)->post(route('app.templates.store'), $this->templatePayload());

        $template = Template::query()->where('office_id', $office->id)->firstOrFail();

        $response->assertRedirect(route('app.templates.show', $template));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.templates.created', locale: 'en'));

        $this->assertSame($office->id, $template->office_id);
        $this->assertFalse($template->is_system);
        $this->assertSame(Market::Eg, $template->market);
        $this->assertSame('vat', $template->category);
        $this->assertSame('مستندات ضريبة القيمة المضافة', $template->name_ar);
        $this->assertSame('VAT documents', $template->name_en);
        $this->assertSame('وصف القالب', $template->description_ar);
        $this->assertSame('Template description', $template->description_en);
    }

    public function test_template_creation_is_validated(): void
    {
        $office = Office::factory()->create(['country' => 'sa']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)
            ->from(route('app.templates.create'))
            ->post(route('app.templates.store'), [
                'name_ar' => '',
                'name_en' => str_repeat('a', 300),
                'market' => 'mars',
                'category' => '',
                'description_ar' => str_repeat('b', 2500),
            ]);

        $response->assertRedirect(route('app.templates.create'));
        $response->assertSessionHasErrors(['name_ar', 'name_en', 'market', 'category', 'description_ar']);

        $this->assertDatabaseCount('templates', 0);
    }

    public function test_owner_can_view_and_update_their_own_template(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $template = Template::factory()->ownedBy($office->id, 'sa')->create([
            'name_ar' => 'الاسم القديم',
            'name_en' => 'Old Name',
            'category' => 'general',
        ]);

        $this->actingAs($owner)->get(route('app.templates.show', $template))
            ->assertOk()
            ->assertSee('Old Name')
            ->assertSee('id="item-form"', false);

        $this->actingAs($owner)->get(route('app.templates.edit', $template))
            ->assertOk()
            ->assertSee('Old Name');

        $response = $this->actingAs($owner)->put(route('app.templates.update', $template), $this->templatePayload());

        $response->assertRedirect(route('app.templates.show', $template));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.templates.updated', locale: 'en'));

        $template->refresh();

        $this->assertSame('مستندات ضريبة القيمة المضافة', $template->name_ar);
        $this->assertSame('VAT documents', $template->name_en);
        $this->assertSame(Market::Eg, $template->market);
        $this->assertSame('vat', $template->category);
        $this->assertFalse($template->is_system);
    }

    public function test_system_templates_are_read_only(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $system = Template::factory()->create([
            'market' => Market::Sa,
            'name_ar' => 'نموذج نظامي',
            'name_en' => 'System Template',
        ]);
        TemplateItem::factory()->create(['template_id' => $system->id]);

        $this->actingAs($owner)->get(route('app.templates.show', $system))
            ->assertOk()
            ->assertSee('System Template')
            ->assertSee(__('app.templates.read_only_system', locale: 'en'))
            ->assertDontSee('id="item-form"', false);

        $this->actingAs($owner)->get(route('app.templates.edit', $system))->assertForbidden();

        $this->actingAs($owner)->put(route('app.templates.update', $system), $this->templatePayload())->assertForbidden();

        $this->actingAs($owner)->delete(route('app.templates.destroy', $system))->assertForbidden();

        $this->assertDatabaseHas('templates', [
            'id' => $system->id,
            'name_ar' => 'نموذج نظامي',
            'is_system' => true,
        ]);
    }

    public function test_owner_can_delete_their_own_template(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $template = Template::factory()->ownedBy($office->id, 'sa')->create();
        TemplateItem::factory()->count(2)->create(['template_id' => $template->id]);

        $response = $this->actingAs($owner)->delete(route('app.templates.destroy', $template));

        $response->assertRedirect(route('app.templates.index'));
        $response->assertSessionHas('success', __('app.templates.deleted', locale: 'en'));

        $this->assertDatabaseMissing('templates', ['id' => $template->id]);
        $this->assertDatabaseMissing('template_items', ['template_id' => $template->id]);
    }

    public function test_owner_can_duplicate_a_system_template_with_all_its_items(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $system = Template::factory()->create([
            'market' => Market::Sa,
            'category' => 'vat',
            'name_ar' => 'مستندات القيمة المضافة',
            'name_en' => 'VAT documents',
            'description_ar' => 'وصف عربي',
            'description_en' => 'English description',
        ]);

        $first = TemplateItem::factory()->create([
            'template_id' => $system->id,
            'title_ar' => 'فواتير المبيعات',
            'title_en' => 'Sales invoices',
            'type' => ItemType::File,
            'required' => true,
            'accepted_types' => ['pdf', 'xlsx'],
            'max_files' => 5,
            'sort_order' => 0,
        ]);
        $second = TemplateItem::factory()->create([
            'template_id' => $system->id,
            'title_ar' => 'نوع الإقرار',
            'title_en' => 'Return type',
            'type' => ItemType::Select,
            'required' => false,
            'options' => ['شهري', 'ربع سنوي'],
            'max_files' => 1,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($owner)->post(route('app.templates.duplicate', $system));

        $copy = Template::query()
            ->where('office_id', $office->id)
            ->where('is_system', false)
            ->firstOrFail();

        $response->assertRedirect(route('app.templates.show', $copy));
        $response->assertSessionHas('success', __('app.templates.duplicated', locale: 'en'));

        $this->assertSame('مستندات القيمة المضافة (نسخة)', $copy->name_ar);
        $this->assertSame('VAT documents (copy)', $copy->name_en);
        $this->assertSame('وصف عربي', $copy->description_ar);
        $this->assertSame('English description', $copy->description_en);
        $this->assertSame(Market::Sa, $copy->market);
        $this->assertSame('vat', $copy->category);
        $this->assertFalse($copy->is_system);

        $copiedItems = $copy->items()->get();

        $this->assertCount(2, $copiedItems);
        $this->assertSame($first->title_ar, $copiedItems[0]->title_ar);
        $this->assertSame($first->title_en, $copiedItems[0]->title_en);
        $this->assertSame(ItemType::File, $copiedItems[0]->type);
        $this->assertTrue($copiedItems[0]->required);
        $this->assertSame(['pdf', 'xlsx'], $copiedItems[0]->accepted_types);
        $this->assertSame(5, $copiedItems[0]->max_files);
        $this->assertSame(0, $copiedItems[0]->sort_order);

        $this->assertSame($second->title_ar, $copiedItems[1]->title_ar);
        $this->assertSame(ItemType::Select, $copiedItems[1]->type);
        $this->assertFalse($copiedItems[1]->required);
        $this->assertSame(['شهري', 'ربع سنوي'], $copiedItems[1]->options);
        $this->assertSame(1, $copiedItems[1]->sort_order);

        // The system template and its items stay untouched.
        $this->assertSame(2, $system->items()->count());
        $this->assertSame('مستندات القيمة المضافة', $system->fresh()->name_ar);

        // The copy is editable by the office.
        $this->actingAs($owner)->get(route('app.templates.edit', $copy))->assertOk();
    }

    public function test_owner_can_duplicate_their_own_template(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $mine = Template::factory()->ownedBy($office->id, 'eg')->create([
            'category' => 'income',
            'name_ar' => 'قالب مكتبي',
            'name_en' => 'Office template',
        ]);
        TemplateItem::factory()->create(['template_id' => $mine->id]);

        $this->actingAs($owner)->post(route('app.templates.duplicate', $mine))
            ->assertRedirect();

        $copies = Template::query()->where('office_id', $office->id)->get();

        $this->assertCount(2, $copies);
        $copy = $copies->firstWhere('id', '!=', $mine->id);

        $this->assertSame('قالب مكتبي (نسخة)', $copy->name_ar);
        $this->assertSame('Office template (copy)', $copy->name_en);
        $this->assertSame(Market::Eg, $copy->market);
        $this->assertSame('income', $copy->category);
        $this->assertSame(1, $copy->items()->count());
    }

    public function test_other_offices_templates_are_isolated(): void
    {
        $officeA = Office::factory()->create();
        $officeB = Office::factory()->create();
        $ownerA = User::factory()->ownerOf($officeA)->create(['locale' => 'en']);
        $ownerB = User::factory()->ownerOf($officeB)->create(['locale' => 'en']);

        $templateB = Template::factory()->ownedBy($officeB->id, 'sa')->create([
            'name_ar' => 'قالب المكتب الآخر',
            'name_en' => 'Beta Office Template',
        ]);

        $this->actingAs($ownerA)->get(route('app.templates.show', $templateB))->assertForbidden();
        $this->actingAs($ownerA)->get(route('app.templates.edit', $templateB))->assertForbidden();
        $this->actingAs($ownerA)->put(route('app.templates.update', $templateB), $this->templatePayload())->assertForbidden();
        $this->actingAs($ownerA)->delete(route('app.templates.destroy', $templateB))->assertForbidden();
        $this->actingAs($ownerA)->post(route('app.templates.duplicate', $templateB))->assertForbidden();

        $this->assertSame('Beta Office Template', $templateB->fresh()->name_en);
        $this->assertSame(0, Template::query()->where('office_id', $officeA->id)->count());

        // The owning office can still manage it.
        $this->actingAs($ownerB)->get(route('app.templates.edit', $templateB))->assertOk();

        // scopeAvailableTo only returns system templates plus the office's own.
        $system = Template::factory()->create();
        $visibleToA = Template::availableTo($officeA)->pluck('id')->all();

        $this->assertContains($system->id, $visibleToA);
        $this->assertNotContains($templateB->id, $visibleToA);
    }

    public function test_members_of_the_same_office_can_manage_office_templates(): void
    {
        $office = Office::factory()->create(['country' => 'sa']);
        $member = User::factory()->memberOf($office)->create(['locale' => 'en']);
        $template = Template::factory()->ownedBy($office->id, 'sa')->create();

        $this->actingAs($member)->get(route('app.templates.index'))->assertOk();
        $this->actingAs($member)->get(route('app.templates.create'))->assertOk();

        $this->actingAs($member)->post(route('app.templates.store'), $this->templatePayload())
            ->assertRedirect();

        $this->assertSame(2, Template::query()->where('office_id', $office->id)->count());

        $this->actingAs($member)->put(route('app.templates.update', $template), $this->templatePayload())
            ->assertRedirect(route('app.templates.show', $template));
        $this->actingAs($member)->delete(route('app.templates.destroy', $template))
            ->assertRedirect(route('app.templates.index'));
    }

    public function test_template_pages_render_in_arabic_with_rtl_direction(): void
    {
        $office = Office::factory()->create(['country' => 'sa', 'default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);

        $mine = Template::factory()->ownedBy($office->id, 'sa')->create([
            'name_ar' => 'قالب مكتبي عربي',
            'name_en' => 'Office template',
        ]);
        TemplateItem::factory()->create([
            'template_id' => $mine->id,
            'title_ar' => 'فواتير المبيعات',
            'title_en' => 'Sales invoices',
        ]);

        $system = Template::factory()->create([
            'market' => Market::Sa,
            'name_ar' => 'نموذج نظامي عربي',
            'name_en' => 'System template',
        ]);

        foreach ([
            route('app.templates.index'),
            route('app.templates.create'),
            route('app.templates.show', $mine),
            route('app.templates.edit', $mine),
            route('app.templates.show', $system),
        ] as $url) {
            $response = $this->actingAs($owner)->get($url);

            $response->assertOk();
            $response->assertSee('dir="rtl"', false);
            $response->assertSee('lang="ar"', false);
        }

        $this->actingAs($owner)->get(route('app.templates.index'))
            ->assertSee('قالب مكتبي عربي')
            ->assertSee('نموذج نظامي عربي')
            ->assertSee(__('app.templates.add', locale: 'ar'));

        $this->actingAs($owner)->get(route('app.templates.show', $mine))
            ->assertSee('فواتير المبيعات')
            ->assertSee(__('app.templates.item_required_short', locale: 'ar'));
    }

    /**
     * @return array<string, string>
     */
    private function templatePayload(): array
    {
        return [
            'name_ar' => 'مستندات ضريبة القيمة المضافة',
            'name_en' => 'VAT documents',
            'description_ar' => 'وصف القالب',
            'description_en' => 'Template description',
            'market' => 'eg',
            'category' => 'vat',
        ];
    }
}
