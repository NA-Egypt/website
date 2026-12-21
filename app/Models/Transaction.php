<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'model',
        'operation',
        'details',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'url',
        'user_id',
    ];

    protected $casts = [
        'details' => 'array',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class); // Optional: Link the transaction to a user
    }

    public function groups()
    {
        return $this->belongsTo(Group::class);
    }
}
