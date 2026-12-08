<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GateAttendance;
use App\Models\NotificationLog;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AttendanceFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createStudentWithParent(string $nis = '2026001', string $qr = 'test_token_123', string $parentPhone = '081234567890'): array
    {
        $ay = AcademicYear::create(['name' => '2024/2025', 'is_active' => true]);
        $class = SchoolClass::create(['name' => 'X IPA 1', 'academic_year_id' => $ay->id]);
        $student = Student::create([
            'nis' => $nis,
            'name' => 'Aditya Pratama',
            'class_id' => $class->id,
            'qr_token' => $qr,
            'qr_version' => 1,
        ]);

        $parent = User::create([
            'name' => 'Wali Aditya',
            'email' => 'wali.aditya@sekolah.sch.id',
            'password' => 'password',
            'role' => 'parent',
            'phone' => $parentPhone,
        ]);

        $student->parents()->attach($parent->id, [
            'invite_code' => 'INV12345',
            'linked_at' => now(),
        ]);

        Setting::updateOrCreate(['key' => 'school_start_time'], ['value' => '07:00']);
        Setting::updateOrCreate(['key' => 'late_tolerance_minutes'], ['value' => '15']);

        return [$student, $parent, $class];
    }

    public function test_application_timezone_is_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_gate_scanner_and_duplicate_prevention(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 10, 0, 'Asia/Jakarta'));

        [$student] = $this->createStudentWithParent();
        $guard = User::factory()->create(['role' => 'gate_guard']);

        // First scan (on time -> HADIR)
        $response = $this->actingAs($guard)->postJson('/gate/scanner/process', [
            'qr_token' => $student->qr_token,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'notifications_count' => 1,
                'student' => [
                    'name' => 'Aditya Pratama',
                    'status' => 'HADIR',
                ],
            ]);

        // Second scan (duplicate prevention)
        $response2 = $this->actingAs($guard)->postJson('/gate/scanner/process', [
            'qr_token' => $student->qr_token,
        ]);

        $response2->assertStatus(200)
            ->assertJson(['success' => false, 'already_absen' => true]);

        $this->assertSame(1, GateAttendance::count());
    }

    public function test_gate_scanner_marks_terlambat_after_tolerance_in_wib(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 30, 0, 'Asia/Jakarta'));

        [$student] = $this->createStudentWithParent('2026002', 'late_token');
        $guard = User::factory()->create(['role' => 'gate_guard']);

        $response = $this->actingAs($guard)->postJson('/gate/scanner/process', [
            'nis' => $student->nis,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'student' => [
                    'status' => 'TERLAMBAT',
                ],
            ]);

        $this->assertDatabaseHas('gate_attendances', [
            'student_id' => $student->id,
            'date' => '2026-12-01',
            'status' => 'TERLAMBAT',
            'method' => 'MANUAL',
        ]);
    }

    public function test_gate_scanner_returns_404_for_unknown_student(): void
    {
        $guard = User::factory()->create(['role' => 'gate_guard']);

        $this->actingAs($guard)
            ->postJson('/gate/scanner/process', ['nis' => 'TIDAK_ADA'])
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function test_gate_scan_sends_whatsapp_notification_via_fonnte_gateway(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 6, 55, 0, 'Asia/Jakarta'));

        config()->set('services.whatsapp.driver', 'fonnte');
        config()->set('services.whatsapp.url', 'https://api.fonnte.com/send');
        config()->set('services.whatsapp.token', 'secret-test-token');

        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true, 'detail' => 'success! message in queue'], 200),
        ]);

        [$student, $parent] = $this->createStudentWithParent('2026003', 'wa_token', '081299998888');
        $guard = User::factory()->create(['role' => 'gate_guard']);

        $this->actingAs($guard)
            ->postJson('/gate/scanner/process', ['qr_token' => 'wa_token'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'notifications_count' => 1]);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->hasHeader('Authorization', 'secret-test-token')
                && $request['target'] === '6281299998888'
                && str_contains($request['message'], 'Aditya Pratama')
                && str_contains($request['message'], 'WIB');
        });

        $this->assertDatabaseHas('notification_logs', [
            'recipient_id' => $parent->id,
            'channel' => 'WHATSAPP',
            'template_key' => 'gate_check_in',
            'status' => 'SENT',
        ]);
    }

    public function test_gate_scan_still_succeeds_if_whatsapp_gateway_fails(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 5, 0, 'Asia/Jakarta'));

        config()->set('services.whatsapp.driver', 'fonnte');
        config()->set('services.whatsapp.url', 'https://api.fonnte.com/send');
        config()->set('services.whatsapp.token', 'bad-token');

        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => false, 'reason' => 'invalid token'], 200),
        ]);

        [$student, $parent] = $this->createStudentWithParent('2026004', 'wa_fail_token', '081277776666');
        $guard = User::factory()->create(['role' => 'gate_guard']);

        $this->actingAs($guard)
            ->postJson('/gate/scanner/process', ['qr_token' => 'wa_fail_token'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'notifications_count' => 1]);

        $log = NotificationLog::where('recipient_id', $parent->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('FAILED', $log->status);
        $this->assertSame('invalid token', $log->error_message);
    }
}
