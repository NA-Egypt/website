<?php

namespace Tests\Feature;

use App\Models\CustomForm;
use App\Models\CustomFormField;
use App\Models\CustomFormSubmission;
use App\Models\ServiceCommittee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pins the exact report charts and CSV exports for a form that uses every
 * field type, in both languages. Snapshots live in snapshots/custom-form-report/.
 * To accept an intended change, delete the snapshot file and run the test once.
 */
class CustomFormReportSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT_DIR = __DIR__.'/snapshots/custom-form-report';

    private CustomForm $form;

    private CustomFormSubmission $submission;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        $rsc = Role::firstOrCreate(['name' => 'rsc', 'guard_name' => 'web']);
        $rsc->givePermissionTo(Permission::firstOrCreate(['name' => 'manage own forms', 'guard_name' => 'web']));

        $this->travelTo(Carbon::parse('2026-12-21 10:00:00'));

        $user = User::factory()->create(['name' => 'Report Owner']);
        $user->assignRole('rsc');
        $this->actingAs($user);

        $committee = ServiceCommittee::create([
            'ar_name' => 'لجنة العلاقات العامة', 'en_name' => 'Public Relations',
            'email' => 'pr@example.test', 'ar_address' => 'العنوان', 'en_address' => 'Address',
            'location' => 'https://maps.google.com', 'chairman_name' => 'Name', 'chairman_phone' => '123',
        ]);

        $this->form = CustomForm::create([
            'title' => 'Snapshot / Form: كل الحقول',
            'type' => 'survey',
            'status' => 'published',
            'user_id' => $user->id,
            'slug' => 'snapshot-form',
        ]);

        $field = fn (int $order, string $type, string $label, array $options = []) => CustomFormField::create([
            'custom_form_id' => $this->form->id, 'label' => $label, 'type' => $type,
            'required' => false, 'options' => $options, 'sort_order' => $order,
        ]);

        $f = [
            'header' => $field(0, 'section_header', 'About you'),
            'static' => $field(1, 'static_text', 'Read this'),
            'text' => $field(2, 'text', 'Name'),
            'select' => $field(3, 'select', 'Area', ['choices' => ['Cairo', 'Giza', 'Alex'], 'placeholder' => 'Pick']),
            'checkbox' => $field(4, 'checkbox', 'Days', ['choices' => ['Mon', 'Tue']]),
            'date' => $field(5, 'date', 'Clean date'),
            'yesno' => $field(6, 'yes_no_textbox', 'Sponsor?'),
            'table' => $field(7, 'table', 'Positions', ['columns' => ['Position', 'Years']]),
            'committee' => $field(8, 'committees', 'Committee'),
        ];

        $answers = [
            [$f['text']->id => 'Ali', $f['select']->id => 'Cairo', $f['checkbox']->id => ['Mon', 'Tue'],
                $f['date']->id => '2026-12-01', $f['yesno']->id => ['answer' => 'yes', 'details' => 'Weekly'],
                $f['table']->id => [['Position' => 'GSR', 'Years' => '2']], $f['committee']->id => (string) $committee->id],
            [$f['text']->id => 'Mona', $f['select']->id => 'Cairo', $f['checkbox']->id => ['Tue'],
                $f['date']->id => '2019-03-15', $f['yesno']->id => ['answer' => 'no', 'details' => ''],
                $f['committee']->id => '999'],
            [$f['select']->id => 'Other', $f['date']->id => '2027-05-01', $f['yesno']->id => 'yes'],
            [],
        ];

        foreach ($answers as $i => $data) {
            $this->travelTo(Carbon::parse('2026-12-21 10:00:00')->addMinutes($i));
            $this->submission = CustomFormSubmission::create([
                'custom_form_id' => $this->form->id,
                'user_id' => $i === 0 ? $user->id : null,
                'data' => $data,
            ]);
        }
        $this->submission = CustomFormSubmission::where('custom_form_id', $this->form->id)->orderBy('id')->first();
        $this->travelTo(Carbon::parse('2026-12-21 10:00:00'));
    }

    public static function locales(): array
    {
        return ['english' => ['en'], 'arabic' => ['ar']];
    }

    #[DataProvider('locales')]
    public function test_report_chart_data(string $locale): void
    {
        app()->setLocale($locale);

        $chartData = $this->get(route('forms.report', $this->form->id))->assertOk()->viewData('chartData');

        $this->assertMatchesSnapshot("chart-data.{$locale}.json", json_encode($chartData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    #[DataProvider('locales')]
    public function test_all_submissions_csv(string $locale): void
    {
        app()->setLocale($locale);

        $response = $this->get(route('forms.csv', $this->form->id))->assertOk();

        $this->assertMatchesSnapshot("submissions.{$locale}.csv", $response->streamedContent());
        $this->assertMatchesSnapshot('submissions.headers.txt', $this->headerSummary($response->headers->all()));
    }

    #[DataProvider('locales')]
    public function test_single_submission_csv(string $locale): void
    {
        app()->setLocale($locale);

        $response = $this->get(route('forms.submissionCsv', [$this->form->id, $this->submission->id]))->assertOk();

        $this->assertMatchesSnapshot("submission.{$locale}.csv", $response->streamedContent());
        $this->assertMatchesSnapshot('submission.headers.txt', $this->headerSummary($response->headers->all()));
    }

    private function headerSummary(array $headers): string
    {
        return 'content-type: '.implode(',', $headers['content-type'])."\n"
            .'content-disposition: '.implode(',', $headers['content-disposition'])."\n";
    }

    private function assertMatchesSnapshot(string $name, string $actual): void
    {
        $path = self::SNAPSHOT_DIR.'/'.$name;
        if (! file_exists($path)) {
            @mkdir(self::SNAPSHOT_DIR, 0775, true);
            file_put_contents($path, $actual);
            $this->markTestIncomplete("Snapshot {$name} was created; run the test again.");
        }

        $this->assertSame(file_get_contents($path), $actual, "Output differs from snapshot {$name}");
    }
}
