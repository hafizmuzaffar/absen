<?php

use App\Http\Controllers\Api\AbsenceRequestController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClassController;
use App\Http\Controllers\Api\DashboardController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', 'role:ADMIN,TEACHER,STAFF,STUDENT,PARENT'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

    // Student-only endpoints
    Route::middleware('role:STUDENT')->group(function () {
        Route::get('/student/attendance', [AttendanceController::class, 'studentHistory']);
        Route::post('/student/scan', [AttendanceController::class, 'studentScan']);
    });

    // Staff / Teacher / Admin endpoints
    Route::middleware('role:ADMIN,TEACHER,STAFF')->group(function () {
        Route::get('/classes', [ClassController::class, 'index']);
        Route::post('/attendance/sessions', [AttendanceController::class, 'openSession']);
        Route::get('/attendance/sessions/{session}/list', [AttendanceController::class, 'sessionList'])->whereUuid('session');
        Route::post('/attendance/scan', [AttendanceController::class, 'staffScan']);

        Route::get('/absence-requests', [AbsenceRequestController::class, 'index']);
        Route::post('/absence-requests/{absenceRequest}/approve', [AbsenceRequestController::class, 'approve'])->whereUuid('absenceRequest');
        Route::post('/absence-requests/{absenceRequest}/reject', [AbsenceRequestController::class, 'reject'])->whereUuid('absenceRequest');
    });
});
