<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Database\Seeder;

class SchoolSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::create([
            'name' => 'SMK Negeri 1 Jakarta',
            'address' => 'Jl. Pendidikan No. 1, Jakarta',
            'phone' => '021-5551234',
            'email' => 'info@smkn1jakarta.sch.id',
        ]);

        $academicYear = AcademicYear::create([
            'school_id' => $school->id,
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $subjects = ['Matematika', 'Bahasa Inggris', 'Pemrograman Web', 'Basis Data', 'Jaringan Komputer'];
        foreach ($subjects as $subjectName) {
            Subject::create([
                'school_id' => $school->id,
                'name' => $subjectName,
                'code' => strtoupper(substr(md5($subjectName), 0, 6)),
            ]);
        }

        $classes = ['X RPL 1', 'X RPL 2', 'XI RPL 1', 'XI RPL 2', 'XII RPL 1'];
        foreach ($classes as $className) {
            SchoolClass::create([
                'school_id' => $school->id,
                'academic_year_id' => $academicYear->id,
                'name' => $className,
                'grade_level' => explode(' ', $className)[0],
            ]);
        }
    }
}
