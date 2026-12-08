<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SchoolSeeder extends Seeder
{
    public function run(): void
    {
        // Settings
        Setting::updateOrCreate(['key' => 'school_start_time'], ['value' => '07:00']);
        Setting::updateOrCreate(['key' => 'late_tolerance_minutes'], ['value' => '15']);
        Setting::updateOrCreate(['key' => 'auto_close_hours'], ['value' => '2']);

        // Users & Roles
        $admin = User::firstOrCreate(['email' => 'admin@sekolah.sch.id'], [
            'name' => 'Administrator',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'phone' => '081234567890',
        ]);

        $gate = User::firstOrCreate(['email' => 'gerbang@sekolah.sch.id'], [
            'name' => 'Petugas Gerbang',
            'password' => Hash::make('password'),
            'role' => 'gate_guard',
            'phone' => '081234567891',
        ]);

        // Academic Year
        $ay = AcademicYear::firstOrCreate(['name' => '2024/2025 Genap'], ['is_active' => true]);

        // Classes
        $class1 = SchoolClass::firstOrCreate(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $class2 = SchoolClass::firstOrCreate(['name' => 'X IPA 2', 'academic_year_id' => $ay->id]);
        $class3 = SchoolClass::firstOrCreate(['name' => 'X IPS 1', 'academic_year_id' => $ay->id]);

        // Subjects
        $subjMath = Subject::firstOrCreate(['code' => 'MTK'], ['name' => 'Matematika']);
        $subjInd = Subject::firstOrCreate(['code' => 'BIN'], ['name' => 'Bahasa Indonesia']);
        $subjEng = Subject::firstOrCreate(['code' => 'BIG'], ['name' => 'Bahasa Inggris']);

        // Teachers (5 teachers)
        $teacherUsers = [
            ['name' => 'Budi Santoso, S.Pd.', 'email' => 'budi@sekolah.sch.id', 'nip' => '198001012005011001'],
            ['name' => 'Siti Aminah, M.Pd.', 'email' => 'siti@sekolah.sch.id', 'nip' => '198205122008012002'],
            ['name' => 'Ahmad Fauzi, S.Kom.', 'email' => 'ahmad@sekolah.sch.id', 'nip' => '198503152010011003'],
            ['name' => 'Dewi Lestari, S.Pd.', 'email' => 'dewi@sekolah.sch.id', 'nip' => '199007202014022004'],
            ['name' => 'Eko Prasetyo, M.Sc.', 'email' => 'eko@sekolah.sch.id', 'nip' => '198811102012011005'],
        ];

        $teachers = [];
        foreach ($teacherUsers as $tu) {
            $u = User::firstOrCreate(['email' => $tu['email']], [
                'name' => $tu['name'],
                'password' => Hash::make('password'),
                'role' => 'teacher',
                'phone' => '0812'.rand(10000000, 99999999),
            ]);
            $teachers[] = Teacher::firstOrCreate(['nip' => $tu['nip']], [
                'user_id' => $u->id,
                'name' => $tu['name'],
            ]);
        }

        // Time Slots (Jam ke-1 sampai ke-6)
        $slotsData = [
            [1, '07:00:00', '07:45:00'],
            [2, '07:45:00', '08:30:00'],
            [3, '08:45:00', '09:30:00'], // Istirahat 08:30-08:45
            [4, '09:30:00', '10:15:00'],
            [5, '10:30:00', '11:15:00'], // Istirahat 10:15-10:30
            [6, '11:15:00', '12:00:00'],
        ];
        $timeSlots = [];
        foreach ($slotsData as $sd) {
            $timeSlots[] = TimeSlot::firstOrCreate(['slot_number' => $sd[0]], [
                'start_time' => $sd[1],
                'end_time' => $sd[2],
            ]);
        }

        // Students & Parents (30 students across 3 classes)
        $firstNames = ['Aditya', 'Bayu', 'Candra', 'Dian', 'Eka', 'Fajar', 'Gita', 'Hadi', 'Indah', 'Joko', 'Kartika', 'Lestari', 'Maulana', 'Nadia', 'Oki', 'Putri', 'Qori', 'Rahmat', 'Siska', 'Tono', 'Utami', 'Vina', 'Wahyu', 'Yanti', 'Zainal', 'Anisa', 'Bambang', 'Citra', 'Doni', 'Euis'];
        $lastNames = ['Pratama', 'Kusuma', 'Saputra', 'Wijaya', 'Nugroho', 'Santoso', 'Hidayat', 'Ramadhan', 'Utami', 'Setiawan'];

        $classes = [$class1, $class2, $class3];
        $subjectsList = [$subjMath, $subjInd, $subjEng];

        for ($i = 1; $i <= 30; $i++) {
            $nis = '2026'.str_pad($i, 3, '0', STR_PAD_LEFT);
            $name = $firstNames[$i - 1].' '.$lastNames[array_rand($lastNames)];
            $cls = $classes[($i - 1) % 3];

            $student = Student::firstOrCreate(['nis' => $nis], [
                'name' => $name,
                'class_id' => $cls->id,
                'qr_token' => hash('sha256', $nis.Str::random(16)),
                'qr_version' => 1,
            ]);

            // Parent User
            $parentUser = User::firstOrCreate(['email' => "parent{$i}@sekolah.sch.id"], [
                'name' => 'Wali dari '.$name,
                'password' => Hash::make('password'),
                'role' => 'parent',
                'phone' => '0819'.rand(10000000, 99999999),
            ]);

            // Attach parent to student
            \DB::table('parents_students')->updateOrInsert(
                ['parent_id' => $parentUser->id, 'student_id' => $student->id],
                ['invite_code' => Str::upper(Str::random(8)), 'linked_at' => now(), 'updated_at' => now(), 'created_at' => now()]
            );
        }

        // Schedules (Hari Senin=1 s.d. Jumat=5, Jam ke 1-3 untuk setiap kelas tanpa bentrok guru)
        for ($day = 1; $day <= 5; $day++) {
            foreach ($classes as $classIdx => $cls) {
                foreach ($timeSlots as $index => $slot) {
                    if ($index < 3) {
                        Schedule::firstOrCreate([
                            'day_of_week' => $day,
                            'class_id' => $cls->id,
                            'time_slot_id' => $slot->id,
                        ], [
                            'subject_id' => $subjectsList[($index + $day - 1) % count($subjectsList)]->id,
                            'teacher_id' => $teachers[($index + $classIdx) % count($teachers)]->id,
                        ]);
                    }
                }
            }
        }
    }
}
