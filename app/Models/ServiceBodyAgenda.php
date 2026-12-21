<?php

namespace App\Models;

use App\Traits\FormatedDateTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class ServiceBodyAgenda extends Model
{
    use FormatedDateTime;
    use SoftDeletes;

    /**
     * Approved agendas open to restricted consumers (GSRs, guests) on the
     * coming RELEASE_DAY: the one in the meeting's month if the meeting is on
     * or before it, otherwise the one in the following month.
     */
    public const RELEASE_DAY = 10;

    protected $fillable = [
        'service_body_id',
        'agenda_date',
        'meeting_date',
        'groups_joined',
        'body',
        'status',
        'is_exceptional',
    ];

    protected $casts = [
        'agenda_date' => 'date',
        'meeting_date' => 'date',
        'groups_joined' => 'array',
        'body' => 'array',
        'is_exceptional' => 'boolean',
    ];

    public function serviceBody()
    {
        return $this->belongsTo(ServiceBody::class);
    }

    public function attachments()
    {
        return $this->hasMany(ServiceBodyAgendaAttachment::class);
    }

    public function releaseDate(): CarbonInterface
    {
        $release = $this->meeting_date->copy()->startOfMonth()->day(self::RELEASE_DAY);

        return $this->meeting_date->day > self::RELEASE_DAY
            ? $release->addMonthNoOverflow()
            : $release;
    }

    /**
     * Whether restricted consumers may see this agenda. Must match scopeReleased().
     */
    public function isReleased(?CarbonInterface $now = null): bool
    {
        if ($this->status !== 'approved') {
            return false;
        }

        return $this->is_exceptional || ($now ?? now())->greaterThanOrEqualTo($this->releaseDate());
    }

    /**
     * Agendas restricted consumers may see. Must match isReleased().
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeReleased(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $now = Carbon::instance($now ?? now());

        // The latest month whose release day has arrived. Early meetings of
        // that month and before are open; late meetings only up to the month
        // before it.
        $month = ($now->day >= self::RELEASE_DAY ? $now->copy() : $now->copy()->subMonthNoOverflow())->startOfMonth();
        $earlyUntil = $month->copy()->addMonthNoOverflow()->toDateString();
        $lateUntil = $month->toDateString();

        $day = $query->getModel()->getConnection()->getDriverName() === 'sqlite'
            ? "cast(strftime('%d', meeting_date) as integer)"
            : 'DAY(meeting_date)';

        return $query->where('status', 'approved')
            ->where(function (Builder $q) use ($day, $earlyUntil, $lateUntil) {
                $q->where('is_exceptional', true)
                    ->orWhere(fn (Builder $q) => $q->whereRaw("{$day} <= ?", [self::RELEASE_DAY])->where('meeting_date', '<', $earlyUntil))
                    ->orWhere(fn (Builder $q) => $q->whereRaw("{$day} > ?", [self::RELEASE_DAY])->where('meeting_date', '<', $lateUntil));
            });
    }
}
