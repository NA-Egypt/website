<?php

namespace Tests\Feature;

use App\Models\CustomForm;
use App\Models\CustomFormField;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

/**
 * Filling in and sending a public form, with the same kinds of questions as the live ones.
 */
class PublicFormSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private CustomForm $form;

    /** @var array<string, CustomFormField> */
    private array $fields = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);

        $this->form = CustomForm::create([
            'title' => 'Service application', 'slug' => 'application', 'status' => 'published',
            'type' => 'service_position_application', 'user_id' => User::factory()->create()->id,
        ]);

        $this->field('section_one', 'section_header', 'Basics');
        $this->field('name', 'text', 'Your name', true);
        $this->field('email', 'email', 'Your email', true);
        $this->field('position', 'select', 'Position', true, ['choices' => ['Secretary', 'Treasurer']]);
        $this->field('section_two', 'section_header', 'Experience');
        $this->field('history', 'table', 'Past service', true, ['columns' => ['Role', 'Years']]);
        $this->field('current', 'yes_no_textbox', 'Serving now?', true);
        $this->field('days', 'checkbox', 'Free days', true, ['choices' => ['Friday', 'Saturday']]);
    }

    private function field(string $key, string $type, string $label, bool $required = false, array $options = []): void
    {
        $this->fields[$key] = $this->form->fields()->create([
            'type' => $type, 'label' => $label, 'required' => $required, 'options' => $options, 'sort_order' => count($this->fields),
        ]);
    }

    private function input(string $key): string
    {
        return 'field_'.$this->fields[$key]->id;
    }

    /** A complete set of answers, named as the page has always named them. */
    private function answers(array $changes = []): array
    {
        return $changes + [
            $this->input('name') => 'Sara M',
            $this->input('email') => 'sara@example.com',
            $this->input('position') => 'Secretary',
            $this->input('history') => [['Role' => 'GSR', 'Years' => '2'], ['Role' => 'Tea', 'Years' => '1']],
            $this->input('current').'_answer' => 'yes',
            $this->input('current').'_details' => 'Literature',
            $this->input('days') => ['Friday'],
        ];
    }

    private function send(array $answers)
    {
        return $this->from(route('forms.show.public', 'application'))->post(route('forms.submit.public', 'application'), $answers);
    }

    /** Pages opened before a deploy send no token, and must still be accepted. */
    public function test_answers_are_saved_in_the_same_shape_without_a_token(): void
    {
        $this->send($this->answers())->assertSessionHasNoErrors();

        $this->assertEquals([
            $this->fields['name']->id => 'Sara M',
            $this->fields['email']->id => 'sara@example.com',
            $this->fields['position']->id => 'Secretary',
            $this->fields['history']->id => [['Role' => 'GSR', 'Years' => '2'], ['Role' => 'Tea', 'Years' => '1']],
            $this->fields['current']->id => ['answer' => 'yes', 'details' => 'Literature'],
            $this->fields['days']->id => ['Friday'],
        ], $this->form->submissions()->sole()->data);
    }

    public function test_sending_leads_to_a_thank_you_page_that_can_be_refreshed(): void
    {
        $thanks = route('forms.thanks.public', 'application');
        $this->get($thanks)->assertRedirect(route('forms.show.public', 'application'));

        $this->send($this->answers())->assertRedirect($thanks);
        $this->get($thanks)->assertOk()->assertSee('Service application');
        $this->get($thanks)->assertOk();

        $this->assertSame(1, $this->form->submissions()->count());
    }

    public function test_the_same_page_sent_twice_is_one_response(): void
    {
        $answers = $this->answers(['submission_token' => 'page-one']);
        $this->send($answers);
        $this->send($answers)->assertRedirect(route('forms.thanks.public', 'application'));

        $this->assertSame(1, $this->form->submissions()->count());
    }

    /** Going back to register the next person uses the same page, and so the same token. */
    public function test_changed_answers_from_the_same_page_are_a_new_response(): void
    {
        $this->send($this->answers(['submission_token' => 'page-one']));
        $this->send($this->answers(['submission_token' => 'page-one', $this->input('name') => 'Omar K']));

        $this->assertSame(2, $this->form->submissions()->count());
    }

    public function test_a_rejected_form_can_be_sent_again_once_corrected(): void
    {
        $this->send($this->answers(['submission_token' => 'page-one', $this->input('email') => '']))->assertSessionHasErrors($this->input('email'));
        $this->send($this->answers(['submission_token' => 'page-one']))->assertSessionHasNoErrors();

        $this->assertSame(1, $this->form->submissions()->count());
    }

    public function test_an_error_keeps_every_answer_and_sits_beside_its_question(): void
    {
        app()->setLocale('ar');
        $wrong = $this->answers([$this->input('email') => 'not-an-address', $this->input('position') => '__other__', $this->input('position').'_other' => 'Archivist']);
        $page = $this->followingRedirects()->send($wrong)->assertOk();

        $page->assertSee(__('messages.public_form.email'))->assertDontSee('is required');
        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8"?>'.$page->getContent());
        $find = fn (string $query) => (new \DOMXPath($html))->query($query);

        $this->assertSame(__('messages.public_form.email'), trim($html->getElementById('error_'.$this->fields['email']->id)->textContent));
        $this->assertSame('', trim($html->getElementById('error_'.$this->fields['name']->id)->textContent));
        $this->assertSame(1, $find('//*[@id="error-summary"]//a')->length);

        foreach ([[0, 'Role', 'GSR'], [0, 'Years', '2'], [1, 'Role', 'Tea'], [1, 'Years', '1']] as [$row, $column, $value]) {
            $this->assertSame($value, $find("//input[@name='{$this->input('history')}[{$row}][{$column}]']")->item(0)?->getAttribute('value'));
        }
        $this->assertSame('Archivist', $find("//input[@name='{$this->input('position')}_other']")->item(0)->getAttribute('value'));
        $this->assertSame(1, $find("//input[@name='{$this->input('current')}_answer' and @value='yes' and @checked]")->length);
        $this->assertSame(1, $find("//input[@name='{$this->input('days')}[]' and @value='Friday' and @checked]")->length);
    }

    public function test_required_questions_without_an_answer_say_so_in_the_page_language(): void
    {
        app()->setLocale('ar');
        $this->send([])->assertSessionHasErrors([
            $this->input('name') => __('messages.public_form.required', [], 'ar'),
            $this->input('position') => __('messages.public_form.choose', [], 'ar'),
            $this->input('current').'_answer' => __('messages.public_form.choose', [], 'ar'),
            $this->input('days') => __('messages.public_form.choose', [], 'ar'),
        ]);
        $this->assertSame(0, $this->form->submissions()->count());
    }

    public function test_every_field_is_named_by_its_question(): void
    {
        $html = $this->get(route('forms.show.public', 'application'))->assertOk()->getContent();

        foreach (['name', 'email', 'position'] as $key) {
            $id = $this->fields[$key]->id;
            $this->assertStringContainsString('for="input_'.$id.'"', $html);
            $this->assertStringContainsString('id="input_'.$id.'"', $html);
        }
        $this->assertStringContainsString(__('messages.public_form.section', ['number' => 2, 'total' => 2]), $html);
    }

    /** The oldest forms keep the choices directly in `options`, beside the settings. */
    public function test_choices_of_old_forms_are_offered_without_their_settings(): void
    {
        $this->field('old', 'select', 'Old question', false, ['Red', 'Blue', 'placeholder' => 'Pick a colour', 'align' => 'left']);

        $this->assertSame(['Red', 'Blue'], array_values($this->fields['old']->choiceList()));
    }
}
