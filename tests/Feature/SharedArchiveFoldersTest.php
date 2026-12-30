<?php

namespace Tests\Feature;

use App\Models\CommitteeReport;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Services\ReportArchiver;
use App\Services\SharedArchiveFolders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class SharedArchiveFoldersTest extends TestCase
{
    use RefreshDatabase;

    private const FILES = [
        'Shared/a.pdf',
        'Shared/Deep/b.pdf',
        'Shared Not/c.pdf',
        'Private/d.pdf',
        'Private/Open/e.pdf',
    ];

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        foreach (['super admin', 'rsc', 'gsr', 'ServiceBody'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        // Same layout as production: the disk root itself is the "Archives" folder.
        $this->base = storage_path('framework/testing/shared-archive');
        File::deleteDirectory($this->base);
        Storage::set('storagebox', Storage::build(['driver' => 'local', 'root' => $this->base.'/Archives', 'throw' => true]));
        foreach (self::FILES as $file) {
            Storage::disk('storagebox')->put($file, 'content');
        }

        config([
            'services.onedrive.enabled' => false,
            'services.onedrive.archive_shared_only' => true,
            'services.onedrive.remote' => 'onedrive',
            'services.onedrive.remote_path' => '',
            'services.onedrive.rclone_config' => $this->base.'/rclone.conf',
        ]);
        $this->writeSignIn(now()->addHour()->toIso8601String());
        $this->artisan('storagebox:cache-archives')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);
        parent::tearDown();
    }

    private function writeSignIn(string $expiry): void
    {
        file_put_contents($this->base.'/rclone.conf', "[other]\ntoken = {}\n[onedrive]\ntype = onedrive\ntoken = "
            .json_encode(['access_token' => 'secret-token', 'expiry' => $expiry])."\ndrive_id = d1\n");
    }

    /** @param  list<string>|null  $folders */
    private function share(?array $folders): void
    {
        $folders === null
            ? Cache::forget(SharedArchiveFolders::CACHE_KEY)
            : Cache::forever(SharedArchiveFolders::CACHE_KEY, ['folders' => $folders]);
    }

    private function user(?string $role = null): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    /** @return list<string> */
    private function shownPaths(TestResponse $response): array
    {
        $paths = [];
        $walk = function (array $nodes) use (&$walk, &$paths) {
            foreach ($nodes as $node) {
                $paths[] = $node['path'];
                $walk($node['children'] ?? []);
            }
        };
        $walk($response->assertOk()->viewData('archiveTree'));
        sort($paths);

        return $paths;
    }

    /** @return list<string> */
    private function zipNames(TestResponse $response): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->assertOk()->baseResponse->getFile()->getPathname()));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($names);

        return $names;
    }

    private function report(string $committee, string $date): CommitteeReport
    {
        $user = $this->user();

        return CommitteeReport::create([
            'service_committee_id' => ServiceCommittee::create([
                'ar_name' => $committee, 'en_name' => $committee, 'email' => $user->email, 'user_id' => $user->id,
                'ar_address' => 'a', 'en_address' => 'a', 'location' => 'https://maps.google.com',
                'chairman_name' => 'n', 'chairman_phone' => '1',
            ])->id,
            'meeting_date' => $date,
            'meeting_day_description' => 'Day',
            'body' => 'Body',
            'status' => 'approved',
        ]);
    }

    public function test_archive_shows_only_shared_folders_and_the_way_to_them(): void
    {
        $this->share(['Shared', 'Private/Open']);

        foreach (['rsc', null] as $role) {
            $paths = $this->shownPaths($this->actingAs($this->user($role))->get(route('committee-reports.archive')));
            $this->assertSame([
                'Archives/Private', 'Archives/Private/Open', 'Archives/Private/Open/e.pdf',
                'Archives/Shared', 'Archives/Shared/Deep', 'Archives/Shared/Deep/b.pdf', 'Archives/Shared/a.pdf',
            ], $paths);
        }
    }

    public function test_search_does_not_find_files_outside_shared_folders(): void
    {
        $this->share(['Shared']);
        $this->actingAs($this->user());

        $this->assertSame([], $this->shownPaths($this->get(route('committee-reports.archive', ['search' => 'd.pdf']))));
        $this->assertContains('Archives/Shared/a.pdf', $this->shownPaths($this->get(route('committee-reports.archive', ['search' => 'a.pdf']))));
    }

    public function test_setting_off_shows_everything(): void
    {
        config(['services.onedrive.archive_shared_only' => false]);
        $this->actingAs($this->user());

        $response = $this->get(route('committee-reports.archive'))->assertDontSee(__('messages.archive_shared_unavailable'));
        $paths = $this->shownPaths($response);
        foreach (self::FILES as $file) {
            $this->assertContains('Archives/'.$file, $paths);
        }
        $this->get(route('committee-reports.downloadStorageboxFile', ['file' => Crypt::encryptString('Private/d.pdf')]))->assertOk();
    }

    public function test_nothing_is_shown_before_the_first_check(): void
    {
        $this->share(null);
        $response = $this->actingAs($this->user())->get(route('committee-reports.archive'));

        $this->assertSame([], $this->shownPaths($response));
        $response->assertSee(__('messages.archive_shared_unavailable'));
    }

    public function test_database_reports_follow_their_folder(): void
    {
        $report = $this->report('Demo', '2026-05-20');
        $folder = app(ReportArchiver::class)->resolveBaseFolder($report->meeting_date, 'Demo');
        $this->actingAs($this->user());

        $this->share(['Shared']);
        $this->assertNotContains($folder, $this->shownPaths($this->get(route('committee-reports.archive'))));

        $this->share([substr(dirname($folder), strlen('Archives/'))]);
        $this->assertContains($folder, $this->shownPaths($this->get(route('committee-reports.archive'))));
    }

    public function test_direct_links_work_only_for_shared_files_and_the_agenda_archive(): void
    {
        $this->share(['Shared']);
        $this->actingAs($this->user());
        $get = fn (string $path) => $this->get(route('committee-reports.downloadStorageboxFile', ['file' => Crypt::encryptString($path)]));

        $get('Shared/Deep/b.pdf')->assertOk();
        $get('Private/d.pdf')->assertForbidden();
        $get('Shared Not/c.pdf')->assertForbidden();
        $get('Shared/../Private/d.pdf')->assertForbidden();
        $get(SharedArchiveFolders::AGENDA_LINK_PREFIX.'Private/d.pdf')->assertOk();
        $this->get(route('committee-reports.downloadStorageboxFile', ['file' => 'agenda:Private/d.pdf']))->assertForbidden();
    }

    public function test_agenda_archive_links_still_download(): void
    {
        $this->share([]);
        $this->actingAs($this->user('rsc'));

        $response = $this->get(route('service-body-agendas.archive'))->assertOk();
        preg_match_all('/eyJpdiI6[A-Za-z0-9+\/=]+/', str_replace('\\/', '/', html_entity_decode($response->getContent())), $tokens);
        $this->assertNotEmpty($tokens[0]);
        foreach ($tokens[0] as $token) {
            $this->get(route('committee-reports.downloadStorageboxFile', ['file' => $token]))->assertOk();
        }
    }

    public function test_zip_contains_only_shared_files(): void
    {
        $this->share(['Shared', 'Private/Open']);
        $this->actingAs($this->user());
        $url = route('committee-reports.archive.downloadZip');

        $this->assertSame(['Private/Open/e.pdf'], $this->zipNames($this->post($url, ['folder_path' => 'Archives/Private'])));
        $this->post($url, ['folder_path' => 'Archives/Shared Not'])->assertForbidden();
        $this->assertSame(['a.pdf'], $this->zipNames($this->post($url, [
            'paths' => ['Archives/Shared/a.pdf', 'Archives/Private/d.pdf', 'Archives/Shared Not'],
        ])));
    }

    public function test_zip_leaves_out_reports_not_released_to_the_user(): void
    {
        config(['services.onedrive.archive_shared_only' => false]);
        $report = $this->report('Demo', now()->toDateString());
        $attachment = $report->attachments()->create(['file_path' => 'x.pdf', 'original_name' => 'x.pdf', 'file_size' => 1, 'mime_type' => 'application/pdf']);
        $pdf = app(ReportArchiver::class)->getExpectedPdfFilename($report);
        $attached = "attachment_{$attachment->id}_x.pdf";
        Storage::disk('storagebox')->put('Shared/Deep/'.$pdf, 'x');
        Storage::disk('storagebox')->put('Shared/Deep/'.$attached, 'x');
        $url = route('committee-reports.archive.downloadZip');

        $this->actingAs($this->user('gsr'));
        $this->assertSame(['Deep/b.pdf'], $this->zipNames($this->post($url, ['folder_path' => 'Archives/Shared/Deep'])));
        $this->assertSame(['README.txt'], $this->zipNames($this->post($url, ['paths' => ['Archives/Shared/Deep/'.$pdf]])));

        $this->actingAs($this->user('rsc'));
        $this->assertCount(3, $this->zipNames($this->post($url, ['folder_path' => 'Archives/Shared/Deep'])));
    }

    public function test_rsc_can_change_only_what_is_in_shared_folders(): void
    {
        $this->share(['Shared']);
        $this->actingAs($this->user('rsc'));
        $disk = Storage::disk('storagebox');

        $this->postJson(route('committee-reports.archive.createFolder'), ['parent_path' => 'Archives', 'folder_name' => 'New'])->assertForbidden();
        $this->post(route('committee-reports.archive.createFolder'), ['parent_path' => 'Archives', 'folder_name' => 'New'])
            ->assertRedirect(route('committee-reports.archive'))->assertSessionHas('error');
        $this->postJson(route('committee-reports.archive.upload'), [
            'target_path' => 'Archives/Private', 'files' => [UploadedFile::fake()->create('n.pdf', 1, 'application/pdf')],
        ])->assertForbidden();
        $this->postJson(route('committee-reports.archive.rename'), ['path' => 'Archives/Shared', 'new_name' => 'Other'])->assertForbidden();
        $this->deleteJson(route('committee-reports.archive.delete'), ['path' => 'Archives/Private/d.pdf'])->assertForbidden();

        $this->assertFalse($disk->exists('New'));
        $this->assertFalse($disk->exists('Private/n.pdf'));
        $this->assertTrue($disk->exists('Shared/a.pdf'));
        $this->assertTrue($disk->exists('Private/d.pdf'));

        $this->postJson(route('committee-reports.archive.createFolder'), ['parent_path' => 'Archives/Shared', 'folder_name' => 'New'])->assertOk();
        $this->assertTrue($disk->exists('Shared/New'));
    }

    public function test_check_finds_shared_and_nested_folders_without_writing_the_sign_in(): void
    {
        $folder = fn (string $id, string $name, bool $shared = false) => ['id' => $id, 'name' => $name, 'folder' => []]
            + ($shared ? ['shared' => ['scope' => 'users']] : []);
        $graph = 'https://graph.microsoft.com/v1.0/drives/d1';
        Http::fake([
            $graph.'/root/children?*' => Http::response(['value' => [
                $folder('1', 'Shared', true), $folder('2', 'Archives', true), $folder('3', 'Documents', true),
                ['id' => '9', 'name' => 'file.pdf', 'shared' => ['scope' => 'users']],
            ], '@odata.nextLink' => $graph.'/page2']),
            $graph.'/page2' => Http::response(['value' => [$folder('4', 'Private'), $folder('5', 'Shared Not')]]),
            $graph.'/items/4/children?*' => Http::response(['value' => [$folder('6', 'Open', true)]]),
            $graph.'/items/5/children?*' => Http::response(['value' => []]),
            $graph.'/items/1/permissions' => Http::response(['value' => [['roles' => ['owner']], ['roles' => ['read'], 'link' => ['scope' => 'anonymous']]]]),
            $graph.'/items/6/permissions' => Http::response(['value' => [['roles' => ['read']]]]),
        ]);
        $signIn = file_get_contents($this->base.'/rclone.conf');

        $this->artisan('onedrive:refresh-shared-folders --details')
            ->expectsOutputToContain('Shared [anyone with the link]')
            ->expectsOutputToContain('Private/Open [specific people]')
            ->expectsOutputToContain('Documents')
            ->assertSuccessful();

        $this->assertSame(['Private/Open', 'Shared'], Cache::get(SharedArchiveFolders::CACHE_KEY)['folders']);
        $this->assertSame($signIn, file_get_contents($this->base.'/rclone.conf'));
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer secret-token'));
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_failed_checks_keep_the_last_good_list(): void
    {
        $this->share(['Shared']);

        Http::fake(['*/root/children?*' => Http::sequence()
            ->push(['value' => [], '@odata.nextLink' => 'https://evil.example/next'])
            ->push([], 500)]);
        $this->artisan('onedrive:refresh-shared-folders')->assertFailed();
        $this->artisan('onedrive:refresh-shared-folders')->assertFailed();
        Http::assertSentCount(2);

        $this->writeSignIn('2020-01-01T00:00:00.123456789Z');
        $this->artisan('onedrive:refresh-shared-folders')->assertFailed();
        Http::assertSentCount(2);

        $this->assertSame(['Shared'], Cache::get(SharedArchiveFolders::CACHE_KEY)['folders']);
    }
}
