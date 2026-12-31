<?php

namespace App\Services;

use App\Models\DirectOnlineGroup;
use App\Models\Group;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Services\Search\ArabicNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Records for the dashboard's quick search (Ctrl+K). Only offers pages the
 * person can open: each block repeats the rule of the route it links to.
 * Menu pages are searched in the browser (resources/js/quick-search.js).
 */
final class QuickSearch
{
    public const MIN_LENGTH = 2;

    private const PER_KIND = 5;

    public function __construct(private readonly User $user) {}

    /** @return list<array{kind: string, title: string, detail: string, url: string}> */
    public function find(string $query): array
    {
        $query = trim($query);
        $normalized = ArabicNormalizer::normalize($query);
        if (mb_strlen($query) < self::MIN_LENGTH || $normalized === '') {
            return [];
        }

        return $this->groups($normalized)
            ->concat($this->onlineGroups($normalized))
            ->concat($this->committees($normalized))
            ->concat($this->users($query))
            ->values()->all();
    }

    /** @return Collection<int, array{kind: string, title: string, detail: string, url: string}> */
    private function groups(string $normalized): Collection
    {
        $groups = Group::query();
        if (! $this->user->hasRole('super admin')) {
            $groups->where(function (Builder $query) {
                $query->where('user_id', $this->user->id);
                if ($this->user->service_body_id && AccessRules::allows($this->user, 'see own service body groups')) {
                    $query->orWhere('service_body_id', $this->user->service_body_id);
                }
            });
        }

        // Not by search_text: it is empty for groups saved before that column existed.
        return $groups->orderBy('ar_name')->get()
            ->filter(fn (Group $group) => $this->matches($group, $normalized) && $this->user->can('view', $group))
            ->take(self::PER_KIND)
            ->map(fn (Group $group) => $this->result('group', $group, route('group.show', $group->id)))->toBase();
    }

    /** @return Collection<int, array{kind: string, title: string, detail: string, url: string}> */
    private function onlineGroups(string $normalized): Collection
    {
        if (! AccessRules::allows($this->user, 'manage online groups')) {
            return collect();
        }

        return DirectOnlineGroup::query()->orderBy('ar_name')->get()
            ->filter(fn (DirectOnlineGroup $group) => $this->matches($group, $normalized))->take(self::PER_KIND)
            ->map(fn (DirectOnlineGroup $group) => $this->result('online_group', $group, route('direct-online-group.show', $group->id)))->toBase();
    }

    /** @return Collection<int, array{kind: string, title: string, detail: string, url: string}> */
    private function committees(string $normalized): Collection
    {
        $opensWorkgroups = $this->user->hasRole(['super admin', 'Committees', 'rsc', 'Workgroups']);

        return ServiceCommittee::with('parent')->orderBy('ar_name')->get()
            ->filter(fn (ServiceCommittee $committee) => $this->matches($committee, $normalized)
                && ($opensWorkgroups || ! $committee->isWorkgroup())
                && $this->user->can('view', $committee))
            ->take(self::PER_KIND)
            ->map(fn (ServiceCommittee $committee) => $committee->isWorkgroup()
                ? $this->result('workgroup', $committee, route('workgroup.show', $committee->id))
                : $this->result('committee', $committee, route('serviceCommittee.show', $committee->id)))->toBase();
    }

    /** @return Collection<int, array{kind: string, title: string, detail: string, url: string}> */
    private function users(string $query): Collection
    {
        if (! $this->user->hasRole('super admin')) {
            return collect();
        }

        return User::query()
            ->where(fn (Builder $users) => $users->where('name', 'like', $this->like($query))->orWhere('email', 'like', $this->like($query)))
            ->orderBy('name')->limit(self::PER_KIND)->get()
            ->map(fn (User $user) => [
                'kind' => $this->kind('user'),
                'title' => (string) ($user->name ?: $user->email),
                'detail' => (string) $user->email,
                'url' => route('users.edit', $user->id),
            ])->toBase();
    }

    /** Compared here, not in SQL, so spelling variants match. These lists are short. */
    private function matches(Model $record, string $normalized): bool
    {
        return str_contains(ArabicNormalizer::normalize($record->getAttribute('ar_name').' '.$record->getAttribute('en_name')), $normalized);
    }

    /** @return array{kind: string, title: string, detail: string, url: string} */
    private function result(string $kind, Model $record, string $url): array
    {
        $names = [(string) $record->getAttribute('ar_name'), (string) $record->getAttribute('en_name')];
        if (app()->getLocale() !== 'ar') {
            $names = array_reverse($names);
        }

        return [
            'kind' => $this->kind($kind),
            'title' => $names[0] ?: $names[1],
            'detail' => $names[0] ? $names[1] : '',
            'url' => $url,
        ];
    }

    private function kind(string $kind): string
    {
        $name = __("messages.quick_search.kinds.{$kind}");

        return is_string($name) ? $name : $kind;
    }

    /** Typed % and _ are ordinary characters, not wildcards. */
    private function like(string $text): string
    {
        return '%'.addcslashes($text, '\\%_').'%';
    }
}
