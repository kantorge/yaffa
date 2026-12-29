<?php

namespace App\Http\Controllers\API;

use App\Enums\AiTask;
use App\Http\Controllers\Controller;
use App\Http\Middleware\DenyInSandbox;
use App\Http\Requests\AiTaskRequest;
use App\Models\AiProviderConfig;
use App\Models\AiTaskAssignment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

#[Middleware('auth:sanctum')]
#[Middleware('verified')]
#[Middleware('abilities:settings', only: ['index', 'update'])]
#[Middleware(DenyInSandbox::class, only: ['update'])]
class AiTaskApiController extends Controller
{
    /**
     * List the AI tasks
     *
     * Returns every task in processing order. `assignment` is the ID of the assigned AI provider, `tesseract`,
     * or null if the task is not assigned.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->tasks($user), Response::HTTP_OK);
    }

    /**
     * Assign AI providers to tasks
     *
     * Only the given tasks change. Null removes the assignment: the task then uses the default provider, and
     * image reading uses Tesseract first, if available.
     */
    public function update(AiTaskRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($user, $request): void {
            AiProviderConfig::lockForUser($user->id);

            foreach ($request->validated('assignments') as $task => $assignment) {
                if ($assignment === null) {
                    $user->aiTaskAssignments()->where('task', $task)->delete();

                    continue;
                }

                $user->aiTaskAssignments()->updateOrCreate(
                    ['task' => $task],
                    ['ai_provider_config_id' => $assignment === AiTaskRequest::TESSERACT ? null : $assignment],
                );
            }
        });

        return response()->json($this->tasks($user), Response::HTTP_OK);
    }

    /**
     * @return list<array{task: string, label: string, description: string, assignment: int|string|null}>
     */
    private function tasks(User $user): array
    {
        $assignments = $user->aiTaskAssignments()->get()->keyBy(fn (AiTaskAssignment $assignment) => $assignment->task->value);

        return array_map(function (AiTask $task) use ($assignments): array {
            $assignment = $assignments->get($task->value);

            return [
                'task' => $task->value,
                'label' => $task->label(),
                'description' => $task->description(),
                'assignment' => $assignment === null ? null : ($assignment->ai_provider_config_id ?? AiTaskRequest::TESSERACT),
            ];
        }, AiTask::cases());
    }
}
