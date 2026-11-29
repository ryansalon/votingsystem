<?php

namespace Database\Seeders;

use App\Models\Institute;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $positions = [
            ['position_name' => 'President', 'seats' => 1, 'sort_order' => 1],
            ['position_name' => 'Vice President', 'seats' => 1, 'sort_order' => 2],
            ['position_name' => 'Senator', 'seats' => 1, 'sort_order' => 3],
            ['position_name' => 'Governor', 'seats' => 1, 'sort_order' => 4],
            ['position_name' => 'Vice Governor', 'seats' => 1, 'sort_order' => 5],
        ];
        foreach ($positions as $pos) {
            Position::firstOrCreate(['position_name' => $pos['position_name']], $pos);
        }

        $institutes = [
            ['Institute of Engineering and Computer Studies', 'BS Computer Science'],
            ['Institute of Engineering and Computer Studies', 'BS Information Technology'],
            ['Institute of Engineering and Computer Studies', 'BS Electrical Engineering'],
            ['Institute of Arts and Sciences', 'BS Hospitality Management'],
            ['Institute of Arts and Sciences', 'BS Tourism Management'],
            ['Institute of Agriculture', 'BS Agriculture'],
            ['Institute of Teacher Education', 'Bachelor of Secondary Education'],
        ];
        foreach ($institutes as [$inst, $prog]) {
            Institute::firstOrCreate(['institute_name' => $inst, 'program_name' => $prog]);
        }

        User::firstOrCreate(
            ['username' => 'admin'],
            [
                'email' => 'admin@cpsc.edu.ph',
                'password_hash' => Hash::make('AdminPass123!'),
                'role' => 'admin',
            ]
        );
    }
}
