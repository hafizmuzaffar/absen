<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimeSlot;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FullFlowIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_full_attendance_lifecycle(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 10, 0, 'Asia/Jakarta')); // Tuesday

        // 1. Setup Data Master
        $ay = AcademicYear::create(['name' => '2024/2025 Genap', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);

        $student = Student::create([
            'nis' => '2026001',
            'name' => 'Budi Test',
            'class_id' => $class->id,
            'qr_token' => 'secure_qr_token_budi',
            'qr_version' => 1,
        ]);

        $parentUser = User::factory()->create(['role' => 'parent']);
        \DB::table('parents_students')->insert([
            'parent_id' => $parentUser->id,
            'student_id' => $student->id,
            'invite_code' => 'INV123',
            'linked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $teacherUser = User::factory()->create(['role' => 'teacher']);
        $teacher = Teacher::create([
            'user_id' => $teacherUser->id,
            'nip' => '199001012020',
            'name' => 'Pak Guru',
        ]);

        $subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika']);
        $timeSlot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);

        $schedule = Schedule::create([
            'day_of_week' => Carbon::now('Asia/Jakarta')->dayOfWeek,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'time_slot_id' => $timeSlot->id,
        ]);

        $gateGuard = User::factory()->create(['role' => 'gate_guard']);

        // 2. Scan Gerbang Masuk
        $responseGate = $this->actingAs($gateGuard)->postJson('/gate/scanner/process', [
            'qr_token' => 'secure_qr_token_budi',
        ]);

        $responseGate->assertStatus(200)
            ->assertJson(['success' => true]);

        // Cek pencegahan scan ganda
        $responseGateDuplicate = $this->actingAs($gateGuard)->postJson('/gate/scanner/process', [
            'qr_token' => 'secure_qr_token_budi',
        ]);

        $responseGateDuplicate->assertStatus(200)
            ->assertJson(['success' => false, 'already_absen' => true]);

        // 3. Generate Sesi & Verifikasi Absen Mapel Terpisah dari Gerbang (tetap ALPA + anomali sampai guru absen)
        AttendanceService::generateDailySessions(Carbon::now('Asia/Jakarta')->toDateString());

        $session = LessonSession::where('schedule_id', $schedule->id)->first();
        $this->assertNotNull($session);

        $lessonAtt = LessonAttendance::where('lesson_session_id', $session->id)
            ->where('student_id', $student->id)
            ->first();

        $this->assertNotNull($lessonAtt);
        $this->assertEquals('ALPA', $lessonAtt->status);
        $this->assertTrue($lessonAtt->is_anomaly);

        // 4. Guru Update Status / Catatan Sesi -> menjadi HADIR & anomali hilang
        $responseTeacher = $this->actingAs($teacherUser)->postJson("/teacher/sessions/attendance/{$lessonAtt->id}", [
            'status' => 'HADIR',
            'notes' => 'Aktif di kelas',
        ]);

        $responseTeacher->assertStatus(200)
            ->assertJson(['success' => true, 'status' => 'HADIR', 'is_anomaly' => false]);

        // 5. Cek Dashboard Wali Murid & Timeline
        $responseParent = $this->actingAs($parentUser)->get("/parent/students/{$student->id}/timeline");
        $responseParent->assertStatus(200);

        // 6. Cek Matrix Admin
        $responseAdmin = $this->actingAs(User::factory()->create(['role' => 'admin']))->get("/admin/classes/{$class->id}/matrix");
        $responseAdmin->assertStatus(200);
    }
}
