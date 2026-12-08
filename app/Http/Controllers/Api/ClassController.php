<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = SchoolClass::with(['subjects', 'academicYear']);

        if ($user->role === 'TEACHER') {
            if (! $user->teacher) {
                return response()->json(['data' => []]);
            }

            $teacherId = $user->teacher->id;
            $query->where(function ($q) use ($teacherId) {
                $q->where('homeroom_teacher_id', $teacherId)
                    ->orWhereHas('subjects', fn ($sq) => $sq->where('class_subjects.teacher_id', $teacherId));
            });
        }

        $classes = $query->orderBy('name')->get()->map(function (SchoolClass $cls) {
            $firstSubject = $cls->subjects->first();

            return [
                'id' => $cls->id,
                'name' => $cls->name,
                'grade_level' => $cls->grade_level,
                'academic_year_id' => $cls->academic_year_id,
                'subject_id' => $firstSubject?->id,
                'subjects' => $cls->subjects->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'code' => $s->code,
                ])->values(),
            ];
        });

        return response()->json(['data' => $classes]);
    }
}
