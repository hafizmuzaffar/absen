<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Student;
use App\Models\StudentParent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'STUDENT') {
            $student = $user->student;
            if (! $student) {
                return response()->json(['data' => null]);
            }

            $counts = Attendance::where('student_id', $student->id)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            return response()->json(['data' => [
                'student_name' => $student->name,
                'student_code' => $student->student_code,
                'total_present' => (int) ($counts['PRESENT'] ?? 0),
                'total_late' => (int) ($counts['LATE'] ?? 0),
                'total_absent' => (int) ($counts['ABSENT'] ?? 0),
                'total_excused' => (int) ($counts['EXCUSED'] ?? 0),
                'total_sick' => (int) ($counts['SICK'] ?? 0),
                'total_dispensation' => (int) ($counts['DISPENSATION'] ?? 0),
            ]]);
        }

        if ($user->role === 'PARENT') {
            $parentProfile = $user->parentProfile;
            $studentIds = $parentProfile
                ? StudentParent::where('parent_id', $parentProfile->id)->pluck('student_id')
                : collect();

            $counts = $studentIds->isEmpty()
                ? collect()
                : Attendance::whereIn('student_id', $studentIds)
                    ->selectRaw('status, COUNT(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status');

            return response()->json(['data' => [
                'total_children' => $studentIds->count(),
                'total_present' => (int) ($counts['PRESENT'] ?? 0),
                'total_late' => (int) ($counts['LATE'] ?? 0),
                'total_absent' => (int) ($counts['ABSENT'] ?? 0),
                'total_excused' => (int) ($counts['EXCUSED'] ?? 0),
                'total_sick' => (int) ($counts['SICK'] ?? 0),
                'total_dispensation' => (int) ($counts['DISPENSATION'] ?? 0),
            ]]);
        }

        $today = now('Asia/Jakarta')->toDateString();

        $counts = Attendance::query()
            ->whereHas('session', fn ($q) => $q->where('attendance_date', $today))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json(['data' => [
            'date' => $today,
            'total_students' => Student::count(),
            'present' => (int) ($counts['PRESENT'] ?? 0),
            'late' => (int) ($counts['LATE'] ?? 0),
            'absent' => (int) ($counts['ABSENT'] ?? 0),
            'excused' => (int) ($counts['EXCUSED'] ?? 0),
            'sick' => (int) ($counts['SICK'] ?? 0),
            'dispensation' => (int) ($counts['DISPENSATION'] ?? 0),
        ]]);
    }
}
