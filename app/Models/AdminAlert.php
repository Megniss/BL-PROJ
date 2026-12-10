<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// viens ziņojums admin panelī (sk. App\Support\AdminAlerts)
class AdminAlert extends Model
{
    protected $fillable = ['type', 'key', 'data', 'count', 'status', 'resolved_by', 'resolved_at', 'last_at'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'resolved_at' => 'datetime',
            'last_at' => 'datetime',
        ];
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
