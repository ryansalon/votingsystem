<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Party extends Model
{
    protected $table = 'party';
    protected $primaryKey = 'party_id';
    public $timestamps = false;

    protected $fillable = [
        'party_name',
        'acronym',
        'platform_text',
    ];

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class, 'party_id', 'party_id');
    }
}
