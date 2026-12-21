<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HelplineCall extends Model
{
    use HasFactory;

    protected $fillable = [
        'duration',
        'call_date',
        'call_time_shift',
        'caller_type',
        'caller_type_other',
        'referral_source',
        'referral_source_other',
        'hospital_name',
        'poster_location',
        'volunteer_id',
        'volunteer_name',
        'volunteer_name_other',
        'is_step_12',
        'call_brief',
        'discuss_in_meeting',
        'additional_info',
        'entry_time',
    ];

    protected $casts = [
        'call_date' => 'date:Y-m-d',
        'is_step_12' => 'boolean',
        'discuss_in_meeting' => 'boolean',
        'entry_time' => 'datetime:Y-m-d H:i:s',
    ];

    protected $appends = [
        'effective_volunteer_name',
        'effective_caller_type',
        'effective_referral_source',
        'duration_label',
    ];

    /** @return BelongsTo<HelplineVolunteer, $this> */
    public function volunteer(): BelongsTo
    {
        return $this->belongsTo(HelplineVolunteer::class, 'volunteer_id');
    }

    public function getEffectiveVolunteerNameAttribute(): string
    {
        if ($this->volunteer_name === 'أخرى' || $this->volunteer_name === 'Other') {
            return (string) ($this->volunteer_name_other ?: ($this->volunteer_name ?: ''));
        }

        return (string) ($this->volunteer ? $this->volunteer->name : ($this->volunteer_name ?: ''));
    }

    public function getEffectiveCallerTypeAttribute(): string
    {
        if (($this->caller_type === 'أخرى' || $this->caller_type === 'Other') && ! empty($this->caller_type_other)) {
            return (string) $this->caller_type_other;
        }

        return (string) ($this->caller_type ?? '');
    }

    public function getEffectiveReferralSourceAttribute(): string
    {
        if (($this->referral_source === 'أخرى' || $this->referral_source === 'Other') && ! empty($this->referral_source_other)) {
            return (string) $this->referral_source_other;
        }

        return (string) ($this->referral_source ?? '');
    }

    public function getDurationLabelAttribute(): string
    {
        return $this->duration === 'less_than_5' ? 'أقل من 5 دقائق' : 'أكثر من 5 دقائق';
    }

    public function scopeInDateRange($query, $from, $to)
    {
        if ($from) {
            $query->whereDate('call_date', '>=', $from instanceof CarbonInterface ? $from->toDateString() : $from);
        }
        if ($to) {
            $query->whereDate('call_date', '<=', $to instanceof CarbonInterface ? $to->toDateString() : $to);
        }

        return $query;
    }
}
