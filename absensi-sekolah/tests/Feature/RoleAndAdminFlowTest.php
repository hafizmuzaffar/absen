<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\SchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAndAdminFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_seeder_runs_cleanly(): void
    {
        $this->seed(SchoolSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@sekolah.sch.id', 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['email' => 'gerbang@sekolah.sch.id', 'role' => 'gate_guard']);
        $this->assertDatabaseHas('users', ['email' => 'budi@sekolah.sch.id', 'role' => 'teacher']);
        $this->assertDatabaseHas('users', ['email' => 'parent1@sekolah.sch.id', 'role' => 'parent']);
        $this->assertSame(30, Student::count());
    }

    public function test_login_redirects_each_role_and_blocks_wrong_password(): void
    {
        $this->seed(SchoolSeeder::class);

        $this->get('/')->assertRedirect('/login');

        $this->post('/login', [
            'email' => 'admin@sekolah.sch.id',
            'password' => 'salah',
        ])->assertSessionHasErrors('email');

        $cases = [
            ['admin@sekolah.sch.id', '/admin/dashboard'],
            ['gerbang@sekolah.sch.id', '/gate/scanner'],
            ['budi@sekolah.sch.id', '/teacher/dashboard'],
            ['parent1@sekolah.sch.id', '/parent/dashboard'],
        ];

        foreach ($cases as [$email, $expectedRedirect]) {
            $this->post('/login', [
                'email' => $email,
                'password' => 'password',
            ])->assertRedirect($expectedRedirect);

            $this->post('/logout')->assertRedirect('/login');
        }
    }

    public function test_role_middleware_enforces_access_control(): void
    {
        $guard = User::factory()->create(['role' => 'gate_guard']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($guard)->get('/admin/dashboard')->assertStatus(403);
        $this->actingAs($teacher)->get('/admin/dashboard')->assertStatus(403);
        $this->actingAs($parent)->get('/admin/dashboard')->assertStatus(403);
        $this->actingAs($parent)->get('/gate/scanner')->assertStatus(403);
    }

    public function test_admin_student_search_and_class_filter_work_together(): void
    {
        $ay = AcademicYear::create(['name' => '2024/2025', 'is_active' => true]);
        $class1 = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $class2 = SchoolClass::create(['name' => 'X IPA 2', 'academic_year_id' => $ay->id]);

        Student::create(['nis' => '1001', 'name' => 'Aditya Kelas Satu', 'class_id' => $class1->id, 'qr_token' => 'tok1']);
        Student::create(['nis' => '1002', 'name' => 'Bayu Kelas Dua', 'class_id' => $class2->id, 'qr_token' => 'tok2']);

        $admin = User::factory()->create(['role' => 'admin']);

        // Searching Aditya inside class 2 MUST NOT return Aditya from class 1
        $this->actingAs($admin)
            ->get("/admin/students?search=Aditya&class_id={$class2->id}")
            ->assertStatus(200)
            ->assertDontSee('Aditya Kelas Satu')
            ->assertSee('Tidak ada murid.');

        // Searching Aditya inside class 1 MUST return Aditya
        $this->actingAs($admin)
            ->get("/admin/students?search=Aditya&class_id={$class1->id}")
            ->assertStatus(200)
            ->assertSee('Aditya Kelas Satu');
    }

    public function test_admin_regenerate_qr_invalidates_old_token_and_renders_pages(): void
    {
        $ay = AcademicYear::create(['name' => '2024/2025', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $student = Student::create([
            'nis' => '2001',
            'name' => 'Citra',
            'class_id' => $class->id,
            'qr_token' => 'old_qr_token',
            'qr_version' => 1,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post("/admin/students/{$student->id}/regenerate-qr")
            ->assertRedirect();

        $student->refresh();
        $this->assertSame(2, $student->qr_version);
        $this->assertNotSame('old_qr_token', $student->qr_token);

        // Old QR token must be rejected by gate scanner
        $this->actingAs($admin)
            ->postJson('/gate/scanner/process', ['qr_token' => 'old_qr_token'])
            ->assertStatus(404);

        // Print cards and notification logs pages render cleanly
        $this->actingAs($admin)->get('/admin/students/print-cards')->assertStatus(200)->assertSee('Citra');
        $this->actingAs($admin)->get('/admin/notifications')->assertStatus(200)->assertSee('Log Notifikasi WhatsApp');
    }
}
