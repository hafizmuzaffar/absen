<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GateAttendance;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimeSlot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherAndParentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedAcademicScenario(): array
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta')); // Tuesday (dayOfWeek = 2)

        $ay = AcademicYear::create(['name' => '2024/2025', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika']);
        $slot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);

        $teacherUser = User::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@test.sch.id',
            'password' => 'password',
            'role' => 'teacher',
        ]);
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'nip' => '111', 'name' => 'Budi Santoso']);

        $otherTeacherUser = User::create([
            'name' => 'Siti Aminah',
            'email' => 'siti@test.sch.id',
            'password' => 'password',
            'role' => 'teacher',
        ]);
        $otherTeacher = Teacher::create(['user_id' => $otherTeacherUser->id, 'nip' => '222', 'name' => 'Siti Aminah']);

        $schedule = Schedule::create([
            'day_of_week' => 2, // Tuesday
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'time_slot_id' => $slot->id,
        ]);

        $student1 = Student::create(['nis' => '3001', 'name' => 'Dian', 'class_id' => $class->id, 'qr_token' => 'qr_dian']);
        $student2 = Student::create(['nis' => '3002', 'name' => 'Eka', 'class_id' => $class->id, 'qr_token' => 'qr_eka']);

        $parent1 = User::create([
            'name' => 'Wali Dian',
            'email' => 'wali.dian@test.sch.id',
            'password' => 'password',
            'role' => 'parent',
            'phone' => '081111111111',
        ]);
        $student1->parents()->attach($parent1->id, ['invite_code' => 'CODE1', 'linked_at' => now()]);

        return compact('teacherUser', 'teacher', 'otherTeacherUser', 'schedule', 'student1', 'student2', 'parent1');
    }

    public function test_teacher_session_lifecycle_anomaly_and_close_protection(): void
    {
        $data = $this->seedAcademicScenario();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        // Student 1 already scanned gate today
        GateAttendance::create([
            'student_id' => $data['student1']->id,
            'date' => $today,
            'scan_time' => Carbon::create(2026, 12, 1, 6, 55, 0, 'Asia/Jakarta'),
            'status' => 'HADIR',
            'method' => 'QR',
        ]);

        // Teacher dashboard shows schedule
        $this->actingAs($data['teacherUser'])
            ->get('/teacher/dashboard')
            ->assertStatus(200)
            ->assertSee('Matematika')
            ->assertSee('X IPA 1');

        // Admin can also open teacher dashboard without 403
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/teacher/dashboard')->assertStatus(200);

        // Other teacher cannot start this schedule
        $this->actingAs($data['otherTeacherUser'])
            ->post("/teacher/sessions/{$data['schedule']->id}/start")
            ->assertStatus(403);

        // Owner teacher starts session
        $startRes = $this->actingAs($data['teacherUser'])
            ->post("/teacher/sessions/{$data['schedule']->id}/start");

        $session = LessonSession::first();
        $this->assertNotNull($session);
        $startRes->assertRedirect(route('teacher.session.manage', $session->id));

        // Manage page renders cleanly and shows anomaly for student1 (gate scanned + ALPA)
        $this->actingAs($data['teacherUser'])
            ->get(route('teacher.session.manage', $session->id))
            ->assertStatus(200)
            ->assertSee('Dian')
            ->assertSee('Eka');

        $att1 = LessonAttendance::where('lesson_session_id', $session->id)
            ->where('student_id', $data['student1']->id)
            ->first();
        $this->assertTrue($att1->is_anomaly);

        // Mark student1 as HADIR -> is_anomaly becomes false
        $this->actingAs($data['teacherUser'])
            ->postJson("/teacher/sessions/attendance/{$att1->id}", ['status' => 'HADIR'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'status' => 'HADIR', 'is_anomaly' => false]);

        $att1->refresh();
        $this->assertSame('HADIR', $att1->status);
        $this->assertFalse($att1->is_anomaly);

        // Close session
        $this->actingAs($data['teacherUser'])
            ->post("/teacher/sessions/{$session->id}/close")
            ->assertRedirect(route('teacher.dashboard'));

        // Updating attendance on closed session is blocked (422)
        $this->actingAs($data['teacherUser'])
            ->postJson("/teacher/sessions/attendance/{$att1->id}", ['status' => 'ALPA'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame('HADIR', $att1->fresh()->status);
    }

    public function test_parent_dashboard_history_and_authorization(): void
    {
        $data = $this->seedAcademicScenario();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        GateAttendance::create([
            'student_id' => $data['student1']->id,
            'date' => $today,
            'scan_time' => Carbon::create(2026, 12, 1, 7, 25, 0, 'Asia/Jakarta'),
            'status' => 'TERLAMBAT',
            'method' => 'QR',
        ]);

        // Parent dashboard shows TERLAMBAT cleanly (not "HADIR ... - Status: TERLAMBAT")
        $this->actingAs($data['parent1'])
            ->get('/parent/dashboard')
            ->assertStatus(200)
            ->assertSee('Dian')
            ->assertSee('TERLAMBAT (Pukul 07:25 WIB)')
            ->assertDontSee('HADIR (Pukul');

        // Parent can view own child's history
        $this->actingAs($data['parent1'])
            ->get("/parent/students/{$data['student1']->id}/history")
            ->assertStatus(200)
            ->assertSee('Riwayat Kehadiran: Dian')
            ->assertSee('TERLAMBAT');

        // Parent CANNOT view another student's history
        $this->actingAs($data['parent1'])
            ->get("/parent/students/{$data['student2']->id}/history")
            ->assertStatus(403);

        // Admin CAN view any student's history and parent dashboard
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/parent/dashboard')->assertStatus(200);
        $this->actingAs($admin)->get("/parent/students/{$data['student2']->id}/history")->assertStatus(200);
    }

    public function test_teacher_lesson_qr_scanner_validates_class_duplicates_lateness_and_closed_session(): void
    {
        $data = $this->seedAcademicScenario();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        // Create student in ANOTHER class
        $otherClass = SchoolClass::create(['name' => 'X IPS 1', 'academic_year_id' => $data['schedule']->schoolClass->academic_year_id]);
        $outsider = Student::create(['nis' => '9991', 'name' => 'Murid Kelas Lain', 'class_id' => $otherClass->id, 'qr_token' => 'qr_outsider']);

        // Student 1 already scanned gate today
        GateAttendance::create([
            'student_id' => $data['student1']->id,
            'date' => $today,
            'scan_time' => Carbon::create(2026, 12, 1, 6, 55, 0, 'Asia/Jakarta'),
            'status' => 'HADIR',
            'method' => 'QR',
        ]);

        // Teacher opens session at 08:00 WIB
        $this->actingAs($data['teacherUser'])->post("/teacher/sessions/{$data['schedule']->id}/start")->assertRedirect();
        $session = LessonSession::firstOrFail();

        // 1. Scan student1 via QR within 15 min -> HADIR, method=QR, is_anomaly=false
        $this->actingAs($data['teacherUser'])
            ->postJson("/teacher/sessions/{$session->id}/scan", ['qr_token' => 'qr_dian'])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'attendance' => [
                    'name' => 'Dian',
                    'status' => 'HADIR',
                    'method' => 'QR',
                    'is_anomaly' => false,
                ],
            ]);

        $this->assertDatabaseHas('lesson_attendances', [
            'lesson_session_id' => $session->id,
            'student_id' => $data['student1']->id,
            'status' => 'HADIR',
            'method' => 'QR',
            'is_anomaly' => 0,
        ]);

        // 2. Duplicate QR scan -> already_absen
        $this->actingAs($data['teacherUser'])
            ->postJson("/teacher/sessions/{$session->id}/scan", ['qr_token' => 'qr_dian'])
            ->assertStatus(200)
            ->assertJson(['success' => false, 'already_absen' => true]);

        // 3. Student from another class -> 422 rejected
        $this->actingAs($data['teacherUser'])
            ->postJson("/teacher/sessions/{$session->id}/scan", ['qr_token' => 'qr_outsider'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // 4. Other teacher cannot scan into this session -> 403
        $this->actingAs($data['otherTeacherUser'])
            ->postJson("/teacher/sessions/{$session->id}/scan", ['nis' => '3002'])
            ->assertStatus(403);

        // 5. Scan student2 20 minutes after opened_at -> TERLAMBAT
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 20, 0, 'Asia/Jakarta'));
        $this->actingAs($data['teacherUser'])
            ->postJson("/teacher/sessions/{$session->id}/scan", ['nis' => '3002'])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'attendance' => [
                    'name' => 'Eka',
                    'status' => 'TERLAMBAT',
                    'method' => 'MANUAL',
                ],
            ]);

        // 6. Close session -> further scan blocked with 422
        $this->actingAs($data['teacherUser'])->post("/teacher/sessions/{$session->id}/close")->assertRedirect();
        $this->actingAs($data['teacherUser'])
            ->postJson("/teacher/sessions/{$session->id}/scan", ['nis' => '3002'])
            ->assertStatus(422);
    }
}
