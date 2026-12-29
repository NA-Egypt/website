<?php

namespace App\Services;

use App\Models\ChangeRequest;
use App\Models\CommitteeReport;
use App\Models\Group;
use App\Models\InventorySlip;
use App\Models\LiteratureRequest;
use App\Models\ServiceBodyAgenda;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Services\LiteratureRequests\LiteratureRequestAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * What is waiting for this person right now, read from the records themselves:
 * a task disappears when the work is done, and nothing is stored or emailed.
 * Only list work the person is allowed to finish, linked to where they finish it.
 *
 * @phpstan-type Task array{key: string, icon: string, count: int, url: string, since: ?CarbonInterface}
 */
final class MyTasks
{
    /** @var list<Task> */
    private array $tasks = [];

    private function __construct(private readonly User $user) {}

    /** @return list<Task> */
    public static function for(User $user): array
    {
        $list = new self($user);
        $list->whatsApp();
        $list->approvals();
        $list->ownCommittee();
        $list->ownServiceBody();
        $list->ownGroup();
        $list->literatureCommittee();
        $list->changeRequests();

        return $list->tasks;
    }

    private function whatsApp(): void
    {
        if (! $this->user->can('reply whatsapp messages')) {
            return;
        }

        $this->add('whatsapp_waiting', 'whatsapp', WhatsAppConversation::query()
            ->where('is_live_agent_mode', true)
            ->where('live_agent_until', '>', now())
            ->whereHas('messages', fn ($q) => $q->where('direction', 'incoming')->where('status', 'received')),
            fn () => route('whatsapp.inbox', ['filter' => 'live']), 'last_interaction_at');
    }

    /** Approving reports and service body agendas belongs to the RSC (and super admins). */
    private function approvals(): void
    {
        if (! $this->user->hasRole(['super admin', 'rsc'])) {
            return;
        }

        $this->add('sb_agendas_approve', 'journal-check', ServiceBodyAgenda::query()->where('status', 'submitted'),
            fn (?int $id) => $id ? route('service-body-agendas.show', $id) : route('service-body-agendas.index'));
        $this->add('reports_approve', 'file-earmark-check', CommitteeReport::query()->committeesOnly()->where('status', 'submitted'),
            fn (?int $id) => $id ? route('committee-reports.show', $id) : route('committee-reports.index'));
    }

    private function ownCommittee(): void
    {
        // For these roles the reports pages show the review queue, not their own drafts.
        if ($this->user->hasRole(['super admin', 'rsc', 'ServiceBody', 'gsr'])) {
            return;
        }

        $committee = CommitteeReportAccess::committeeFor($this->user);

        // A workgroup's report stays a draft until its committee includes it, so it has nothing to send.
        if ($committee?->isCommittee()) {
            $drafts = fn () => CommitteeReport::query()->where('service_committee_id', $committee->id)->unembeddedDrafts();
            $open = fn (?int $id) => $id ? route('committee-reports.edit', $id) : route('committee-reports.index');

            $this->add('reports_returned', 'arrow-return-left', $drafts()->whereNotNull('review_notes'), $open);
            $this->add('reports_draft', 'pencil-square', $drafts()->whereNull('review_notes'), $open);
            $this->add('workgroup_reports', 'people',
                CommitteeReport::query()->whereIn('service_committee_id', $committee->workgroups()->select('id'))->unembeddedDrafts(),
                fn () => route('committee-reports.index', ['tab' => 'workgroups']));
        }

        if ($this->user->hasRole('Committees')) {
            $ownId = ServiceCommittee::where('user_id', $this->user->id)->value('id');
            $slips = InventorySlip::query()->where('type', 'issue_to_committee')->where('status', 'transferred')
                ->where('service_committee_id', $ownId)->whereNotNull('literature_request_id');
            $this->add('delivery_confirm', 'box-seam', $slips, fn (?int $id) => $id
                ? route('committee-literature.show', InventorySlip::whereKey($id)->value('literature_request_id'))
                : route('committee-literature.index'));
        }
    }

