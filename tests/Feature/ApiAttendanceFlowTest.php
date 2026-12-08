<?php

namespace Tests\Feature;

use App\Models\AbsenceRequest;
use App\Models\AttendanceSession;
use App\Models\ClassStudent;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAttendanceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_database_seeder_runs_cleanly_with_correct_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@school.com', 'role' => 'ADMIN']);
        $this->assertDatabaseHas('users', ['email' => 'teacher@school.com', 'role' => 'TEACHER']);
        $this->assertDatabaseHas('users', ['email' => 'parent@school.com', 'role' => 'PARENT']);
        $this->assertSame(5, User::where('role', 'STUDENT')->count());
        $this->assertSame(5, Student::count());
    }

    public function test_login_checks_is_active_and_updates_last_login_at(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/auth/login', [
            'email' => 'teacher@school.com',
            'password' => 'wrong',
        ])->assertStatus(401);

        $res = $this->postJson('/api/auth/login', [
            'email' => 'teacher@school.com',
            'password' => 'password',
        ])->assertStatus(200)
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']]);

        $teacher = User::where('email', 'teacher@school.com')->firstOrFail();
        $this->assertNotNull($teacher->last_login_at);

        // Inactive user cannot log in
        $teacher->forceFill(['is_active' => false])->save();
        $this->postJson('/api/auth/login', [
            'email' => 'teacher@school.com',
            'password' => 'password',
        ])->assertStatus(403);

        // Inactive user's existing token is also rejected by role middleware
        $this->withToken($res->json('token'))
            ->getJson('/api/auth/me')
            ->assertStatus(403);
    }

    public function test_student_cannot_access_staff_endpoints_or_approve_absence_requests(): void
    {
        $this->seed(DatabaseSeeder::class);

        $studentUser = User::where('role', 'STUDENT')->firstOrFail();
        $absenceReq = AbsenceRequest::firstOrFail();
        $session = AttendanceSession::firstOrFail();
        $class = SchoolClass::firstOrFail();
        $subject = Subject::firstOrFail();

        $this->actingAs($studentUser, 'sanctum');

        $this->getJson('/api/classes')->assertStatus(403);
        $this->postJson('/api/attendance/sessions', [
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'attendance_date' => '2026-12-01',
        ])->assertStatus(403);
        $this->postJson('/api/attendance/scan', [
            'session_id' => $session->id,
            'code' => 'STU-ANDI001',
        ])->assertStatus(403);
        $this->getJson('/api/absence-requests')->assertStatus(403);
        $this->postJson("/api/absence-requests/{$absenceReq->id}/approve")->assertStatus(403);
        $this->postJson("/api/absence-requests/{$absenceReq->id}/reject", ['reason' => 'No'])->assertStatus(403);
    }

    public function test_teacher_can_open_session_scan_students_with_wib_lateness_and_list_attendances(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 5, 0, 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $teacherUser = User::where('role', 'TEACHER')->firstOrFail();
        $class = SchoolClass::firstOrFail();
        $subject = Subject::firstOrFail();
        $students = Student::orderBy('student_code')->get();
        $student1 = $students[0];
        $student2 = $students[1];
        $unenrolledStudent = $students[2];

        // Enroll student1 and student2 in class
        ClassStudent::firstOrCreate([
            'class_id' => $class->id,
            'student_id' => $student1->id,
            'academic_year_id' => $class->academic_year_id,
        ], ['status' => 'ACTIVE']);
        ClassStudent::firstOrCreate([
            'class_id' => $class->id,
            'student_id' => $student2->id,
            'academic_year_id' => $class->academic_year_id,
        ], ['status' => 'ACTIVE']);

        $this->actingAs($teacherUser, 'sanctum');

        // Classes list works with subjects and academic_year_id
        $this->getJson('/api/classes')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => [['id', 'name', 'academic_year_id', 'subject_id', 'subjects']]]);

        // Open session for a new date (2026-12-02) -> creates new session (201)
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 7, 5, 0, 'Asia/Jakarta'));
        $openRes = $this->postJson('/api/attendance/sessions', [
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'attendance_date' => '2026-12-02',
            'open_time' => '07:00',
            'close_time' => '08:00',
            'late_threshold' => '07:10',
        ])->assertStatus(201);

        $sessionId = $openRes->json('data.id');
        $this->assertNotEmpty($sessionId);

        // Calling openSession again for the same class/subject/date reuses the existing OPEN session (200)
        $this->postJson('/api/attendance/sessions', [
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'attendance_date' => '2026-12-02',
        ])->assertStatus(200)
            ->assertJsonPath('data.id', $sessionId);

        // Scan student1 at 07:05 WIB -> PRESENT
        $this->postJson('/api/attendance/scan', [
            'session_id' => $sessionId,
            'code' => $student1->student_code,
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'PRESENT')
            ->assertJsonPath('data.student_name', $student1->name);

        // Duplicate scan -> 409
        $this->postJson('/api/attendance/scan', [
            'session_id' => $sessionId,
            'code' => $student1->student_code,
        ])->assertStatus(409);

        // Unenrolled student -> 422
        $this->postJson('/api/attendance/scan', [
            'session_id' => $sessionId,
            'code' => $unenrolledStudent->student_code,
        ])->assertStatus(422);

        // Scan student2 at 07:20 WIB -> LATE
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 7, 20, 0, 'Asia/Jakarta'));
        $this->postJson('/api/attendance/scan', [
            'session_id' => $sessionId,
            'code' => $student2->student_code,
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'LATE');

        // Session list endpoint works and returns student_name
        $this->getJson("/api/attendance/sessions/{$sessionId}/list")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'student_name', 'status']]]);

        // Dashboard stats work via SQL aggregation for 2026-12-02 (1 PRESENT + 1 LATE)
        $this->getJson('/api/dashboard/stats')
            ->assertStatus(200)
            ->assertJsonPath('data.present', 1)
            ->assertJsonPath('data.late', 1);

        // Parent role receives children-only summary (NOT school-wide total_students)
        $parentUser = User::where('role', 'PARENT')->firstOrFail();
        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/dashboard/stats')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['total_children', 'total_present', 'total_late']])
            ->assertJsonMissingPath('data.total_students');
    }

    public function test_student_dashboard_history_and_self_scan(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 5, 0, 'Asia/Jakarta'));
        $this->seed(DatabaseSeeder::class);

        $student = Student::where('student_code', 'STU-SITI002')->firstOrFail();
        $studentUser = User::findOrFail($student->user_id);
        $class = SchoolClass::firstOrFail();
        $subject = Subject::firstOrFail();
        $teacherUser = User::where('role', 'TEACHER')->firstOrFail();

        ClassStudent::firstOrCreate([
            'class_id' => $class->id,
            'student_id' => $student->id,
            'academic_year_id' => $class->academic_year_id,
        ], ['status' => 'ACTIVE']);

        $session = AttendanceSession::create([
            'class_id' => $class->id,
            'teacher_id' => $teacherUser->teacher->id,
            'subject_id' => $subject->id,
            'academic_year_id' => $class->academic_year_id,
            'attendance_date' => '2026-12-01',
            'open_time' => '07:00',
            'close_time' => '08:00',
            'late_threshold' => '07:10',
            'status' => 'OPEN',
        ]);

        $this->actingAs($studentUser, 'sanctum');

        // Wrong code -> 403
        $this->postJson('/api/student/scan', [
            'session_id' => $session->id,
            'code' => 'STU-ANDI001',
        ])->assertStatus(403);

        // Own code -> 201 PRESENT
        $this->postJson('/api/student/scan', [
            'session_id' => $session->id,
            'code' => $student->student_code,
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'PRESENT');

        // History includes session.subject_name
        $this->getJson('/api/student/attendance')
            ->assertStatus(200)
            ->assertJsonPath('data.0.session.subject_name', $subject->name);

        // Student dashboard stats
        $this->getJson('/api/dashboard/stats')
            ->assertStatus(200)
            ->assertJsonPath('data.total_present', 1);
    }

    public function test_absence_request_review_guards_and_validation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $teacherUser = User::where('role', 'TEACHER')->firstOrFail();
        $req = AbsenceRequest::firstOrFail();

        $this->actingAs($teacherUser, 'sanctum');

        $this->getJson('/api/absence-requests')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => [['id', 'student_name', 'type', 'status']]]);

        // Reject without reason fails validation (422)
        $this->postJson("/api/absence-requests/{$req->id}/reject", [])
            ->assertStatus(422);

        // Approve succeeds
        $this->postJson("/api/absence-requests/{$req->id}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'APPROVED');

        // Re-approving or rejecting an already-reviewed request is blocked (422)
        $this->postJson("/api/absence-requests/{$req->id}/approve")
            ->assertStatus(422);

        $this->postJson("/api/absence-requests/{$req->id}/reject", ['reason' => 'Too late'])
            ->assertStatus(422);
    }
}
