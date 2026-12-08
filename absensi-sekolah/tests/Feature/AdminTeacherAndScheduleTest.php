<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\LessonSession;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimeSlot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTeacherAndScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_crud_teachers_and_new_teacher_can_login(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Create teacher
        $this->actingAs($admin)
            ->post('/admin/teachers', [
                'nip' => '199201012020011001',
                'name' => 'Hendra Wijaya, S.Pd.',
                'email' => 'hendra@sekolah.sch.id',
                'phone' => '081234567899',
                'password' => 'rahasia123',
            ])
            ->assertRedirect('/admin/teachers');

        $teacher = Teacher::with('user')->where('nip', '199201012020011001')->first();
        $this->assertNotNull($teacher);
        $this->assertSame('teacher', $teacher->user->role);

        // Index renders teacher
        $this->actingAs($admin)
            ->get('/admin/teachers')
            ->assertStatus(200)
            ->assertSee('Hendra Wijaya, S.Pd.');

        // Update teacher
        $this->actingAs($admin)
            ->put("/admin/teachers/{$teacher->id}", [
                'nip' => '199201012020011001',
                'name' => 'Hendra Wijaya, M.Pd.',
                'email' => 'hendra@sekolah.sch.id',
                'phone' => '081299990000',
            ])
            ->assertRedirect('/admin/teachers');

        $this->assertDatabaseHas('teachers', ['id' => $teacher->id, 'name' => 'Hendra Wijaya, M.Pd.']);
        $this->assertDatabaseHas('users', ['id' => $teacher->user_id, 'phone' => '081299990000']);

        // Verify newly created teacher can log in and access teacher dashboard
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'hendra@sekolah.sch.id',
            'password' => 'rahasia123',
        ])->assertRedirect('/teacher/dashboard');

        $this->get('/teacher/dashboard')->assertStatus(200);

        // Delete teacher
        $this->actingAs($admin)
            ->delete("/admin/teachers/{$teacher->id}")
            ->assertRedirect('/admin/teachers');

        $this->assertDatabaseMissing('teachers', ['id' => $teacher->id]);
        $this->assertDatabaseMissing('users', ['id' => $teacher->user_id]);
    }

    public function test_admin_schedule_crud_and_conflict_prevention(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $cls1 = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $cls2 = SchoolClass::create(['name' => 'X IPA 2', 'academic_year_id' => $ay->id]);
        $subj1 = Subject::create(['code' => 'MTK', 'name' => 'Matematika']);
        $subj2 = Subject::create(['code' => 'FIS', 'name' => 'Fisika']);
        $slot1 = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);
        $slot2 = TimeSlot::create(['slot_number' => 2, 'start_time' => '07:45:00', 'end_time' => '08:30:00']);

        $u1 = User::factory()->create(['role' => 'teacher']);
        $u2 = User::factory()->create(['role' => 'teacher']);
        $t1 = Teacher::create(['user_id' => $u1->id, 'nip' => '1001', 'name' => 'Guru Satu']);
        $t2 = Teacher::create(['user_id' => $u2->id, 'nip' => '1002', 'name' => 'Guru Dua']);

        // Create schedule
        $this->actingAs($admin)
            ->post('/admin/schedules', [
                'day_of_week' => 1,
                'class_id' => $cls1->id,
                'subject_id' => $subj1->id,
                'teacher_id' => $t1->id,
                'time_slot_id' => $slot1->id,
            ])
            ->assertRedirect('/admin/schedules');

        $schedule = Schedule::first();
        $this->assertNotNull($schedule);

        // Class conflict: same day + slot + class with different teacher -> rejected
        $this->actingAs($admin)
            ->post('/admin/schedules', [
                'day_of_week' => 1,
                'class_id' => $cls1->id,
                'subject_id' => $subj2->id,
                'teacher_id' => $t2->id,
                'time_slot_id' => $slot1->id,
            ])
            ->assertSessionHas('error');

        // Teacher conflict: same day + slot + teacher in different class -> rejected
        $this->actingAs($admin)
            ->post('/admin/schedules', [
                'day_of_week' => 1,
                'class_id' => $cls2->id,
                'subject_id' => $subj2->id,
                'teacher_id' => $t1->id,
                'time_slot_id' => $slot1->id,
            ])
            ->assertSessionHas('error');

        // Teacher with active schedule cannot be deleted
        $this->actingAs($admin)
            ->delete("/admin/teachers/{$t1->id}")
            ->assertSessionHas('error');

        // Subject used in schedule cannot be deleted
        $this->actingAs($admin)
            ->delete("/admin/subjects/{$subj1->id}")
            ->assertSessionHas('error');

        // Update schedule to slot 2 succeeds
        $this->actingAs($admin)
            ->put("/admin/schedules/{$schedule->id}", [
                'day_of_week' => 1,
                'class_id' => $cls1->id,
                'subject_id' => $subj2->id,
                'teacher_id' => $t1->id,
                'time_slot_id' => $slot2->id,
            ])
            ->assertRedirect('/admin/schedules');

        $this->assertDatabaseHas('schedules', ['id' => $schedule->id, 'time_slot_id' => $slot2->id, 'subject_id' => $subj2->id]);

        // Delete schedule succeeds when no lesson session exists
        $this->actingAs($admin)
            ->delete("/admin/schedules/{$schedule->id}")
            ->assertRedirect('/admin/schedules');

        $this->assertDatabaseMissing('schedules', ['id' => $schedule->id]);
    }

    public function test_full_master_data_flow_connects_to_teacher_dashboard_and_session(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta')); // Tuesday = 2

        $admin = User::factory()->create(['role' => 'admin']);
        $ay = AcademicYear::create(['name' => '2025/2026 Genap', 'is_active' => true]);
        $slot = TimeSlot::create(['slot_number' => 1, 'start_time' => '07:00:00', 'end_time' => '07:45:00']);

        // 1. Admin creates Master Kelas
        $this->actingAs($admin)->post('/admin/classes', [
            'name' => 'XII IPA Khusus',
            'academic_year_id' => $ay->id,
        ])->assertRedirect('/admin/classes');
        $cls = SchoolClass::where('name', 'XII IPA Khusus')->firstOrFail();

        // 2. Admin creates Master Pelajaran
        $this->actingAs($admin)->post('/admin/subjects', [
            'code' => 'BIO',
            'name' => 'Biologi Terapan',
        ])->assertRedirect('/admin/subjects');
        $subj = Subject::where('code', 'BIO')->firstOrFail();

        // 3. Admin creates Master Guru
        $this->actingAs($admin)->post('/admin/teachers', [
            'nip' => '19990001',
            'name' => 'Dr. Sari Biologi',
            'email' => 'sari@sekolah.sch.id',
            'password' => 'password',
        ])->assertRedirect('/admin/teachers');
        $teacher = Teacher::with('user')->where('nip', '19990001')->firstOrFail();

        // 4. Admin creates Master Murid in that brand-new class
        $this->actingAs($admin)->post('/admin/students', [
            'nis' => '2026777',
            'name' => 'Bintang Baru',
            'class_id' => $cls->id,
            'parent_name' => 'Wali Bintang',
            'parent_phone' => '089517828039',
        ])->assertRedirect('/admin/students');

        // 5. Admin creates Master Jadwal connecting Class + Subject + Teacher for Tuesday
        $this->actingAs($admin)->post('/admin/schedules', [
            'day_of_week' => 2,
            'class_id' => $cls->id,
            'subject_id' => $subj->id,
            'teacher_id' => $teacher->id,
            'time_slot_id' => $slot->id,
        ])->assertRedirect('/admin/schedules');
        $schedule = Schedule::firstOrFail();

        // 6. Newly created Teacher sees the new Class & Subject on Teacher Dashboard and opens attendance session
        $this->actingAs($teacher->user)
            ->get('/teacher/dashboard')
            ->assertStatus(200)
            ->assertSee('XII IPA Khusus')
            ->assertSee('Biologi Terapan');

        $this->actingAs($teacher->user)
            ->post("/teacher/sessions/{$schedule->id}/start")
            ->assertRedirect();

        $session = LessonSession::firstOrFail();
        $this->actingAs($teacher->user)
            ->get(route('teacher.session.manage', $session->id))
            ->assertStatus(200)
            ->assertSee('Bintang Baru')
            ->assertSee('Biologi Terapan');
    }
}
