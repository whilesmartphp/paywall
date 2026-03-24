<?php

namespace Whilesmart\Paywall\Models;

use Illuminate\Database\Eloquent\Model;

class UsageBuffer extends Model
{
    public $timestamps = false;

    protected $table = 'paywall_usage_buffer';

    protected $fillable = [
        'user_id',
        'feature',
        'quantity',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->created_at = $model->created_at ?? now();
        });
    }
}
