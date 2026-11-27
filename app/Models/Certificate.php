<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certificate extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'title',
        'issuer',
        'file',
        'issued_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
