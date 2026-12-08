<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Holiday;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\NotificationLog;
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
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityAndEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_teacher_cannot_modify_mark_all_or_close_another_teachers_session(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 10, 0, 'Asia/Jakarta'));

        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika']);
        $slot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);

        $ownerUser = User::factory()->create(['role' => 'teacher']);
        $otherUser = User::factory()->create(['role' => 'teacher']);
        $ownerTeacher = Teacher::create(['user_id' => $ownerUser->id, 'nip' => '1001', 'name' => 'Guru Pemilik']);
        Teacher::create(['user_id' => $otherUser->id, 'nip' => '1002', 'name' => 'Guru Lain']);

        $schedule = Schedule::create([
            'day_of_week' => 2,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $ownerTeacher->id,
            'time_slot_id' => $slot->id,
        ]);

        $student = Student::create(['nis' => '5001', 'name' => 'Budi', 'class_id' => $class->id, 'qr_token' => 'tok_5001']);

        $this->actingAs($ownerUser)->post("/teacher/sessions/{$schedule->id}/start")->assertRedirect();
        $session = LessonSession::firstOrFail();
        $attendance = LessonAttendance::firstOrFail();

        // Other teacher must get 403 on all mutating endpoints
        $this->actingAs($otherUser)
            ->postJson("/teacher/sessions/attendance/{$attendance->id}", ['status' => 'HADIR'])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post("/teacher/sessions/{$session->id}/mark-all-hadir")
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post("/teacher/sessions/{$session->id}/close")
            ->assertStatus(403);

        $this->assertSame('ALPA', $attendance->fresh()->status);
        $this->assertSame('BERLANGSUNG', $session->fresh()->status);
    }

    public function test_updating_status_does_not_wipe_existing_notes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 10, 0, 'Asia/Jakarta'));

        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika']);
        $slot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);
        $teacherUser = User::factory()->create(['role' => 'teacher']);
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'nip' => '1001', 'name' => 'Guru']);

        $schedule = Schedule::create([
            'day_of_week' => 2,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'time_slot_id' => $slot->id,
        ]);

        Student::create(['nis' => '5002', 'name' => 'Ani', 'class_id' => $class->id, 'qr_token' => 'tok_5002']);

        $this->actingAs($teacherUser)->post("/teacher/sessions/{$schedule->id}/start");
        $attendance = LessonAttendance::firstOrFail();

        $this->actingAs($teacherUser)
            ->postJson("/teacher/sessions/attendance/{$attendance->id}", [
                'status' => 'IZIN',
                'notes' => 'Surat dokter resmi',
            ])
            ->assertStatus(200);

        // Change status without sending notes -> existing notes must be preserved
        $this->actingAs($teacherUser)
            ->postJson("/teacher/sessions/attendance/{$attendance->id}", [
                'status' => 'SAKIT',
            ])
            ->assertStatus(200);

        $attendance->refresh();
        $this->assertSame('SAKIT', $attendance->status);
        $this->assertSame('Surat dokter resmi', $attendance->notes);
    }

    public function test_gate_scan_is_separate_from_lesson_attendance_and_flags_anomaly_until_teacher_marks_hadir(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 6, 45, 0, 'Asia/Jakarta')); // Tuesday before class

        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika']);
        $slot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);
        $teacherUser = User::factory()->create(['role' => 'teacher']);
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'nip' => '2001', 'name' => 'Guru']);

        Schedule::create([
            'day_of_week' => 2,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'time_slot_id' => $slot->id,
        ]);

        $student = Student::create(['nis' => '5003', 'name' => 'Rafi', 'class_id' => $class->id, 'qr_token' => 'tok_5003']);
        $parent = User::factory()->create(['role' => 'parent', 'phone' => '081234567890']);
        $student->parents()->attach($parent->id, ['invite_code' => 'INV5003', 'linked_at' => now()]);

        // Daily sessions generated at 06:45 before student arrives
        AttendanceService::generateDailySessions('2026-12-01');
        $att = LessonAttendance::firstOrFail();
        $this->assertSame('ALPA', $att->status);
        $this->assertFalse($att->is_anomaly);

        // Student arrives on time at 06:55 and scans at gate -> lesson stays ALPA, anomaly flagged until teacher marks HADIR
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 6, 55, 0, 'Asia/Jakarta'));
        $guard = User::factory()->create(['role' => 'gate_guard']);
        $this->actingAs($guard)
            ->postJson('/gate/scanner/process', ['qr_token' => 'tok_5003'])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $att->refresh();
        $this->assertSame('ALPA', $att->status);
        $this->assertTrue($att->is_anomaly);

        // Teacher marks student HADIR in class -> anomaly clears & closing session does NOT send bolos warning
        $this->actingAs($teacherUser)
            ->postJson("/teacher/sessions/attendance/{$att->id}", ['status' => 'HADIR'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'status' => 'HADIR', 'is_anomaly' => false]);

        AttendanceService::closeSessionAuto($att->lessonSession);
        $this->assertFalse($att->fresh()->is_anomaly);
        $this->assertSame(0, NotificationLog::where('template_key', 'like', 'BOLOS_WARNING%')->count());
    }

    public function test_saturday_schedule_generates_session_and_holiday_blocks_gate_scan(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 7, 15, 0, 'Asia/Jakarta')); // Saturday (dayOfWeek=6)

        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $subject = Subject::create(['code' => 'PJK', 'name' => 'PJOK']);
        $slot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);
        $teacherUser = User::factory()->create(['role' => 'teacher']);
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'nip' => '3001', 'name' => 'Guru Olahraga']);

        Schedule::create([
            'day_of_week' => 6,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'time_slot_id' => $slot->id,
        ]);

        AttendanceService::generateDailySessions('2026-12-05');
        $this->assertSame(1, LessonSession::where('date', '2026-12-05')->count());

        // Holiday blocks gate scan with 422
        Holiday::create(['date' => '2026-12-05', 'description' => 'Hari Libur Nasional']);
        $student = Student::create(['nis' => '5004', 'name' => 'Sari', 'class_id' => $class->id, 'qr_token' => 'tok_5004']);
        $guard = User::factory()->create(['role' => 'gate_guard']);

        $this->actingAs($guard)
            ->postJson('/gate/scanner/process', ['qr_token' => $student->qr_token])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_bolos_notification_uses_whatsapp_service_and_deduplicates(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta'));

        config()->set('services.whatsapp.driver', 'webhook');
        config()->set('services.whatsapp.url', 'http://127.0.0.1:3001/send');
        config()->set('services.whatsapp.token', 'test-token');

        Http::fake([
            'http://127.0.0.1:3001/send' => Http::response(['status' => true], 200),
        ]);

        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $subject = Subject::create(['code' => 'FIS', 'name' => 'Fisika']);
        $slot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);
        $teacherUser = User::factory()->create(['role' => 'teacher']);
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'nip' => '4001', 'name' => 'Guru']);

        $schedule = Schedule::create([
            'day_of_week' => 2,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'time_slot_id' => $slot->id,
        ]);

        $student = Student::create(['nis' => '5005', 'name' => 'Dika', 'class_id' => $class->id, 'qr_token' => 'tok_5005']);
        $parent = User::factory()->create(['role' => 'parent', 'phone' => '081234567899']);
        $student->parents()->attach($parent->id, ['invite_code' => 'INV5005', 'linked_at' => now()]);

        $session = LessonSession::create([
            'schedule_id' => $schedule->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'date' => '2026-12-01',
            'start_time' => '07:00:00',
            'end_time' => '07:45:00',
            'status' => 'BERLANGSUNG',
        ]);

        $att = LessonAttendance::create([
            'lesson_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => 'ALPA',
            'source' => 'MANUAL',
            'method' => 'MANUAL',
            'is_anomaly' => true,
        ]);

        AttendanceService::sendBolosNotification($att);
        AttendanceService::sendBolosNotification($att); // second call must be deduplicated

        Http::assertSentCount(1);
        $this->assertSame(1, NotificationLog::where('recipient_id', $parent->id)->count());
        $this->assertDatabaseHas('notification_logs', [
            'recipient_id' => $parent->id,
            'status' => 'SENT',
        ]);
    }

    public function test_student_store_rejects_non_parent_email_and_subject_code_is_case_insensitive_unique(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@test.sch.id', 'phone' => '081111111111']);
        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);

        // Cross-role hijack prevention
        $this->actingAs($admin)
            ->post('/admin/students', [
                'nis' => '5006',
                'name' => 'Tes Hijack',
                'class_id' => $class->id,
                'parent_email' => 'admin@test.sch.id',
                'parent_phone' => '089999999999',
            ])
            ->assertSessionHasErrors('parent_email');

        $this->assertSame('081111111111', $admin->fresh()->phone);

        // Case-insensitive duplicate subject code rejected cleanly with validation error (not 500)
        Subject::create(['code' => 'MTK', 'name' => 'Matematika']);
        $this->actingAs($admin)
            ->post('/admin/subjects', [
                'code' => ' mtk ',
                'name' => 'Matematika Duplikat',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_parent_cannot_view_another_students_timeline(): void
    {
        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $student = Student::create(['nis' => '5007', 'name' => 'Anak Orang Lain', 'class_id' => $class->id, 'qr_token' => 'tok_5007']);
        $otherParent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($otherParent)
            ->get("/parent/students/{$student->id}/timeline")
            ->assertStatus(403);
    }
}
