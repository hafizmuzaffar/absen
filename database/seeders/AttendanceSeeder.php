<?php

namespace Database\Seeders;

use App\Models\AbsenceRequest;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\ClassStudent;
use App\Models\ClassSubject;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $teacher = Teacher::first();
        $class = SchoolClass::first();
        $subject = Subject::first();
        $user = User::where('role', 'TEACHER')->first();

        ClassStudent::create([
            'class_id' => $class->id,
            'student_id' => Student::first()->id,
            'academic_year_id' => $class->academic_year_id,
            'status' => 'ACTIVE',
        ]);

        ClassSubject::create([
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'academic_year_id' => $class->academic_year_id,
        ]);

        Schedule::create([
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'academic_year_id' => $class->academic_year_id,
            'day_of_week' => 1,
            'start_time' => '07:00',
            'end_time' => '08:00',
            'room' => 'R101',
        ]);

        $session = AttendanceSession::create([
            'class_id' => $class->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'academic_year_id' => $class->academic_year_id,
            'attendance_date' => now()->toDateString(),
            'open_time' => '07:00',
            'close_time' => '08:00',
            'late_threshold' => '07:10',
            'status' => 'OPEN',
        ]);

        $student = Student::first();
        Attendance::create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => 'PRESENT',
            'scanned_at' => now()->setTime(7, 2),
            'recorded_by' => $user->id,
            'source' => 'QR',
        ]);

        AbsenceRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $user->id,
            'type' => 'SICK',
            'absence_date' => now()->addDay()->toDateString(),
            'reason' => 'Demam',
            'status' => 'PENDING',
        ]);

        WhatsAppTemplate::create([
            'name' => 'Present Notification',
            'type' => 'PRESENT',
            'template_body' => "PRESENSI SEKOLAH\n\nYth. Bapak/Ibu Orang Tua/Wali,\n\nAnanda {student_name} telah melakukan absensi.\n\nKelas: {class_name}\nStatus: HADIR\nWaktu: {time} WIB\nTanggal: {date}\n\nTerima kasih.",
            'language' => 'id',
            'is_active' => true,
        ]);

        WhatsAppTemplate::create([
            'name' => 'Late Notification',
            'type' => 'LATE',
            'template_body' => "PRESENSI SEKOLAH\n\nAnanda {student_name} telah melakukan absensi.\n\nKelas: {class_name}\nStatus: TERLAMBAT\nWaktu: {time} WIB\nTanggal: {date}\n\nMohon menjadi perhatian.",
            'language' => 'id',
            'is_active' => true,
        ]);

        WhatsAppTemplate::create([
            'name' => 'Absent Notification',
            'type' => 'ABSENT',
            'template_body' => "INFORMASI ABSENSI\n\nYth. Bapak/Ibu Orang Tua/Wali,\n\nAnanda {student_name} belum tercatat melakukan absensi hari ini.\n\nKelas: {class_name}\nTanggal: {date}\nStatus: ALPHA\n\nApabila ananda sebenarnya hadir di sekolah, silakan menghubungi wali kelas untuk melakukan pengecekan.\n\nTerima kasih.",
            'language' => 'id',
            'is_active' => true,
        ]);
    }
}
