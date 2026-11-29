<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Institute extends Model
{
    protected $table = 'institute';
    protected $primaryKey = 'institute_id';
    public $timestamps = false;

    protected $fillable = [
        'institute_name',
        'program_name',
    ];
}
