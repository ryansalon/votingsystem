<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ballot extends Model
{
    protected $table = 'ballot';
    protected $primaryKey = 'ballot_id';
    public $timestamps = false;

    protected $fillable = [
        'election_id',
        'submitted_at',
        'signature_hash',
        'receipt_code',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id', 'election_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'ballot_id', 'ballot_id');
    }
}
