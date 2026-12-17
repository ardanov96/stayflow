<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Http\Controllers;

use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingService;
use App\Modules\Housekeeping\Domain\Exceptions\HousekeepingTaskNotFoundException;
use App\Modules\Housekeeping\Domain\Exceptions\OutOfOrderNotFoundException;
use App\Modules\Housekeeping\Domain\Exceptions\RoomUnitNotFoundException;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Modules\Housekeeping\Http\Requests\AssignHousekeepingTaskRequest;
use App\Modules\Housekeeping\Http\Requests\CreateHousekeepingTaskRequest;
use App\Modules\Housekeeping\Http\Requests\MarkOutOfOrderRequest;
use App\Modules\Housekeeping\Http\Requests\TransitionHousekeepingTaskRequest;
use App\Modules\Housekeeping\Http\Requests\UpdateRoomStatusRequest;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Housekeeping API endpoints (task P2-12).
 */
final class HousekeepingController
{
    public function __construct(
        private readonly HousekeepingService $housekeeping,
    ) {}

    public function board(Request $request, int $propertyId): JsonResponse
    {
        $statusFilter = $request->query('status');
        $floorFilter = $request->query('floor');

        try {
            $board = $this->housekeeping->board(
                propertyId: $propertyId,
                statusFilter: is_string($statusFilter) ? $statusFilter : null,
                floorFilter: is_string($floorFilter) ? $floorFilter : null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        }

        return response()->json($board->toArray());
    }

    public function updateRoomStatus(UpdateRoomStatusRequest $request, int $roomUnitId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $this->housekeeping->updateRoomStatus(
                roomUnitId: $roomUnitId,
                status: RoomUnitStatus::from((string) $validated['status']),
                actorId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (RoomUnitNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json([
            'room_unit_id' => $roomUnitId,
            'status' => (string) $validated['status'],
        ]);
    }

    public function listTasks(Request $request, int $propertyId): JsonResponse
    {
        $dueOn = $request->query('due_on');
        $status = $request->query('status');
        $assignedTo = $request->query('assigned_to');

        $tasks = $this->housekeeping->listTasks(
            propertyId: $propertyId,
            dueOn: is_string($dueOn) && $dueOn !== '' ? $dueOn : null,
            status: is_string($status) && $status !== '' ? $status : null,
            assignedTo: is_numeric($assignedTo) ? (int) $assignedTo : null,
        );

        return response()->json([
            'data' => array_map(
                static fn (HousekeepingTaskDTO $task): array => $task->toArray(),
                $tasks,
            ),
        ]);
    }

    public function createTask(CreateHousekeepingTaskRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $task = $this->housekeeping->createTask(
                roomUnitId: (int) $validated['room_unit_id'],
                type: TaskType::from((string) $validated['type']),
                dueOn: (string) $validated['due_on'],
                priority: isset($validated['priority'])
                    ? TaskPriority::from((string) $validated['priority'])
                    : TaskPriority::Normal,
                assignedTo: isset($validated['assigned_to']) ? (int) $validated['assigned_to'] : null,
                notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
                actorId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (RoomUnitNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($task->toArray(), 201);
    }

    public function assignTask(AssignHousekeepingTaskRequest $request, int $taskId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $task = $this->housekeeping->assignTask(
                taskId: $taskId,
                assignedTo: isset($validated['assigned_to']) ? (int) $validated['assigned_to'] : null,
                actorId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (HousekeepingTaskNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($task->toArray());
    }

    public function transitionTask(TransitionHousekeepingTaskRequest $request, int $taskId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $task = $this->housekeeping->transitionTask(
                taskId: $taskId,
                status: TaskStatus::from((string) $validated['status']),
                actorId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (HousekeepingTaskNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($task->toArray());
    }

    public function markOutOfOrder(MarkOutOfOrderRequest $request, int $roomUnitId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $range = $this->housekeeping->markOutOfOrder(
                roomUnitId: $roomUnitId,
                startDate: (string) $validated['start_date'],
                endDate: (string) $validated['end_date'],
                reason: (string) $validated['reason'],
                actorId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (RoomUnitNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($range->toArray(), 201);
    }

    public function releaseOutOfOrder(int $rangeId): JsonResponse
    {
        try {
            $range = $this->housekeeping->releaseOutOfOrder(
                rangeId: $rangeId,
                actorId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (OutOfOrderNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($range->toArray());
    }
}
