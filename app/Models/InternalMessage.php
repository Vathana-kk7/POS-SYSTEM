<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class InternalMessage extends Model
{
    protected $fillable = [
        'sender_id',
        'subject',
        'body',
        'is_broadcast',
    ];

    protected $casts = [
        'is_broadcast' => 'boolean',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'internal_message_recipients')
            ->withPivot('read_at')
            ->withTimestamps();
    }
}
