<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommitteeReport extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Approved reports open to restricted consumers (GSRs, area service
     * bodies, guests) on this day of the month after the meeting.
     */
    public const RELEASE_DAY = 10;

    protected $fillable = [
        'service_committee_id',
        'parent_report_id',
        'meeting_date',
        'meeting_day_description',
        'body',
        'positions_status',
        'status',
        'review_notes',
        'report_date',
        'is_exceptional',
        'attended_members',
        'footer',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'report_date' => 'date',
        'is_exceptional' => 'boolean',
        'positions_status' => 'array', // automatically serialize/unserialize JSON
    ];

    /** @return BelongsTo<ServiceCommittee, $this> */
    public function serviceCommittee(): BelongsTo
    {
        return $this->belongsTo(ServiceCommittee::class);
    }

    public function attachments()
    {
        return $this->hasMany(CommitteeReportAttachment::class);
    }

    public function parentReport()
    {
        return $this->belongsTo(CommitteeReport::class, 'parent_report_id');
    }

    public function embeddedWorkgroupReports()
    {
        return $this->hasMany(CommitteeReport::class, 'parent_report_id');
    }

    public function logs()
    {
        return $this->hasMany(CommitteeReportLog::class, 'committee_report_id')->orderBy('created_at', 'desc');
    }

    public function isEmbedded(): bool
    {
        return $this->status === 'embedded' || ! is_null($this->parent_report_id);
    }

    public function releaseDate(): CarbonInterface
    {
        return $this->meeting_date->copy()->startOfMonth()->addMonthNoOverflow()->day(self::RELEASE_DAY);
    }

    /**
     * Whether restricted consumers may see this report. Must match scopeReleased().
     */
    public function isReleased(?CarbonInterface $now = null): bool
    {
        return $this->status === 'approved'
            && ($now ?? now())->greaterThanOrEqualTo($this->releaseDate());
    }

    /**
     * Approved reports restricted consumers may see. Must match isReleased().
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeReleased(Builder $query, ?CarbonInterface $now = null): Builder
    {
        return $query->where('status', 'approved')
            ->where('meeting_date', '<', self::releasedBefore($now));
    }

    /**
     * Approved reports still held back from restricted consumers.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeNotYetReleased(Builder $query, ?CarbonInterface $now = null): Builder
    {
        return $query->where('status', 'approved')
            ->where('meeting_date', '>=', self::releasedBefore($now));
    }

    /**
     * Meetings before this date have reached their release day.
     */
    private static function releasedBefore(?CarbonInterface $now): string
    {
        $now ??= now();
        $month = $now->day >= self::RELEASE_DAY ? $now->copy() : $now->copy()->subMonthNoOverflow();

        return $month->startOfMonth()->toDateString();
    }

    public function scopeUnembeddedDrafts($query)
    {
        return $query->where('status', 'draft')->whereNull('parent_report_id');
    }

    public function scopeCommitteesOnly($query)
    {
        return $query->whereHas('serviceCommittee', function ($q) {
            $q->whereNull('parent_id');
        });
    }

    public function scopeWorkgroupsOnly($query)
    {
        return $query->whereHas('serviceCommittee', function ($q) {
            $q->whereNotNull('parent_id');
        });
    }

    public function getBodySectionsAttribute()
    {
        $body = $this->body;
        if (empty($body)) {
            return [];
        }

        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        // Fallback for legacy HTML string body
        return [
            [
                'headline' => null,
                'content' => $body,
            ],
        ];
    }
}
