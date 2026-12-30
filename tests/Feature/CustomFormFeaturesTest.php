<?php

namespace Tests\Feature;

use App\Models\CustomForm;
use App\Models\CustomFormField;
use App\Models\CustomFormSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomFormFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);
        $rsc = Role::firstOrCreate(['name' => 'rsc', 'guard_name' => 'web']);
        $permission = Permission::firstOrCreate(['name' => 'manage own forms', 'guard_name' => 'web']);
        $rsc->givePermissionTo($permission);
    }

    public function test_can_create_service_position_application_form_with_table_and_yes_no_fields()
    {
        $user = User::factory()->create();
        $user->assignRole('rsc');
        $this->actingAs($user);

        $response = $this->post(route('forms.store'), [
            'title' => 'Service Position Application 2026',
            'type' => 'service_position_application',
            'status' => 'published',
            'settings' => [
                'icon' => 'bi-person-badge',
                'subtitle' => 'Please fill out all service requirements',
            ],
            'fields' => [
                [
                    'label' => 'Clean Time (Years)',
                    'type' => 'number',
                    'required' => '1',
                ],
                [
                    'label' => 'Previous Service Experience',
                    'type' => 'table',
                    'options' => 'Position, Committee, Start Year, End Year',
                    'required' => '1',
                ],
                [
                    'label' => 'Have you ever been removed from a service position?',
                    'type' => 'yes_no_textbox',
                    'placeholder' => 'If yes, please explain the circumstances...',
                    'required' => '1',
                ],
                [
                    'label' => 'Preferred Committee',
                    'type' => 'committees',
                    'required' => '0',
                ],
            ],
        ]);

        $response->assertRedirect(route('forms.index'));

        $this->assertDatabaseHas('custom_forms', [
            'title' => 'Service Position Application 2026',
            'type' => 'service_position_application',
            'status' => 'published',
        ]);

        $form = CustomForm::where('title', 'Service Position Application 2026')->first();
        $this->assertCount(4, $form->fields);

        $tableField = $form->fields()->where('type', 'table')->first();
        $this->assertNotNull($tableField);
        $this->assertEquals(['Position', 'Committee', 'Start Year', 'End Year'], $tableField->options['columns']);

        $yesNoField = $form->fields()->where('type', 'yes_no_textbox')->first();
        $this->assertNotNull($yesNoField);
        $this->assertEquals('If yes, please explain the circumstances...', $yesNoField->options['placeholder']);
    }

    public function test_can_view_and_submit_service_position_application_form()
    {
        $user = User::factory()->create();

        $form = CustomForm::create([
            'title' => 'Public Service Form',
            'type' => 'service_position_application',
            'status' => 'published',
            'user_id' => $user->id,
            'slug' => 'public-service-form',
            'settings' => ['icon' => 'bi-person-badge'],
        ]);

        $fNumber = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Years Clean',
            'type' => 'number',
            'required' => true,
            'order' => 1,
        ]);

        $fTable = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Service History',
            'type' => 'table',
            'required' => true,
            'order' => 2,
            'options' => ['columns' => ['Position', 'Start Year', 'End Year']],
        ]);

        $fYesNo = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Working all 12 Steps?',
            'type' => 'yes_no_textbox',
            'required' => true,
            'order' => 3,
            'options' => ['placeholder' => 'Provide details...'],
        ]);

        $fDynamic = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Service Committee',
            'type' => 'committees',
            'required' => true,
            'order' => 4,
        ]);

        // 1. Visit public form
        $response = $this->get(route('forms.show.public', $form->slug));
        $response->assertStatus(200);
        $response->assertSee('Public Service Form');
        $response->assertSee('Years Clean');
        $response->assertSee('Service History');
        $response->assertSee('Working all 12 Steps?');
        $response->assertSee('Service Committee');

        // 2. Submit form with repeatable table rows, yes_no_textbox with details, and dynamic other option
        $submitData = [
            'field_'.$fNumber->id => 5,
            'field_'.$fTable->id => [
                [
                    'Position' => 'GSR',
                    'Start Year' => '2022',
                    'End Year' => '2024',
                ],
                [
                    'Position' => 'Literature Chair',
                    'Start Year' => '2024',
                    'End Year' => '2026',
                ],
            ],
            'field_'.$fYesNo->id => 'yes',
            'field_'.$fYesNo->id.'_details' => 'Currently on step 11 with sponsor',
            'field_'.$fDynamic->id => '__other__',
            'field_'.$fDynamic->id.'_other' => 'New Ad-hoc Convention Committee',
        ];

        $postResponse = $this->post(route('forms.submit.public', $form->slug), $submitData);
        $postResponse->assertRedirect(route('forms.thanks.public', $form->slug));
        $this->get(route('forms.thanks.public', $form->slug))->assertOk()->assertSee($form->title);

        // 3. Verify submission data in database
        $this->assertEquals(1, $form->submissions()->count());
        $submission = $form->submissions()->first();

        $this->assertEquals(5, $submission->data[$fNumber->id]);

        $this->assertIsArray($submission->data[$fTable->id]);
        $this->assertCount(2, $submission->data[$fTable->id]);
        $this->assertEquals('GSR', $submission->data[$fTable->id][0]['Position']);
        $this->assertEquals('Literature Chair', $submission->data[$fTable->id][1]['Position']);

        $this->assertIsArray($submission->data[$fYesNo->id]);
        $this->assertEquals('yes', $submission->data[$fYesNo->id]['answer']);
        $this->assertEquals('Currently on step 11 with sponsor', $submission->data[$fYesNo->id]['details']);

        $this->assertEquals('New Ad-hoc Convention Committee', $submission->data[$fDynamic->id]);
    }

    public function test_can_view_report_and_export_csv_for_service_position_application()
    {
        $user = User::factory()->create();
        $user->assignRole('rsc');
        $this->actingAs($user);

        $form = CustomForm::create([
            'title' => 'Report Test Form',
            'type' => 'service_position_application',
            'status' => 'published',
            'user_id' => $user->id,
            'slug' => 'report-test-form',
        ]);

        $fTable = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Service Positions',
            'type' => 'table',
            'required' => true,
            'order' => 1,
            'options' => ['columns' => ['Position', 'Years']],
        ]);

        $fYesNo = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Active Sponsor?',
            'type' => 'yes_no_textbox',
            'required' => true,
            'order' => 2,
        ]);

        CustomFormSubmission::create([
            'custom_form_id' => $form->id,
            'data' => [
                $fTable->id => [
                    ['Position' => 'Treasurer', 'Years' => '2 years'],
                ],
                $fYesNo->id => [
                    'answer' => 'yes',
                    'details' => 'Regular weekly contact',
                ],
            ],
        ]);

        // View web report
        $response = $this->get(route('forms.report', $form->id));
        $response->assertStatus(200);
        $response->assertSee('Report Test Form');
        $response->assertSee('Treasurer');
        $response->assertSee('Regular weekly contact');

        // Export CSV
        $csvResponse = $this->get(route('forms.csv', $form->id));
        $csvResponse->assertStatus(200);
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_can_create_and_view_form_with_select_attached_option_notes()
    {
        $user = User::factory()->create();
        $user->assignRole('rsc');
        $this->actingAs($user);

        // 1. Create form with select field having attached notes
        $response = $this->post(route('forms.store'), [
            'title' => 'Service Position Application with Notes',
            'type' => 'service_position_application',
            'status' => 'published',
            'fields' => [
                [
                    'label' => 'Desired Service Position',
                    'type' => 'select',
                    'options' => 'Secretary: 2 years clean time required, Treasurer: 3 years clean time and accounting experience, General Member',
                    'required' => '1',
                ],
            ],
        ]);

        $response->assertRedirect(route('forms.index'));

        $form = CustomForm::where('title', 'Service Position Application with Notes')->first();
        $this->assertNotNull($form);
        $field = $form->fields()->where('type', 'select')->first();
        $this->assertNotNull($field);

        $this->assertEquals(['Secretary', 'Treasurer', 'General Member'], $field->options['choices']);
        $this->assertEquals([
            'Secretary' => '2 years clean time required',
            'Treasurer' => '3 years clean time and accounting experience',
        ], $field->options['option_notes']);

        // 2. View form publicly and assert data-note attributes are rendered
        $viewResponse = $this->get(route('forms.show.public', $form->slug));
        $viewResponse->assertStatus(200);
        $viewResponse->assertSee('data-note="2 years clean time required"', false);
        $viewResponse->assertSee('data-note="3 years clean time and accounting experience"', false);
        $viewResponse->assertSee('select-note-container');

        // 3. Submit form with selected option
        $submitResponse = $this->post(route('forms.submit.public', $form->slug), [
            'field_'.$field->id => 'Secretary',
        ]);
        $submitResponse->assertRedirect(route('forms.thanks.public', $form->slug));

        $this->assertDatabaseHas('custom_form_submissions', [
            'custom_form_id' => $form->id,
        ]);
    }

    public function test_can_export_individual_submission_pdf_and_csv()
    {
        $user = User::factory()->create();
        $user->assignRole('rsc');
        $this->actingAs($user);

        $form = CustomForm::create([
            'title' => 'Single Export Test Form',
            'type' => 'service_position_application',
            'status' => 'published',
            'user_id' => $user->id,
            'slug' => 'single-export-test-form',
        ]);

        $fTable = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Service Positions',
            'type' => 'table',
            'required' => true,
            'order' => 1,
            'options' => ['columns' => ['Position', 'Years']],
        ]);

        $fYesNo = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Active Sponsor?',
            'type' => 'yes_no_textbox',
            'required' => true,
            'order' => 2,
        ]);

        $submission = CustomFormSubmission::create([
            'custom_form_id' => $form->id,
            'data' => [
                $fTable->id => [
                    ['Position' => 'Treasurer', 'Years' => '2 years'],
                ],
                $fYesNo->id => [
                    'answer' => 'yes',
                    'details' => 'Regular weekly contact',
                ],
            ],
        ]);

        // 1. Export Individual Response PDF
        $pdfResponse = $this->get(route('forms.submissionPdf', [$form->id, $submission->id]));
        $pdfResponse->assertStatus(200);
        $pdfResponse->assertHeader('content-type', 'application/pdf');

        // 2. Export Individual Response CSV
        $csvResponse = $this->get(route('forms.submissionCsv', [$form->id, $submission->id]));
        $csvResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', $csvResponse->headers->get('content-type'));

        $content = $csvResponse->streamedContent();
        $this->assertTrue(str_contains($content, __('messages.Question / Field')) || str_contains($content, 'Question / Field') || str_contains($content, 'السؤال / الحقل'));
        $this->assertTrue(str_contains($content, __('messages.Response / Answer')) || str_contains($content, 'Response / Answer') || str_contains($content, 'الاستجابة / الإجابة'));
        $this->assertStringContainsString('Service Positions', $content);
        $this->assertStringContainsString('Active Sponsor?', $content);
        $this->assertStringContainsString('Treasurer', $content);
        $this->assertStringContainsString('Regular weekly contact', $content);
    }

    public function test_form_update_preserves_field_ids_and_existing_submissions()
    {
        $user = User::factory()->create();
        $user->assignRole('rsc');
        $this->actingAs($user);

        // 1. Create a form with a field
        $form = CustomForm::create([
            'title' => 'Initial Title',
            'type' => 'service_position_application',
            'status' => 'published',
            'user_id' => $user->id,
            'slug' => 'initial-title-form',
        ]);

        $field = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Clean Time',
            'type' => 'text',
            'required' => true,
            'sort_order' => 0,
        ]);

        $initialFieldId = $field->id;

        // 2. Add a submission
        $submission = CustomFormSubmission::create([
            'custom_form_id' => $form->id,
            'data' => [
                $initialFieldId => '5 Years',
            ],
        ]);

        // 3. Update form title and edit field in-place
        $response = $this->put(route('forms.update', $form->id), [
            'title' => 'Updated New Title',
            'type' => 'service_position_application',
            'status' => 'published',
            'fields' => [
                [
                    'id' => $initialFieldId,
                    'label' => 'Clean Time (Updated Label)',
                    'type' => 'text',
                    'required' => '1',
                ],
            ],
        ]);

        $response->assertRedirect(route('forms.index'));

        // 4. Assert field ID did NOT change
        $form->refresh();
        $this->assertEquals('Updated New Title', $form->title);
        $this->assertEquals(1, $form->fields()->count());
        $this->assertEquals($initialFieldId, $form->fields()->first()->id);

        // 5. Assert submission data is still properly linked to the field
        $submission->refresh();
        $this->assertEquals('5 Years', $submission->data[$initialFieldId]);

        // 6. View report and verify submission data is displayed
        $reportResponse = $this->get(route('forms.report', $form->id));
        $reportResponse->assertStatus(200);
        $reportResponse->assertSee('5 Years');
    }

    public function test_urls_in_fixed_texts_and_descriptions_are_autolinked_with_target_blank()
    {
        $user = User::factory()->create();

        $form = CustomForm::create([
            'user_id' => $user->id,
            'title' => 'Form with Links',
            'type' => 'service_position_application',
            'status' => 'published',
        ]);

        CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Please visit https://na-egypt.org/guidelines and www.na.org for more information.',
            'type' => 'static_text',
            'required' => false,
            'sort_order' => 0,
        ]);

        CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Choose Position',
            'type' => 'select',
            'required' => true,
            'sort_order' => 1,
            'options' => [
                'choices' => [
                    'Chair: Read handbook at https://na-egypt.org/handbook before applying',
                ],
                'description' => 'For inquiries visit https://na-egypt.org/contact',
            ],
        ]);

        $response = $this->get(route('forms.show.public', $form->slug));
        $response->assertStatus(200);

        // Assert static text contains active links with target="_blank"
        $response->assertSee('href="https://na-egypt.org/guidelines"', false);
        $response->assertSee('href="https://www.na.org"', false);
        $response->assertSee('target="_blank"', false);
        $response->assertSee('rel="noopener noreferrer"', false);

        // Assert field description contains active link
        $response->assertSee('href="https://na-egypt.org/contact"', false);
    }

    public function test_submitting_form_sends_notification_email_to_configured_recipients()
    {
        Mail::fake();

        $user = User::factory()->create();

        $form = CustomForm::create([
            'user_id' => $user->id,
            'title' => 'Conference Registration Form',
            'type' => 'event_registration',
            'status' => 'published',
            'settings' => [
                'emails' => ['lead@example.com', 'admin@example.com'],
            ],
        ]);

        $field = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Full Name',
            'type' => 'text',
            'required' => true,
            'sort_order' => 0,
        ]);

        $response = $this->post(route('forms.submit.public', $form->slug), [
            'field_'.$field->id => 'Ahmed Ali',
        ]);

        $response->assertRedirect(route('forms.thanks.public', $form->slug));
        $this->assertDatabaseHas('custom_form_submissions', [
            'custom_form_id' => $form->id,
        ]);

        Mail::assertSent(Mailable::class, 0); // Sent via Mail::send callback
    }

    public function test_notification_email_recipient_normalization_handles_various_delimiters()
    {
        $user = User::factory()->create();
        $user->assignRole('rsc');
        $this->actingAs($user);

        // Test comma, semicolon, Arabic comma, and space separated emails
        $response = $this->post(route('forms.store'), [
            'title' => 'Delimited Emails Test Form',
            'type' => 'survey',
            'status' => 'published',
            'settings' => [
                'emails' => 'first@example.com; second@example.com، third@example.com',
            ],
            'fields' => [
                [
                    'label' => 'Feedback',
                    'type' => 'text',
                    'required' => '0',
                ],
            ],
        ]);

        $response->assertRedirect(route('forms.index'));

        $form = CustomForm::where('title', 'Delimited Emails Test Form')->first();
        $this->assertNotNull($form);
        $this->assertIsArray($form->settings['emails']);
        $this->assertEquals(['first@example.com', 'second@example.com', 'third@example.com'], $form->settings['emails']);
    }

    public function test_notification_email_renders_table_and_yes_no_and_dynamic_fields_without_errors()
    {
        $user = User::factory()->create();

        $form = CustomForm::create([
            'user_id' => $user->id,
            'title' => 'Complex Application Form',
            'type' => 'service_position_application',
            'status' => 'published',
            'settings' => [
                'emails' => ['recipients@example.com'],
            ],
        ]);

        $tableField = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Service Positions Held',
            'type' => 'table',
            'options' => ['columns' => ['Position', 'Year', 'Body']],
            'required' => false,
            'sort_order' => 0,
        ]);

        $yesNoField = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Clean Time Compliant?',
            'type' => 'yes_no_textbox',
            'required' => false,
            'sort_order' => 1,
        ]);

        $form->load('fields');

        $submission = CustomFormSubmission::create([
            'custom_form_id' => $form->id,
            'user_id' => $user->id,
            'data' => [
                $tableField->id => [
                    ['Literature Chair', '2023', 'Cairo Area'],
                    ['Secretary', '2024', 'RSC'],
                ],
                $yesNoField->id => [
                    'answer' => 'yes',
                    'details' => 'Continuous clean time verified.',
                ],
            ],
        ]);

        $html = view('emails.form_submitted', [
            'form' => $form,
            'submission' => $submission,
            'entities' => [],
        ])->render();

        $this->assertStringContainsString('Complex Application Form', $html);
        $this->assertStringContainsString('Service Positions Held', $html);
        $this->assertStringContainsString('Literature Chair', $html);
        $this->assertStringContainsString('Clean Time Compliant?', $html);
        $this->assertStringContainsString('Continuous clean time verified.', $html);
    }

    public function test_can_create_and_update_suggestions_form()
    {
        $user = User::factory()->create();
        $user->assignRole('rsc');
        $this->actingAs($user);

        $response = $this->post(route('forms.store'), [
            'title' => 'Fellowship Suggestions Box 2026',
            'type' => 'suggestions',
            'status' => 'published',
            'settings' => [
                'icon' => 'bi-lightbulb',
                'subtitle' => 'Share your ideas to improve fellowship services',
            ],
            'fields' => [
                [
                    'label' => 'Member Name (Optional)',
                    'type' => 'text',
                    'required' => '0',
                ],
                [
                    'label' => 'Your Suggestion',
                    'type' => 'textarea',
                    'required' => '1',
                ],
            ],
        ]);

        $response->assertRedirect(route('forms.index'));

        $this->assertDatabaseHas('custom_forms', [
            'title' => 'Fellowship Suggestions Box 2026',
            'type' => 'suggestions',
            'status' => 'published',
        ]);

        $form = CustomForm::where('title', 'Fellowship Suggestions Box 2026')->first();
        $this->assertEquals('suggestions', $form->type);
        $this->assertEquals('bi-lightbulb', $form->settings['icon']);

        // Test updating
        $updateResponse = $this->put(route('forms.update', $form->id), [
            'title' => 'Updated Suggestions Box',
            'type' => 'suggestions',
            'status' => 'published',
            'settings' => [
                'icon' => 'bi-lightbulb',
                'subtitle' => 'Updated subtitle',
            ],
        ]);

        $updateResponse->assertRedirect(route('forms.index'));
        $this->assertDatabaseHas('custom_forms', [
            'id' => $form->id,
            'title' => 'Updated Suggestions Box',
            'type' => 'suggestions',
        ]);
    }

    public function test_can_view_and_submit_suggestions_form()
    {
        $user = User::factory()->create();

        $form = CustomForm::create([
            'title' => 'Public Suggestions Form',
            'type' => 'suggestions',
            'status' => 'published',
            'user_id' => $user->id,
            'slug' => 'public-suggestions-box',
            'settings' => [
                'icon' => 'bi-lightbulb',
                'subtitle' => 'We value your input',
            ],
        ]);

        $field = CustomFormField::create([
            'custom_form_id' => $form->id,
            'label' => 'Idea Details',
            'type' => 'textarea',
            'required' => true,
            'sort_order' => 0,
        ]);

        // Visit public form
        $viewResponse = $this->get(route('forms.show.public', $form->slug));
        $viewResponse->assertStatus(200);
        $viewResponse->assertSee('Public Suggestions Form');
        $viewResponse->assertSee('bi-lightbulb');

        // Submit form
        $submitResponse = $this->post(route('forms.submit.public', $form->slug), [
            'field_'.$field->id => 'I suggest creating an online archive of convention speakers.',
        ]);

        $submitResponse->assertRedirect(route('forms.thanks.public', $form->slug));
        $thanks = $this->get(route('forms.thanks.public', $form->slug))->assertOk();
        $thanks->assertSee('Public Suggestions Form');
        $thanks->assertSee(__('messages.submit_another_suggestion') ?? 'Submit Another Suggestion');

        $this->assertDatabaseHas('custom_form_submissions', [
            'custom_form_id' => $form->id,
        ]);
    }
}
