<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Super Admin', 'email' => 'super@callforce.test', 'role' => 'Super Admin'],
            ['name' => 'Finance Admin', 'email' => 'finance@callforce.test', 'role' => 'Finance'],
            ['name' => 'Support Admin', 'email' => 'support@callforce.test', 'role' => 'Support'],
        ];

        foreach ($users as $u) {
            $user = User::firstOrCreate(
                ['email' => $u['email']],
                ['name' => $u['name'], 'password' => Hash::make('password123')]
            );
            $role = Role::where('name', $u['role'])->first();
            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }
        }
    }
}
