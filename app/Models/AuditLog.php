<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'audit_logs';
    public $timestamps = false;

    protected $fillable = [
        'actor_id',
        'actor_role',
        'actor_label',
        'action',
        'target_type',
        'target_id',
        'meta_json',
        'ip_hash',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function decodedMeta(): array
    {
        if (!$this->meta_json) {
            return [];
        }
        $decoded = json_decode($this->meta_json, true);
        return is_array($decoded) ? $decoded : [];
    }
}
