<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendingRequest extends Model
{
    protected $table = 'pending_requests';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'action_type',
        'target_table',
        'target_id',
        'request_data',
        'requested_by',
        'status',
        'approved_by',
        'approved_at',
        'created_at',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'user_id');
    }

    public function decodedData(): array
    {
        $decoded = json_decode((string)$this->request_data, true);
        return is_array($decoded) ? $decoded : [];
    }
}
