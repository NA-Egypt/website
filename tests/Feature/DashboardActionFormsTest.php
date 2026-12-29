<?php

namespace Tests\Feature;

use App\Models\CommitteeReport;
use App\Models\Day;
use App\Models\ServiceBody;
use App\Models\ServiceBodyAgenda;
use App\Models\ServiceBodyAgendaAttachment;
use App\Models\ServiceCommittee;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * HTML forbids a form inside a form: browsers drop the inner one, so its button
 * submits the outer form or nothing. These tests parse the page the way a
 * browser does, then submit the form each button really belongs to.
 */
class DashboardActionFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('storagebox');
        Queue::fake();
        Mail::fake();

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'rsc', 'guard_name' => 'web']);
    }

    public function test_saving_a_draft_agenda_with_attachments_updates_it(): void
    {
        $this->actingAsRole('super admin');
        $agenda = $this->agendaWithAttachments(2);
        $page = $this->page(route('service-body-agendas.edit', $agenda->id));

        foreach (['saveDraftBtn', 'approveSendBtn'] as $button) {
            $form = $this->formOf($page, $page->getElementById($button));
            $this->assertSame(route('service-body-agendas.update', $agenda->id), $form->getAttribute('action'));
            $this->assertSame(['PUT'], $this->values($form, '_method'));
        }

        $this->submit($this->formOf($page, $page->getElementById('saveDraftBtn')), [
            'sections' => [['headline' => 'New headline', 'content' => 'New content']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('service-body-agendas.index'));

        $agenda = ServiceBodyAgenda::findOrFail($agenda->id);
        $this->assertSame('New headline', $agenda->body[0]['headline']);
        $this->assertSame(2, $agenda->attachments()->count());
    }

    public function test_each_agenda_attachment_can_be_deleted_on_its_own(): void
    {
        $this->actingAsRole('super admin');
        $agenda = $this->agendaWithAttachments(2);
        $page = $this->page(route('service-body-agendas.edit', $agenda->id));
        [$first, $second] = $agenda->attachments()->orderBy('id')->get()->all();

        foreach ([$first, $second] as $attachment) {
            $this->assertNotNull($page->getElementById('delete-attachment-form-'.$attachment->id));
        }

        $this->submit($page->getElementById('delete-attachment-form-'.$first->id))->assertRedirect();

        $this->assertSame([$second->id], $agenda->attachments()->pluck('id')->all());
        $this->assertNotNull(ServiceBodyAgenda::find($agenda->id));
    }

    public function test_rsc_can_approve_every_report_from_the_list(): void
    {
        $this->actingAsRole('rsc');
        $reports = [$this->report('submitted'), $this->report('submitted')];
        $page = $this->page(route('committee-reports.index'));

        foreach ($reports as $report) {
            $this->submit($this->rowForm($page, 'committee-reports.approveAndSend', $report));
            $this->assertSame('approved', $report->fresh()->status);
        }
    }

    public function test_super_admin_can_send_and_delete_drafts_from_the_list(): void
    {
        $this->actingAsRole('super admin');
        $sent = $this->report('draft');
        $deleted = $this->report('draft');
        $page = $this->page(route('committee-reports.index', ['status' => 'draft']));

        $this->submit($this->rowForm($page, 'committee-reports.send', $sent));
        $this->submit($this->rowForm($page, 'committee-reports.destroy', $deleted));

        $this->assertSame('submitted', $sent->fresh()->status);
        $this->assertNull(CommitteeReport::find($deleted->id));
    }

    public function test_deleting_a_workgroup_draft_from_the_list_works(): void
    {
        $this->actingAsRole('super admin');
        $draft = $this->report('draft', $this->committee(['parent_id' => $this->committee()->id]));
        $page = $this->page(route('committee-reports.index', ['tab' => 'workgroups']));

        $this->submit($this->rowForm($page, 'committee-reports.destroy', $draft));

        $this->assertNull(CommitteeReport::find($draft->id));
    }

    public function test_every_ticked_report_belongs_to_the_pdf_export(): void
    {
        $this->actingAsRole('super admin');
        $this->report('draft');
        $this->report('submitted');
        $page = $this->page(route('committee-reports.index'));
        $boxes = iterator_to_array($page->querySelectorAll('input[name="report_ids[]"]'));

        $this->assertCount(2, $boxes);
        foreach ($boxes as $box) {
            $form = $this->formOf($page, $box);
            $this->assertSame(route('committee-reports.exportPdf'), $form->getAttribute('action'));
            $this->assertSame([], $this->values($form, '_method'));
            $this->assertNotNull($form->querySelector('button[type="submit"]'));
        }
    }

    private function actingAsRole(string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);
    }

    private function committee(array $attributes = []): ServiceCommittee
    {
        return ServiceCommittee::create($attributes + [
            'ar_name' => 'لجنة تجريبية', 'en_name' => 'Test Committee', 'status' => 'active',
        ]);
    }

    private function report(string $status, ?ServiceCommittee $committee = null): CommitteeReport
    {
        return CommitteeReport::create([
            'service_committee_id' => ($committee ?? $this->committee())->id,
            'meeting_date' => now()->toDateString(),
            'meeting_day_description' => 'Test day',
            'body' => 'Content',
            'status' => $status,
        ]);
    }

    private function agendaWithAttachments(int $count): ServiceBodyAgenda
    {
        $day = Day::first() ?? Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);
        $body = ServiceBody::create([
            'ar_name' => 'منطقة تجريبية', 'en_name' => 'Test Area', 'description' => 'Desc', 'type' => 'rsc',
            'day_id' => $day->id, 'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00',
            'location' => 'Cairo',
        ]);
        $agenda = ServiceBodyAgenda::create([
            'service_body_id' => $body->id,
            'agenda_date' => now()->toDateString(),
            'meeting_date' => now()->toDateString(),
            'status' => 'draft',
            'body' => [['headline' => 'Old headline', 'content' => 'Old content']],
        ]);

        for ($i = 1; $i <= $count; $i++) {
            ServiceBodyAgendaAttachment::create([
                'service_body_agenda_id' => $agenda->id,
                'file_path' => "agenda_attachments/$i.pdf",
                'original_name' => "$i.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => 10,
            ]);
        }

        return $agenda;
    }

    private function page(string $url): HTMLDocument
    {
        return HTMLDocument::createFromString($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
    }

    /** The form a browser would submit for this button or field. */
    private function formOf(HTMLDocument $page, ?Element $control): Element
    {
        $this->assertNotNull($control, 'The control is missing from the page.');
        $form = $control->hasAttribute('form')
            ? $page->getElementById($control->getAttribute('form'))
            : $control->closest('form');
        $this->assertNotNull($form, 'The control belongs to no form, so using it does nothing.');

        return $form;
    }

    private function rowForm(HTMLDocument $page, string $route, CommitteeReport $report): Element
    {
        foreach ($page->querySelectorAll('td form') as $form) {
            $isDelete = $this->values($form, '_method') === ['DELETE'];
            if ($form->getAttribute('action') === route($route, $report->id) && $isDelete === ($route === 'committee-reports.destroy')) {
                $this->assertNotNull($form->querySelector('button'));

                return $form;
            }
        }

        $this->fail("No working $route form in the row of report {$report->id}.");
    }

    /** @return list<string> */
    private function values(Element $form, string $name): array
    {
        $values = [];
        foreach ($form->querySelectorAll('input[name="'.$name.'"]') as $input) {
            $values[] = $input->getAttribute('value') ?? '';
        }

        return $values;
    }

    private function submit(Element $form, array $extra = []): TestResponse
    {
        $data = [];
        foreach ($form->querySelectorAll('input[name], select[name]') as $field) {
            $name = $field->getAttribute('name');
            if (str_contains($name, '[') || in_array($field->getAttribute('type'), ['checkbox', 'file'], true)) {
                continue;
            }
            $data[$name] = $field->tagName === 'SELECT'
                ? $field->querySelector('option[selected]')?->getAttribute('value')
                : $field->getAttribute('value');
        }

        return $this->post($form->getAttribute('action'), $extra + $data);
    }
}
