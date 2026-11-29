<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidate extends Model
{
    protected $table = 'candidate';
    protected $primaryKey = 'candidate_id';
    public $timestamps = false;

    protected $fillable = [
        'student_id',
        'position_id',
        'party_id',
        'election_id',
        'platform_text',
        'photo_url',
        'approved',
    ];

    protected $casts = [
        'approved' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id', 'student_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id', 'position_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id', 'party_id');
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id', 'election_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'candidate_id', 'candidate_id');
    }

    public function resolvedPhotoUrl(): string
    {
        $path = trim((string)($this->photo_url ?? ''));
        if ($path === '') {
            return asset('uploads/default.png');
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        $clean = ltrim(preg_replace('#^(\.\./)+#', '', $path), '/');
        return asset($clean);
    }
}
