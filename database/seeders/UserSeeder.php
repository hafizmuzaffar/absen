<?php

namespace Database\Seeders;

use App\Models\ParentModel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::forceCreate([
            'name' => 'Admin Sekolah',
            'email' => 'admin@school.com',
            'password' => 'password',
            'role' => 'ADMIN',
            'phone' => '081234567890',
            'is_active' => true,
        ]);

        $teacherUser = User::forceCreate([
            'name' => 'Ibu Ratna',
            'email' => 'teacher@school.com',
            'password' => 'password',
            'role' => 'TEACHER',
            'phone' => '081234567891',
            'is_active' => true,
        ]);

        Teacher::create([
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-001',
            'phone' => '081234567891',
        ]);

        $parentUser = User::forceCreate([
            'name' => 'Budi Santoso',
            'email' => 'parent@school.com',
            'password' => 'password',
            'role' => 'PARENT',
            'phone' => '081234567892',
            'is_active' => true,
        ]);

        $parent = ParentModel::create([
            'user_id' => $parentUser->id,
            'name' => 'Budi Santoso',
            'phone' => '+6281234567892',
            'address' => 'Jl. Merdeka No. 10, Jakarta',
        ]);

        $school = School::firstOrFail();

        $students = [
            ['name' => 'Andi Wijaya', 'code' => 'STU-ANDI001'],
            ['name' => 'Siti Rahma', 'code' => 'STU-SITI002'],
            ['name' => 'Dewi Lestari', 'code' => 'STU-DEWI003'],
            ['name' => 'Rizky Pratama', 'code' => 'STU-RIZK004'],
            ['name' => 'Maya Putri', 'code' => 'STU-MAYA005'],
        ];

        foreach ($students as $index => $studentData) {
            $student = Student::create([
                'student_code' => $studentData['code'],
                'name' => $studentData['name'],
                'gender' => $index % 2 === 0 ? 'M' : 'F',
                'date_of_birth' => '2009-0'.($index + 1).'-15',
                'school_id' => $school->id,
            ]);

            StudentParent::create([
                'student_id' => $student->id,
                'parent_id' => $parent->id,
                'relationship' => 'FATHER',
                'is_primary' => true,
                'is_notification_recipient' => true,
            ]);
        }
    }
}
