<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbsenceRequest;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\ClassStudent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AbsenceRequestController extends Controller
{
    public function index(): JsonResponse
    {
        $requests = AbsenceRequest::with('student')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (AbsenceRequest $req) => [
                'id' => $req->id,
                'student_id' => $req->student_id,
                'student_name' => $req->student?->name ?? '',
                'type' => $req->type,
                'absence_date' => $req->absence_date,
                'reason' => $req->reason,
                'status' => $req->status,
                'rejection_reason' => $req->rejection_reason,
                'reviewed_at' => $req->reviewed_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $requests]);
    }

    public function approve(Request $request, AbsenceRequest $absenceRequest): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $absenceRequest) {
            $locked = AbsenceRequest::whereKey($absenceRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'PENDING') {
                return null;
            }

            $locked->update([
                'status' => 'APPROVED',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $enrolledClassIds = ClassStudent::where('student_id', $locked->student_id)
                ->where('status', 'ACTIVE')
                ->pluck('class_id');

            if ($enrolledClassIds->isNotEmpty()) {
                $sessions = AttendanceSession::where('attendance_date', $locked->absence_date)
                    ->whereIn('class_id', $enrolledClassIds)
                    ->get();

                foreach ($sessions as $session) {
                    Attendance::updateOrCreate(
                        [
                            'attendance_session_id' => $session->id,
                            'student_id' => $locked->student_id,
                        ],
                        [
                            'status' => $locked->type,
                            'recorded_by' => $request->user()->id,
                            'source' => 'SYSTEM',
                            'notes' => $locked->reason,
                        ]
                    );
                }
            }

            return $locked->fresh();
        });

        if (! $result) {
            return response()->json(['message' => 'Request has already been reviewed'], 422);
        }

        return response()->json([
            'data' => $result,
            'message' => 'Approved',
        ]);
    }

    public function reject(Request $request, AbsenceRequest $absenceRequest): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $result = DB::transaction(function () use ($request, $absenceRequest, $validated) {
            $locked = AbsenceRequest::whereKey($absenceRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'PENDING') {
                return null;
            }

            $locked->update([
                'status' => 'REJECTED',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => trim($validated['reason']),
            ]);

            return $locked->fresh();
        });

        if (! $result) {
            return response()->json(['message' => 'Request has already been reviewed'], 422);
        }

        return response()->json([
            'data' => $result,
            'message' => 'Rejected',
        ]);
    }
}
