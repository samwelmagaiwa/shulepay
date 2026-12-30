<?php

namespace App\Http\Controllers\Api\Exam;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Services\Exam\ExamScope;
use App\Services\Exam\TeachingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "My classes": the signed-in teacher's own classes, subjects and pupils. */
class TeachingController extends Controller
{
    public function __construct(private readonly TeachingService $teaching) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->teaching->overview($request->user())]);
    }

    public function students(Request $request): JsonResponse
    {
        $data = $request->validate([
            'school_class_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $this->teaching->roster(
            $request->user(),
            ExamScope::classes()->findOrFail($data['school_class_id']),
            Subject::findOrFail($data['subject_id']),
        )]);
    }
}
