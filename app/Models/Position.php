<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    protected $table = 'positions';
    protected $primaryKey = 'position_id';
    public $timestamps = false;

    protected $fillable = [
        'position_name',
        'description',
        'seats',
        'sort_order',
    ];

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class, 'position_id', 'position_id');
    }

    public static function priority(string $name): int
    {
        return match (strtolower(trim($name))) {
            'president' => 1,
            'vice president' => 2,
            'senator' => 3,
            'governor' => 4,
            'vice governor' => 5,
            default => 99,
        };
    }
}
