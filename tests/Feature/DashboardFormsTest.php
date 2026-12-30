<?php

namespace Tests\Feature;

use App\Models\CommitteeReport;
use App\Models\CustomForm;
use App\Models\Day;
use App\Models\ServiceBody;
use App\Models\ServiceBodyAgenda;
use App\Models\ServiceCommittee;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

class DashboardFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);

        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']));
        $this->actingAs($admin);
        app()->setLocale('ar');
    }

    public function test_no_dashboard_page_uses_the_browsers_own_confirm_window(): void
    {
        $offenders = collect(File::allFiles(resource_path('views')))
            ->merge(File::allFiles(resource_path('js/components')))
            ->reject(fn (SplFileInfo $file) => str_starts_with($file->getRelativePathname(), 'frontend/')
                || $file->getFilename() === 'confirm-guard.blade.php')
            ->filter(fn (SplFileInfo $file) => preg_match('/(?<![\w.])(window\.)?confirm\(/', $file->getContents()) === 1)
            ->map->getRelativePathname()->values()->all();

        $this->assertSame([], $offenders, 'Use data-confirm="…" or window.naConfirm() instead of confirm().');
    }

    public function test_the_report_list_asks_before_sending_and_deleting(): void
    {
        $this->report('draft');
        $this->report('submitted');
        $page = $this->page(route('committee-reports.index'));

        $this->assertStringContainsString('dataset.confirm', $page->head->textContent, 'The guard has to be there before the page is.');

        $forms = $page->querySelectorAll('main form[data-confirm]');
        $this->assertGreaterThanOrEqual(3, $forms->length);
        foreach ($forms as $form) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $form->getAttribute('data-confirm'));
            $deletes = $form->querySelector('input[value="DELETE"]') !== null;
            $this->assertSame($deletes ? null : 'info', $form->getAttribute('data-confirm-tone'));
        }
    }

    #[DataProvider('cardLists')]
    public function test_every_value_on_a_phone_card_has_its_column_name(string $route): void
    {
        $this->report('draft');
        ServiceBodyAgenda::create([
            'service_body_id' => $this->serviceBody()->id, 'agenda_date' => now(), 'meeting_date' => now(), 'status' => 'draft', 'body' => [],
        ]);
        CustomForm::create(['title' => 'استبيان', 'type' => 'survey', 'status' => 'unpublished', 'user_id' => auth()->id()]);
        $page = $this->page(route($route));

        $headings = $page->querySelectorAll('table.na-cards thead th');
        $cells = $page->querySelectorAll('table.na-cards tbody tr:first-child td');
        $this->assertGreaterThan(4, $cells->length);
        $this->assertSame($headings->length, $cells->length);
        foreach ($cells as $i => $cell) {
            $named = $cell->hasAttribute('data-label') || $cell->classList->contains('na-cards-title') || $cell->classList->contains('na-cards-actions');
            $this->assertTrue($named, 'No name for: '.trim($cell->textContent));
            $heading = trim($headings->item($i)->textContent);
            if ($cell->hasAttribute('data-label') && ! $cell->querySelector('input')) {
                $this->assertSame($heading, $cell->getAttribute('data-label'));
            }
            $this->assertStringNotContainsString('messages.', $cell->textContent);
        }
    }

    public static function cardLists(): array
    {
        return ['reports' => ['committee-reports.index'], 'agendas' => ['service-body-agendas.index'], 'forms' => ['forms.index']];
    }

    #[DataProvider('formPages')]
    public function test_shared_fields_have_their_own_id_and_label(string $route): void
    {
        $page = $this->page(route($route));

        $ids = array_map(fn (Element $element) => $element->id, iterator_to_array($page->querySelectorAll('main [id]')));
        $this->assertSame([], array_keys(array_filter(array_count_values($ids), fn (int $count) => $count > 1)));

        $labels = $page->querySelectorAll('main label[for]');
        $this->assertGreaterThan(0, $labels->length);
        foreach ($labels as $label) {
            $field = $page->getElementById($label->getAttribute('for'));
            $this->assertNotNull($field, 'No field for the label '.trim($label->textContent));
            $this->assertContains($field->localName, ['input', 'select', 'textarea']);
        }
    }

    public static function formPages(): array
    {
        return ['city' => ['city.create'], 'topic' => ['topic.create'], 'neighborhood' => ['neighborhood.create'],
            'committee' => ['serviceCommittee.create'], 'online group' => ['direct-online-group.create']];
    }

    #[DataProvider('longForms')]
    public function test_long_forms_warn_before_unsaved_work_is_lost(string $view): void
    {
        $source = File::get(resource_path("views/{$view}.blade.php"));

        $this->assertSame(1, substr_count($source, '<form data-warn-unsaved '));
        // form.submit() skips the submit event, so saving would look like leaving.
        $this->assertDoesNotMatchRegularExpression("/(reportForm|agendaForm|workgroupForm|countForm)'?\)?\.submit\(\)/", $source);
    }

    public static function longForms(): array
    {
        return array_map(fn (string $view) => [$view], ['reports/create', 'reports/edit', 'service-body-agendas/create',
            'service-body-agendas/edit', 'agenda/create', 'forms/create', 'forms/edit', 'meeting/create', 'meeting/edit',
            'workgroups/create', 'workgroups/edit', 'change-requests/create', 'store/stocktaking/count']);
    }

    public function test_a_buttons_question_belongs_to_the_form_it_sends(): void
    {
        $user = User::factory()->create();
        $page = $this->page(route('users.edit', $user));

        $button = $page->querySelector('button[data-confirm]');
        $this->assertSame('submit', $button->getAttribute('type'));
        $form = $page->getElementById($button->getAttribute('form'));
        $this->assertSame(route('users.impersonate', $user), $form->getAttribute('action'));
    }

    public function test_a_textarea_shows_exactly_the_saved_text(): void
    {
        $this->withViewErrors([]);

        foreach (['<x-forms.textarea name="note" label="Note" value="a & b" />', "<x-forms.textarea name=\"note\" label=\"Note\">\n  {{ 'a & b' }}\n</x-forms.textarea>"] as $blade) {
            $this->blade($blade)->assertSee('>a &amp; b</textarea>', false);
        }
    }

    private function page(string $url): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
    }

    private function serviceBody(): ServiceBody
    {
        $day = Day::firstOrCreate(['en_name' => 'Friday'], ['ar_name' => 'الجمعة']);

        return ServiceBody::firstOrCreate(['en_name' => 'Area'], ['ar_name' => 'منطقة', 'description' => 'Desc', 'type' => 'rsc', 'day_id' => $day->id,
            'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'Cairo']);
    }

    private function report(string $status): CommitteeReport
    {
        $committee = ServiceCommittee::firstOrCreate(['email' => 'pr@example.test'], ['ar_name' => 'لجنة', 'en_name' => 'PR', 'user_id' => auth()->id()]);

        return CommitteeReport::create(['service_committee_id' => $committee->id, 'status' => $status, 'meeting_date' => now(),
            'meeting_day_description' => 'الجمعة', 'report_date' => now(), 'body' => json_encode([])]);
    }
}
