<?php

use App\Http\Controllers\Admin\ClassOverviewController;
use App\Http\Controllers\Admin\NotificationLogController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\SchoolClassController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\TeacherController as AdminTeacherController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GateController;
use App\Http\Controllers\ParentController;
use App\Http\Controllers\TeacherController;
use App\Models\NotificationLog;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:30,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    return match (auth()->user()->role) {
        'admin' => redirect()->route('admin.dashboard'),
        'gate_guard' => redirect()->route('gate.scanner'),
        'teacher' => redirect()->route('teacher.dashboard'),
        'parent' => redirect()->route('parent.dashboard'),
        default => redirect()->route('login'),
    };
});

// Admin Routes
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', function () {
        return view('admin.dashboard', [
            'totalStudents' => Student::count(),
            'totalClasses' => SchoolClass::count(),
            'totalSubjects' => Subject::count(),
            'totalTeachers' => Teacher::count(),
            'totalSchedules' => Schedule::count(),
            'totalNotifications' => NotificationLog::count(),
        ]);
    })->name('dashboard');

    // Master Murid & QR
    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
    Route::post('/students/{student}/regenerate-qr', [StudentController::class, 'regenerateQr'])->name('students.regenerate-qr');
    Route::get('/students/print-cards', [StudentController::class, 'printCards'])->name('students.print-cards');

    // Master Kelas
    Route::get('/classes', [SchoolClassController::class, 'index'])->name('classes.index');
    Route::post('/classes', [SchoolClassController::class, 'store'])->name('classes.store');
    Route::put('/classes/{schoolClass}', [SchoolClassController::class, 'update'])->name('classes.update');
    Route::delete('/classes/{schoolClass}', [SchoolClassController::class, 'destroy'])->name('classes.destroy');

    // Ringkasan & Matriks Kelas Harian
    Route::get('/classes-overview', [ClassOverviewController::class, 'index'])->name('classes.overview');
    Route::get('/classes/{class}/matrix', [ClassOverviewController::class, 'matrix'])->name('classes.matrix');

    // Master Mata Pelajaran
    Route::get('/subjects', [SubjectController::class, 'index'])->name('subjects.index');
    Route::post('/subjects', [SubjectController::class, 'store'])->name('subjects.store');
    Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
    Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy'])->name('subjects.destroy');

    // Master Guru
    Route::get('/teachers', [AdminTeacherController::class, 'index'])->name('teachers.index');
    Route::post('/teachers', [AdminTeacherController::class, 'store'])->name('teachers.store');
    Route::put('/teachers/{teacher}', [AdminTeacherController::class, 'update'])->name('teachers.update');
    Route::delete('/teachers/{teacher}', [AdminTeacherController::class, 'destroy'])->name('teachers.destroy');

    // Master Jadwal Pelajaran
    Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules.index');
    Route::post('/schedules', [ScheduleController::class, 'store'])->name('schedules.store');
    Route::put('/schedules/{schedule}', [ScheduleController::class, 'update'])->name('schedules.update');
    Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy'])->name('schedules.destroy');

    // Log Notifikasi WhatsApp
    Route::get('/notifications', [NotificationLogController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notificationLog}/resend', [NotificationLogController::class, 'resend'])->name('notifications.resend');
});

// Gate Guard Routes
Route::middleware(['auth', 'role:admin,gate_guard'])->prefix('gate')->name('gate.')->group(function () {
    Route::get('/scanner', [GateController::class, 'scanner'])->name('scanner');
    Route::post('/scanner/process', [GateController::class, 'processScan'])->name('scanner.process');
});

// Teacher & Homeroom Routes
Route::middleware(['auth', 'role:admin,teacher'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/dashboard', [TeacherController::class, 'dashboard'])->name('dashboard');
    Route::post('/sessions/{schedule}/start', [TeacherController::class, 'startSession'])->name('session.start');
    Route::get('/sessions/{session}/manage', [TeacherController::class, 'manageSession'])->name('session.manage');
    Route::post('/sessions/{session}/scan', [TeacherController::class, 'scanStudent'])->name('session.scan');
    Route::post('/sessions/attendance/{attendance}', [TeacherController::class, 'updateAttendance'])->name('session.attendance.update');
    Route::post('/sessions/{session}/mark-all-hadir', [TeacherController::class, 'markAllHadir'])->name('session.mark-all-hadir');
    Route::post('/sessions/{session}/close', [TeacherController::class, 'closeSession'])->name('session.close');
});

// Parent Routes
Route::middleware(['auth', 'role:admin,parent'])->prefix('parent')->name('parent.')->group(function () {
    Route::get('/dashboard', [ParentController::class, 'dashboard'])->name('dashboard');
    Route::get('/students/{student}/timeline', [ParentController::class, 'timeline'])->name('student.timeline');
    Route::get('/students/{student}/history', [ParentController::class, 'history'])->name('student.history');
});
