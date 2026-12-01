<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Student extends Authenticatable
{
    protected $table = 'student';
    protected $primaryKey = 'student_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'student_id',
        'first_name',
        'middle_name',
        'last_name',
        'institute_name',
        'program_name',
        'year_level',
        'school_year',
        'semester',
        'password_hash',
        'status',
    ];

    protected $hidden = [
        'password_hash',
    ];

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getFullNameAttribute(): string
    {
        $mid = trim((string)($this->middle_name ?? ''));
        return trim($this->first_name . ($mid !== '' ? ' ' . $mid : '') . ' ' . $this->last_name);
    }

    public function participations(): HasMany
    {
        return $this->hasMany(VoterParticipation::class, 'student_id', 'student_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class, 'student_id', 'student_id');
    }
}
