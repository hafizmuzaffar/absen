<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMasterDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_crud_subjects(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Create
        $this->actingAs($admin)
            ->post('/admin/subjects', ['code' => 'fis', 'name' => 'Fisika'])
            ->assertRedirect('/admin/subjects');

        $subject = Subject::where('code', 'FIS')->first();
        $this->assertNotNull($subject);
        $this->assertSame('Fisika', $subject->name);

        // Index
        $this->actingAs($admin)
            ->get('/admin/subjects')
            ->assertStatus(200)
            ->assertSee('FIS')
            ->assertSee('Fisika');

        // Duplicate code rejected
        $this->actingAs($admin)
            ->post('/admin/subjects', ['code' => 'FIS', 'name' => 'Fisika 2'])
            ->assertSessionHasErrors('code');

        // Update
        $this->actingAs($admin)
            ->put("/admin/subjects/{$subject->id}", ['code' => 'kim', 'name' => 'Kimia'])
            ->assertRedirect('/admin/subjects');

        $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'code' => 'KIM', 'name' => 'Kimia']);

        // Delete
        $this->actingAs($admin)
            ->delete("/admin/subjects/{$subject->id}")
            ->assertRedirect('/admin/subjects');

        $this->assertDatabaseMissing('subjects', ['id' => $subject->id]);
    }

    public function test_admin_can_crud_classes_and_cannot_delete_non_empty_class(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ay = AcademicYear::create(['name' => '2025/2026 Ganjil', 'is_active' => true]);

        // Create
        $this->actingAs($admin)
            ->post('/admin/classes', ['name' => 'XI IPA 1', 'academic_year_id' => $ay->id])
            ->assertRedirect('/admin/classes');

        $cls = SchoolClass::where('name', 'XI IPA 1')->first();
        $this->assertNotNull($cls);

        // Index
        $this->actingAs($admin)
            ->get('/admin/classes')
            ->assertStatus(200)
            ->assertSee('XI IPA 1');

        // Update
        $this->actingAs($admin)
            ->put("/admin/classes/{$cls->id}", ['name' => 'XI IPA 2', 'academic_year_id' => $ay->id])
            ->assertRedirect('/admin/classes');

        $this->assertDatabaseHas('classes', ['id' => $cls->id, 'name' => 'XI IPA 2']);

        // Attach student -> delete must be blocked
        $student = Student::create([
            'nis' => '2026999',
            'name' => 'Murid Uji',
            'class_id' => $cls->id,
            'qr_token' => 'tok_999',
        ]);

        $this->actingAs($admin)
            ->delete("/admin/classes/{$cls->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('classes', ['id' => $cls->id]);

        // Remove student -> delete succeeds
        $student->delete();
        $this->actingAs($admin)
            ->delete("/admin/classes/{$cls->id}")
            ->assertRedirect('/admin/classes');
        $this->assertDatabaseMissing('classes', ['id' => $cls->id]);
    }

    public function test_admin_can_crud_students_with_parent_whatsapp(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ay = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $cls1 = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $cls2 = SchoolClass::create(['name' => 'X IPA 2', 'academic_year_id' => $ay->id]);

        // Create student + parent WA
        $this->actingAs($admin)
            ->post('/admin/students', [
                'nis' => '2026888',
                'name' => 'Rizky Baru',
                'class_id' => $cls1->id,
                'parent_name' => 'Bapak Rizky',
                'parent_phone' => '089517828039',
            ])
            ->assertRedirect('/admin/students');

        $student = Student::with('parents')->where('nis', '2026888')->first();
        $this->assertNotNull($student);
        $this->assertNotEmpty($student->qr_token);
        $this->assertCount(1, $student->parents);
        $this->assertSame('089517828039', $student->parents->first()->phone);

        // Update student class and parent phone
        $this->actingAs($admin)
            ->put("/admin/students/{$student->id}", [
                'nis' => '2026888',
                'name' => 'Rizky Updated',
                'class_id' => $cls2->id,
                'parent_name' => 'Ibu Rizky',
                'parent_phone' => '081200001111',
            ])
            ->assertRedirect('/admin/students');

        $student->refresh()->load('parents');
        $this->assertSame('Rizky Updated', $student->name);
        $this->assertSame($cls2->id, $student->class_id);
        $this->assertSame('Ibu Rizky', $student->parents->first()->name);
        $this->assertSame('081200001111', $student->parents->first()->phone);

        // Delete student
        $this->actingAs($admin)
            ->delete("/admin/students/{$student->id}")
            ->assertRedirect('/admin/students');

        $this->assertDatabaseMissing('students', ['id' => $student->id]);
    }

    public function test_non_admin_cannot_access_master_data(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)->get('/admin/subjects')->assertStatus(403);
        $this->actingAs($teacher)->get('/admin/classes')->assertStatus(403);
        $this->actingAs($teacher)->post('/admin/students', [])->assertStatus(403);
    }
}