    private function ownServiceBody(): void
    {
        $serviceBodyId = $this->user->service_body_id;
        if (! $serviceBodyId || $this->user->hasRole(['super admin', 'rsc'])) {
            return;
        }

        if ($this->user->hasRole('ServiceBody') && $this->user->can('edit sb agenda')) {
            $this->add('sb_agendas_draft', 'pencil-square',
                ServiceBodyAgenda::query()->where('service_body_id', $serviceBodyId)->where('status', 'draft'),
                fn (?int $id) => $id ? route('service-body-agendas.edit', $id) : route('service-body-agendas.index'));
        }

        if (LiteratureRequestAccess::isServiceBodyStaff($this->user) && ! $this->invoiceSent($serviceBodyId)) {
            $this->add('literature_send', 'cart-check',
                $this->thisMonthsRequests($serviceBodyId, 'group')->where('status', 'submitted'),
                fn () => route('literature-requests.treasurer'));
        }
    }

    private function ownGroup(): void
    {
        if (! $this->user->hasRole('gsr')) {
            return;
        }

        $this->add('group_agenda', 'journal-plus', Group::query()
            ->where('user_id', $this->user->id)
            ->whereDoesntHave('agendas', fn ($q) => $q->whereBetween('agenda_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString().' 23:59:59'])),
            fn (?int $id) => $id ? route('agenda.create', ['group_id' => $id]) : route('group.index'), null);

        $group = Group::where('user_id', $this->user->id)->first();
        if ($group && ! LiteratureRequestAccess::isCartLocked($this->user, $group, now()->startOfMonth())) {
            $this->add('cart_submit', 'cart3', LiteratureRequest::query()
                ->where('group_id', $group->id)->where('month', now()->startOfMonth())
                ->where('status', 'draft')->where('total_items_count', '>', 0),
                fn () => route('literature-requests.cart'));
        }
    }

    private function literatureCommittee(): void
    {
        if (! $this->user->hasRole('Lit User')) {
            return;
        }

        $this->add('slips_receive', 'box-arrow-in-down',
            InventorySlip::query()->where('type', 'transfer_to_lit')->where('status', 'transferred'),
            fn (?int $id) => $id ? route('slips.show', $id) : route('slips.index', ['type' => 'transfer_to_lit', 'status' => 'transferred']));
        $this->add('literature_fulfil', 'truck', LiteratureRequest::query()->where('status', 'sent_to_committee'),
            fn () => route('literature-requests.committee'));
        $this->add('committee_literature_fulfil', 'truck',
            LiteratureRequest::query()->where('type', 'committee')->where('status', 'submitted'),
            fn (?int $id) => $id ? route('committee-literature.show', $id) : route('committee-literature.index', ['all' => 1]));
    }

    private function changeRequests(): void
    {
        if ($this->user->hasRole('super admin')) {
            $this->add('change_requests', 'tools', ChangeRequest::query()->whereIn('status', ['pending', 'in_progress']),
                fn (?int $id) => $id ? route('change-requests.show', $id) : route('change-requests.index'));
        }
    }

    /**
     * Adds the task when something is waiting. A single item links straight to it.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $waiting
     * @param  \Closure(?int): string  $url  Gets the id when exactly one item is waiting.
     */
    private function add(string $key, string $icon, Builder $waiting, \Closure $url, ?string $sinceColumn = 'updated_at'): void
    {
        $count = $waiting->count();
        if ($count === 0) {
            return;
        }

        $since = $sinceColumn ? $waiting->clone()->min($sinceColumn) : null;
        $this->tasks[] = [
            'key' => $key,
            'icon' => $icon,
            'count' => $count,
            'url' => $url($count === 1 ? (int) $waiting->clone()->value('id') : null),
            'since' => $since ? Carbon::parse($since) : null,
        ];
    }

    private function invoiceSent(int $serviceBodyId): bool
    {
        return $this->thisMonthsRequests($serviceBodyId, 'servicebody')
            ->whereIn('status', LiteratureRequestAccess::SENT_STATUSES)->exists();
    }

    /** @return Builder<LiteratureRequest> */
    private function thisMonthsRequests(int $serviceBodyId, string $type): Builder
    {
        return LiteratureRequest::query()->where('service_body_id', $serviceBodyId)
            ->where('month', now()->startOfMonth())->where('type', $type);
    }
}
