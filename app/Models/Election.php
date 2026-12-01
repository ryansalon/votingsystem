<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Election extends Model
{
    protected $table = 'election';
    protected $primaryKey = 'election_id';
    public $timestamps = false;

    protected $fillable = [
        'name',
        'description',
        'start_at',
        'end_at',
        'status',
        'show_live_tally',
        'user_id',
        'school_year',
        'semester',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'show_live_tally' => 'boolean',
    ];

    public function computedStatus(?Carbon $now = null): string
    {
        if (strtolower((string) $this->status) === 'completed') {
            return 'completed';
        }
        $now = $now ?? now();
        if ($now->betweenIncluded($this->start_at, $this->end_at)) {
            return 'active';
        }
        return $now->lt($this->start_at) ? 'upcoming' : 'completed';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class, 'election_id', 'election_id');
    }

    public function ballots(): HasMany
    {
        return $this->hasMany(Ballot::class, 'election_id', 'election_id');
    }

    public function participations(): HasMany
    {
        return $this->hasMany(VoterParticipation::class, 'election_id', 'election_id');
    }
}
