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

class TemplateItemTest extends TestCase
{
    use RefreshDatabase;

    private Office $office;

    private User $owner;

    private Template $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = Office::factory()->create(['country' => 'sa']);
        $this->owner = User::factory()->ownerOf($this->office)->create(['locale' => 'en']);
        $this->template = Template::factory()->ownedBy($this->office->id, 'sa')->create();
    }

    public function test_owner_can_add_a_file_item_with_file_settings(): void
    {
        $response = $this->actingAs($this->owner)->post(
            route('app.templates.items.store', $this->template),
            $this->itemPayload([
                'title_ar' => 'فواتير المبيعات',
                'title_en' => 'Sales invoices',
                'description_ar' => 'جميع فواتير المبيعات للفترة',
                'description_en' => 'All sales invoices for the period',
                'type' => 'file',
                'required' => '1',
                'max_files' => '3',
                'accepted_types' => ['pdf', 'xlsx'],
                'options_text' => 'Should be ignored for files',
            ]),
        );

        $response->assertRedirect(route('app.templates.show', $this->template));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.templates.item_added', locale: 'en'));

        $item = $this->template->items()->firstOrFail();

        $this->assertSame('فواتير المبيعات', $item->title_ar);
        $this->assertSame('Sales invoices', $item->title_en);
        $this->assertSame('جميع فواتير المبيعات للفترة', $item->description_ar);
        $this->assertSame('All sales invoices for the period', $item->description_en);
        $this->assertSame(ItemType::File, $item->type);
        $this->assertTrue($item->required);
        $this->assertSame(['pdf', 'xlsx'], $item->accepted_types);
        $this->assertSame(3, $item->max_files);
        $this->assertNull($item->options);
        $this->assertSame(0, $item->sort_order);
    }

    public function test_owner_can_add_every_item_type(): void
    {
        $sort = 0;

        foreach (ItemType::cases() as $type) {
            $payload = $this->itemPayload([
                'title_ar' => 'بند '.$type->value,
                'title_en' => 'Item '.$type->value,
                'type' => $type->value,
                'required' => '1',
            ]);

            if ($type === ItemType::File) {
                $payload['max_files'] = '4';
                $payload['accepted_types'] = ['pdf'];
            }

            if ($type === ItemType::Select) {
                $payload['options_text'] = "  Monthly  \nQuarterly\n\nMonthly\n";
                $payload['max_files'] = '8';
                $payload['accepted_types'] = ['pdf'];
            }

            $this->actingAs($this->owner)
                ->post(route('app.templates.items.store', $this->template), $payload)
                ->assertRedirect(route('app.templates.show', $this->template))
                ->assertSessionHasNoErrors();

            $item = $this->template->items()->get()->firstWhere('title_ar', 'بند '.$type->value);

            $this->assertNotNull($item, "Item of type {$type->value} was not stored.");
            $this->assertSame($type, $item->type);
            $this->assertTrue($item->required);
            $this->assertSame($sort, $item->sort_order);

            if ($type === ItemType::File) {
                $this->assertSame(4, $item->max_files);
                $this->assertSame(['pdf'], $item->accepted_types);
                $this->assertNull($item->options);
            } elseif ($type === ItemType::Select) {
                $this->assertSame(['Monthly', 'Quarterly'], $item->options);
                $this->assertSame(1, $item->max_files);
                $this->assertNull($item->accepted_types);
            } else {
                $this->assertNull($item->options);
                $this->assertNull($item->accepted_types);
                $this->assertSame(1, $item->max_files);
            }

            $sort++;
        }

        $this->assertSame(7, $this->template->items()->count());
        $this->assertSame(ItemType::values(), ItemType::values());
    }

    public function test_required_checkbox_controls_whether_an_item_is_required(): void
    {
        $payload = $this->itemPayload(['required' => '0']);
        unset($payload['required']);

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.store', $this->template), $payload)
            ->assertSessionHasNoErrors();

        $this->assertFalse($this->template->items()->firstOrFail()->required);

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.store', $this->template), $this->itemPayload(['required' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->template->items()->get()->last()->required);
    }

    public function test_select_item_requires_at_least_two_unique_options(): void
    {
        $cases = [
            '',
            "Only one option\n\n  ",
            "Same option\nSame option",
        ];

        foreach ($cases as $optionsText) {
            $response = $this->actingAs($this->owner)
                ->from(route('app.templates.show', $this->template))
                ->post(route('app.templates.items.store', $this->template), $this->itemPayload([
                    'type' => 'select',
                    'options_text' => $optionsText,
                ]));

            $response->assertRedirect(route('app.templates.show', $this->template));
            $response->assertSessionHasErrors('options');
        }

        $this->assertDatabaseCount('template_items', 0);
    }

    public function test_file_item_validation_rejects_unknown_types_and_bad_max_files(): void
    {
        $response = $this->actingAs($this->owner)
            ->from(route('app.templates.show', $this->template))
            ->post(route('app.templates.items.store', $this->template), $this->itemPayload([
                'accepted_types' => ['pdf', 'exe'],
                'max_files' => '0',
            ]));

        $response->assertSessionHasErrors(['accepted_types.1', 'max_files']);

        $response = $this->actingAs($this->owner)
            ->from(route('app.templates.show', $this->template))
            ->post(route('app.templates.items.store', $this->template), $this->itemPayload([
                'max_files' => '11',
            ]));

        $response->assertSessionHasErrors('max_files');

        $response = $this->actingAs($this->owner)
            ->from(route('app.templates.show', $this->template))
            ->post(route('app.templates.items.store', $this->template), $this->itemPayload([
                'max_files' => 'many',
            ]));

        $response->assertSessionHasErrors('max_files');

        $this->assertDatabaseCount('template_items', 0);
    }

    public function test_item_requires_a_title_and_a_valid_type(): void
    {
        $response = $this->actingAs($this->owner)
            ->from(route('app.templates.show', $this->template))
            ->post(route('app.templates.items.store', $this->template), $this->itemPayload([
                'title_ar' => '',
                'title_en' => str_repeat('x', 300),
                'type' => 'video',
                'description_ar' => str_repeat('y', 1500),
            ]));

        $response->assertSessionHasErrors(['title_ar', 'title_en', 'type', 'description_ar']);

        $this->assertDatabaseCount('template_items', 0);
    }

    public function test_owner_can_update_an_item_and_change_its_type(): void
    {
        $item = TemplateItem::factory()->create([
            'template_id' => $this->template->id,
            'type' => ItemType::File,
            'accepted_types' => ['pdf'],
            'max_files' => 5,
            'sort_order' => 0,
        ]);

        $response = $this->actingAs($this->owner)->put(
            route('app.templates.items.update', [$this->template, $item]),
            $this->itemPayload([
                'title_ar' => 'نوع الإقرار',
                'title_en' => 'Return type',
                'type' => 'select',
                'required' => '0',
                'options_text' => "Monthly\nQuarterly",
                'max_files' => '5',
                'accepted_types' => ['pdf'],
            ]),
        );

        $response->assertRedirect(route('app.templates.show', $this->template));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.templates.item_updated', locale: 'en'));

        $item->refresh();

        $this->assertSame(ItemType::Select, $item->type);
        $this->assertSame('نوع الإقرار', $item->title_ar);
        $this->assertFalse($item->required);
        $this->assertSame(['Monthly', 'Quarterly'], $item->options);
        $this->assertNull($item->accepted_types);
        $this->assertSame(1, $item->max_files);
        $this->assertSame(0, $item->sort_order);

        // Switching back to a file item clears the options list.
        $this->actingAs($this->owner)->put(
            route('app.templates.items.update', [$this->template, $item]),
            $this->itemPayload([
                'type' => 'file',
                'required' => '1',
                'max_files' => '2',
                'options_text' => "Monthly\nQuarterly",
            ]),
        )->assertSessionHasNoErrors();

        $item->refresh();

        $this->assertSame(ItemType::File, $item->type);
        $this->assertTrue($item->required);
        $this->assertNull($item->options);
        $this->assertNull($item->accepted_types);
        $this->assertSame(2, $item->max_files);
    }

    public function test_owner_can_reorder_items(): void
    {
        $a = TemplateItem::factory()->create(['template_id' => $this->template->id, 'title_en' => 'A', 'sort_order' => 0]);
        $b = TemplateItem::factory()->create(['template_id' => $this->template->id, 'title_en' => 'B', 'sort_order' => 1]);
        $c = TemplateItem::factory()->create(['template_id' => $this->template->id, 'title_en' => 'C', 'sort_order' => 2]);

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$this->template, $c]), ['direction' => 'up'])
            ->assertRedirect(route('app.templates.show', $this->template));

        $this->assertOrder(['A', 'C', 'B']);

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$this->template, $a]), ['direction' => 'down'])
            ->assertRedirect(route('app.templates.show', $this->template));

        $this->assertOrder(['C', 'A', 'B']);

        // Moving the first item up or the last item down is a no-op.
        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$this->template, $c]), ['direction' => 'up'])
            ->assertRedirect(route('app.templates.show', $this->template));
        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$this->template, $b]), ['direction' => 'down'])
            ->assertRedirect(route('app.templates.show', $this->template));

        $this->assertOrder(['C', 'A', 'B']);

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$this->template, $c]), ['direction' => 'sideways'])
            ->assertSessionHasErrors('direction');

        $this->assertOrder(['C', 'A', 'B']);
    }

    public function test_owner_can_delete_an_item(): void
    {
        $item = TemplateItem::factory()->create(['template_id' => $this->template->id]);
        $keep = TemplateItem::factory()->create(['template_id' => $this->template->id, 'sort_order' => 1]);

        $response = $this->actingAs($this->owner)
            ->delete(route('app.templates.items.destroy', [$this->template, $item]));

        $response->assertRedirect(route('app.templates.show', $this->template));
        $response->assertSessionHas('success', __('app.templates.item_deleted', locale: 'en'));

        $this->assertDatabaseMissing('template_items', ['id' => $item->id]);
        $this->assertDatabaseHas('template_items', ['id' => $keep->id]);
    }

    public function test_show_page_prefills_the_edit_form_for_an_item(): void
    {
        $item = TemplateItem::factory()->create([
            'template_id' => $this->template->id,
            'title_ar' => 'كشف الحساب البنكي',
            'title_en' => 'Bank statement',
            'type' => ItemType::Select,
            'options' => ['Monthly', 'Quarterly'],
            'required' => false,
            'sort_order' => 0,
        ]);

        $response = $this->actingAs($this->owner)
            ->get(route('app.templates.show', ['template' => $this->template, 'edit' => $item->id]));

        $response->assertOk();
        $response->assertSee(__('app.templates.edit_item', locale: 'en'));
        $response->assertSee('Bank statement');
        $response->assertSee('Monthly');
        $response->assertSee('Quarterly');
        $response->assertSee(route('app.templates.items.update', [$this->template, $item]), false);

        $this->actingAs($this->owner)
            ->get(route('app.templates.show', ['template' => $this->template, 'edit' => 999999]))
            ->assertNotFound();
    }

    public function test_items_cannot_be_changed_on_system_templates(): void
    {
        $system = Template::factory()->create(['market' => Market::Sa]);
        $item = TemplateItem::factory()->create(['template_id' => $system->id, 'sort_order' => 0]);
        $other = TemplateItem::factory()->create(['template_id' => $system->id, 'sort_order' => 1]);

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.store', $system), $this->itemPayload())
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->put(route('app.templates.items.update', [$system, $item]), $this->itemPayload(['title_en' => 'Hacked']))
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$system, $item]), ['direction' => 'down'])
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->delete(route('app.templates.items.destroy', [$system, $item]))
            ->assertForbidden();

        $this->assertSame(2, $system->items()->count());
        $this->assertNotSame('Hacked', $item->fresh()->title_en);
        $this->assertSame(0, $item->fresh()->sort_order);
        $this->assertSame(1, $other->fresh()->sort_order);
    }

    public function test_items_cannot_be_changed_by_another_office(): void
    {
        $otherOffice = Office::factory()->create();
        $otherOwner = User::factory()->ownerOf($otherOffice)->create(['locale' => 'en']);
        $otherTemplate = Template::factory()->ownedBy($otherOffice->id, 'sa')->create();
        $item = TemplateItem::factory()->create(['template_id' => $otherTemplate->id]);

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.store', $otherTemplate), $this->itemPayload())
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->put(route('app.templates.items.update', [$otherTemplate, $item]), $this->itemPayload(['title_en' => 'Hacked']))
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$otherTemplate, $item]), ['direction' => 'up'])
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->delete(route('app.templates.items.destroy', [$otherTemplate, $item]))
            ->assertForbidden();

        $this->assertDatabaseHas('template_items', ['id' => $item->id]);
        $this->assertNotSame('Hacked', $item->fresh()->title_en);

        // The owning office can still edit its own item.
        $this->actingAs($otherOwner)
            ->put(route('app.templates.items.update', [$otherTemplate, $item]), $this->itemPayload(['title_en' => 'Own edit']))
            ->assertRedirect(route('app.templates.show', $otherTemplate));
    }

    public function test_an_item_must_belong_to_the_template_in_the_url(): void
    {
        $otherTemplate = Template::factory()->ownedBy($this->office->id, 'sa')->create();
        $item = TemplateItem::factory()->create(['template_id' => $this->template->id]);

        $this->actingAs($this->owner)
            ->put(route('app.templates.items.update', [$otherTemplate, $item]), $this->itemPayload(['title_en' => 'Moved']))
            ->assertNotFound();

        $this->actingAs($this->owner)
            ->post(route('app.templates.items.move', [$otherTemplate, $item]), ['direction' => 'down'])
            ->assertNotFound();

        $this->actingAs($this->owner)
            ->delete(route('app.templates.items.destroy', [$otherTemplate, $item]))
            ->assertNotFound();

        $this->assertDatabaseHas('template_items', ['id' => $item->id, 'template_id' => $this->template->id]);
        $this->assertNotSame('Moved', $item->fresh()->title_en);
    }

    public function test_members_of_the_same_office_can_manage_items(): void
    {
        $member = User::factory()->memberOf($this->office)->create(['locale' => 'en']);

        $this->actingAs($member)
            ->post(route('app.templates.items.store', $this->template), $this->itemPayload())
            ->assertRedirect(route('app.templates.show', $this->template));

        $item = $this->template->items()->firstOrFail();

        $this->actingAs($member)
            ->delete(route('app.templates.items.destroy', [$this->template, $item]))
            ->assertRedirect(route('app.templates.show', $this->template));

        $this->assertDatabaseCount('template_items', 0);
    }

    /**
     * @param  array<int, string>  $expected
     */
    private function assertOrder(array $expected): void
    {
        $items = $this->template->items()->get();

        $this->assertSame($expected, $items->pluck('title_en')->all());
        $this->assertSame(range(0, count($expected) - 1), $items->pluck('sort_order')->all());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function itemPayload(array $overrides = []): array
    {
        return array_merge([
            'title_ar' => 'بند تجريبي',
            'title_en' => 'Test item',
            'description_ar' => 'وصف البند',
            'description_en' => 'Item description',
            'type' => 'file',
            'required' => '1',
            'max_files' => '10',
            'accepted_types' => [],
            'options_text' => '',
        ], $overrides);
    }
}
