<?php

namespace Tests\Feature;

use App\Models\CustomForm;
use App\Models\CustomFormField;
use App\Models\CustomFormSubmission;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FormBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CustomForm $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        app()->setLocale('ar');

        Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'rsc', 'guard_name' => 'web']);
        $this->owner = User::factory()->create();
        $this->owner->givePermissionTo(Permission::firstOrCreate(['name' => 'manage own forms', 'guard_name' => 'web']));
        $this->actingAs($this->owner);

        $this->form = CustomForm::create(['title' => 'نموذج  الخدمة', 'type' => 'survey', 'status' => 'published', 'user_id' => $this->owner->id]);
    }

    public function test_choices_may_contain_commas_and_colons(): void
    {
        $this->save([['label' => 'المدينة', 'type' => 'select', 'choices' => [
            ['text' => 'القاهرة, مصر', 'note' => 'ملاحظة: مهمة'], ['text' => ' '], ['text' => 'الساعة 10:30', 'note' => ''],
        ]]])->assertSessionHasNoErrors();

        $options = $this->form->fields()->first()->options;
        $this->assertSame(['القاهرة, مصر', 'الساعة 10:30'], $options['choices']);
        $this->assertSame(['القاهرة, مصر' => 'ملاحظة: مهمة'], $options['option_notes']);

        // Opening the builder and saving again changes nothing.
        $rows = $this->cardValues($this->get(route('forms.edit', $this->form)), 'choices');
        $this->assertSame(['القاهرة, مصر', 'ملاحظة: مهمة', 'الساعة 10:30', ''], $rows);
    }

    public function test_choices_saved_as_text_open_as_separate_choices(): void
    {
        $this->field('select', ['choices' => ['أ', 'ب'], 'option_notes' => ['ب' => 'شرح'], 'raw_options' => 'أ, ب: شرح']);

        $this->assertSame(['أ', '', 'ب', 'شرح'], $this->cardValues($this->get(route('forms.edit', $this->form)), 'choices'));
    }

    public function test_an_answered_question_keeps_its_type(): void
    {
        $answered = $this->field('text');
        $free = $this->field('text');
        $this->answer([$answered->id => 'نعم', $free->id => '']);

        $page = $this->html($this->get(route('forms.edit', $this->form))->assertSee('عدد الإجابات: 1'));
        $selects = $page->querySelectorAll('[data-cards] [data-type-select]');
        $this->assertTrue($selects->item(0)->hasAttribute('disabled'));
        $this->assertFalse($selects->item(1)->hasAttribute('disabled'));

        $this->save([
            ['id' => $answered->id, 'label' => 'اسم جديد', 'type' => 'table'],
            ['id' => $free->id, 'label' => 'ب', 'type' => 'date'],
        ]);

        $this->assertSame(['text', 'اسم جديد'], [$answered->fresh()->type, $answered->fresh()->label]);
        $this->assertSame('date', $free->fresh()->type);
    }

    public function test_only_questions_named_as_removed_are_deleted(): void
    {
        $kept = $this->field('text');
        $removed = $this->field('text');
        $addedByAColleague = $this->field('text');
        $elsewhere = CustomFormField::create(['custom_form_id' => CustomForm::create(['title' => 'x', 'type' => 'survey', 'status' => 'draft', 'user_id' => $this->owner->id])->id, 'label' => 'x', 'type' => 'text', 'sort_order' => 0]);

        $this->save([['id' => $kept->id, 'label' => 'أ', 'type' => 'text']], ['removed' => [$removed->id, $elsewhere->id]]);

        $this->assertSame([$kept->id, $addedByAColleague->id], $this->form->fields()->pluck('id')->sort()->values()->all());
        $this->assertNotNull($elsewhere->fresh());
    }

    /** A builder page opened before this version sends no list of removed questions. */
    public function test_a_page_opened_before_the_update_still_saves(): void
    {
        $kept = $this->field('select');
        $gone = $this->field('text');

        $this->put(route('forms.update', $this->form), ['title' => 'ن', 'type' => 'survey', 'status' => 'draft', 'fields' => [
            ['id' => $kept->id, 'label' => 'أ', 'type' => 'select', 'options' => 'س, ص: شرح'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(['س', 'ص'], $kept->fresh()->options['choices']);
        $this->assertNull($gone->fresh());
    }

    public function test_a_refused_save_keeps_every_edit_with_the_error_on_its_card(): void
    {
        $saved = $this->field('text');
        $removed = $this->field('text');

        $page = $this->html($this->followingRedirects()->from(route('forms.edit', $this->form))->put(route('forms.update', $this->form), [
            'builder' => '1', 'title' => 'عنوان جديد', 'type' => 'suggestions', 'status' => 'draft', 'removed' => [$removed->id],
            'fields' => [
                ['id' => $saved->id, 'label' => 'معدل', 'type' => 'text'],
                ['id' => '', 'label' => '', 'type' => 'select', 'required' => '1', 'choices' => [['text' => 'أ, ب', 'note' => 'ج']]],
            ],
        ])->assertOk());

        $cards = $page->querySelectorAll('[data-cards] [data-card]');
        $this->assertSame(2, $cards->length);
        $this->assertSame('معدل', $cards->item(0)->querySelector('[data-field="label"]')->getAttribute('value'));
        $this->assertNull($cards->item(0)->querySelector('.fb-error'));
        $this->assertNotNull($cards->item(1)->querySelector('.fb-error'));
        $this->assertStringNotContainsString('fields.', $page->body->textContent);
        $this->assertFalse($cards->item(1)->querySelector('[data-body]')->hasAttribute('hidden'));
        $this->assertSame('أ, ب', $cards->item(1)->querySelector('[data-choice-field="text"]')->getAttribute('value'));
        $this->assertTrue($cards->item(1)->querySelector('[data-field="required"]')->hasAttribute('checked'));
        $this->assertSame((string) $removed->id, $page->querySelector('input[name="removed[]"]')->getAttribute('value'));
        $this->assertSame('عنوان جديد', $page->getElementById('title')->getAttribute('value'));
        $this->assertSame('suggestions', $page->querySelector('#type option[selected]')->getAttribute('value'));
    }

    public function test_a_refused_new_form_keeps_its_questions(): void
    {
        $page = $this->html($this->followingRedirects()->from(route('forms.create'))->post(route('forms.store'), [
            'builder' => '1', 'title' => '', 'type' => 'survey', 'status' => 'draft', 'fields' => [['label' => 'سؤال', 'type' => 'date']],
        ])->assertOk());

        $this->assertSame('سؤال', $page->querySelector('[data-cards] [data-field="label"]')->getAttribute('value'));
        $this->assertSame(1, CustomForm::count());
    }

    public function test_erasing_answers_needs_the_forms_title(): void
    {
        $this->answer([1 => 'x']);

        $this->post(route('forms.reset', $this->form))->assertSessionHas('error');
        $this->post(route('forms.reset', $this->form), ['confirm_title' => 'آخر'])->assertSessionHas('error');
        $this->assertSame(1, $this->form->submissions()->count());

        $this->post(route('forms.reset', $this->form), ['confirm_title' => ' نموذج الخدمة '])->assertSessionHas('success');
        $this->assertSame(0, $this->form->submissions()->count());
    }

    public function test_only_visitors_are_counted_as_views(): void
    {
        $url = route('forms.show.public', $this->form->slug);
        $field = $this->field('text', [], true);

        $this->get($url)->assertOk();
        $this->assertSame(0, (int) $this->form->fresh()->views);

        auth()->logout();
        $this->get($url)->assertOk();
        $this->followingRedirects()->from($url)->post($url, ['field_'.$field->id => ''])->assertOk();
        $this->assertSame(1, (int) $this->form->fresh()->views);
    }

    private function save(array $fields, array $more = [])
    {
        return $this->put(route('forms.update', $this->form), $more + ['builder' => '1', 'title' => 'نموذج', 'type' => 'survey', 'status' => 'published', 'fields' => $fields]);
    }

    private function field(string $type, array $options = [], bool $required = false): CustomFormField
    {
        return CustomFormField::create(['custom_form_id' => $this->form->id, 'label' => 'سؤال', 'type' => $type, 'required' => $required, 'options' => $options, 'sort_order' => 0]);
    }

    private function answer(array $data): void
    {
        CustomFormSubmission::create(['custom_form_id' => $this->form->id, 'data' => $data]);
    }

    private function html($response): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    private function cardValues($response, string $part): array
    {
        return array_map(
            fn (Element $input) => $input->getAttribute('value'),
            iterator_to_array($this->html($response)->querySelectorAll("[data-cards] [data-{$part}] input"))
        );
    }
}
