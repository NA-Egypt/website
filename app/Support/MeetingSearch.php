<?php

namespace App\Support;

use App\Models\Meeting;
use App\Services\MeetingFilterService;
use App\Services\Search\ArabicNormalizer;
use Illuminate\Support\Collection;

/**
 * The schedule search of the website and the mobile app. It compares the names themselves, so a place is
 * found even when its stored search_text is empty, and it forgives the usual ways
 * of typing Arabic: hamzas, ة/ه, ى/ي, and names with or without "ال".
 */
class MeetingSearch
{
    /** Shorter words must start a word: "قنا" is a city, not the end of "طريقنا". */
    private const ANYWHERE_FROM = 4;

    private const SPELLINGS = ['ؤ' => 'و', 'ئ' => 'ي', 'ء' => '', 'ی' => 'ي', 'ک' => 'ك'];

    /** @return Collection<int, Meeting> */
    public static function filter(MeetingFilterService $service, array $filters): Collection
    {
        $search = is_scalar($filters['search'] ?? null) ? trim((string) $filters['search']) : '';
        $meetings = $service->filterMeetings(['search' => ''] + $filters);

        return $search === '' ? $meetings : self::among($meetings, $search);
    }

    /**
     * The meetings whose names match what was typed.
     *
     * @template TMeetings of Collection<int, Meeting>
     *
     * @param  TMeetings  $meetings
     * @return TMeetings
     */
    public static function among(Collection $meetings, string $search): Collection
    {
        $keys = $meetings->map(fn (Meeting $meeting) => self::key(...self::textOf($meeting)));
        $found = $keys->filter(fn (string $key) => self::matches($search, $key));

        // A short word that exists as typed is what was meant: قنا the city, not قناة السويس.
        $exact = $found->filter(fn (string $key) => self::matches($search, $key, wholeShortWords: true));

        $chosen = $exact->isNotEmpty() ? $exact : $found;

        return $meetings->filter(fn (Meeting $meeting, int $index) => $chosen->has($index))->values();
    }

    /** Every word typed must be found. */
    public static function matches(string $search, string $key, bool $wholeShortWords = false): bool
    {
        $words = self::words($search);

        foreach ($words as $word) {
            $found = collect([$word, self::withoutArticle($word)])->filter()->contains(
                fn ($form) => mb_strlen($form) < self::ANYWHERE_FROM
                    ? str_contains($key.' ', ' '.$form.($wholeShortWords ? ' ' : ''))
                    : str_contains($key, $form)
            );

            if (! $found) {
                return false;
            }
        }

        return $words !== [];
    }

    /** Text ready for matching: each word, and again without its "ال". */
    public static function key(?string ...$texts): string
    {
        $words = self::words(implode(' ', array_filter($texts)));

        return ' '.implode(' ', array_unique([...$words, ...array_filter(array_map(self::withoutArticle(...), $words))]));
    }

    /** @return array<int, string> */
    private static function words(string $text): array
    {
        $text = ArabicNormalizer::normalize(strtr($text, self::SPELLINGS));

        return preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function withoutArticle(string $word): ?string
    {
        return str_starts_with($word, 'ال') && mb_strlen($word) > 4 ? mb_substr($word, 2) : null;
    }

    /**
     * Names and addresses only. Contact names and phones must never be searchable.
     *
     * @return array<int, string|null>
     */
    private static function textOf(Meeting $meeting): array
    {
        $group = $meeting->getRelationValue('group');
        $online = $meeting->getRelationValue('directOnlineGroup');
        $area = $group?->neighborhood;

        return [
            $group?->ar_name, $group?->en_name, $group?->ar_address, $group?->en_address,
            $area?->ar_name, $area?->en_name, $area?->city?->ar_name, $area?->city?->en_name,
            $online?->ar_name, $online?->en_name,
        ];
    }
}
