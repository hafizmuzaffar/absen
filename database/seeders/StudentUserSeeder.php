<?php

namespace Database\Seeders;

use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;

class StudentUserSeeder extends Seeder
{
    public function run(): void
    {
        $students = Student::all();

        foreach ($students as $student) {
            $email = strtolower(str_replace(' ', '.', $student->name)).'@student.com';

            $user = User::forceCreate([
                'name' => $student->name,
                'email' => $email,
                'password' => 'password',
                'role' => 'STUDENT',
                'is_active' => true,
            ]);

            $student->update(['user_id' => $user->id]);

            $this->command?->info("{$student->name} -> {$email}");
        }
    }
}
