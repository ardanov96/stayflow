<?php

declare(strict_types=1);

use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Domain\OutOfOrderRangePolicy;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Support\Date\StayDate;

/**
 * Pure domain tests for Housekeeping task state machine and OOO range policies (task P2-12).
 */
it('enforces the housekeeping task state machine transitions', function (): void {
    expect(TaskStatus::Pending->canTransitionTo(TaskStatus::InProgress))->toBeTrue()
        ->and(TaskStatus::Pending->canTransitionTo(TaskStatus::Completed))->toBeTrue()
        ->and(TaskStatus::Pending->canTransitionTo(TaskStatus::Cancelled))->toBeTrue()
        ->and(TaskStatus::Pending->canTransitionTo(TaskStatus::Pending))->toBeFalse()
        ->and(TaskStatus::InProgress->canTransitionTo(TaskStatus::Completed))->toBeTrue()
        ->and(TaskStatus::InProgress->canTransitionTo(TaskStatus::Cancelled))->toBeTrue()
        ->and(TaskStatus::InProgress->canTransitionTo(TaskStatus::Pending))->toBeFalse()
        ->and(TaskStatus::Completed->isTerminal())->toBeTrue()
        ->and(TaskStatus::Cancelled->isTerminal())->toBeTrue()
        ->and(TaskStatus::Completed->canTransitionTo(TaskStatus::InProgress))->toBeFalse()
        ->and(TaskStatus::Cancelled->canTransitionTo(TaskStatus::Completed))->toBeFalse();
});

it('maps task types to their target room cleanliness state on completion', function (): void {
    expect(TaskType::CheckoutClean->roomStatusOnCompletion())->toBe(RoomUnitStatus::Clean)
        ->and(TaskType::StayoverClean->roomStatusOnCompletion())->toBe(RoomUnitStatus::Clean)
        ->and(TaskType::DeepClean->roomStatusOnCompletion())->toBe(RoomUnitStatus::Clean)
        ->and(TaskType::Inspection->roomStatusOnCompletion())->toBe(RoomUnitStatus::Inspected)
        ->and(TaskType::Maintenance->roomStatusOnCompletion())->toBeNull();
});

it('validates out-of-order range dates, reason, date coverage, and overlap detection', function (): void {
    $policy = new OutOfOrderRangePolicy('2026-11-10', '2026-11-12', 'AC compressor replacement');

    expect($policy->coversDate(StayDate::fromString('2026-11-09')))->toBeFalse()
        ->and($policy->coversDate(StayDate::fromString('2026-11-10')))->toBeTrue()
        ->and($policy->coversDate(StayDate::fromString('2026-11-11')))->toBeTrue()
        ->and($policy->coversDate(StayDate::fromString('2026-11-12')))->toBeTrue()
        ->and($policy->coversDate(StayDate::fromString('2026-11-13')))->toBeFalse();

    // Overlapping and adjacent inclusive ranges.
    expect($policy->overlaps(StayDate::fromString('2026-11-08'), StayDate::fromString('2026-11-09')))->toBeFalse()
        ->and($policy->overlaps(StayDate::fromString('2026-11-08'), StayDate::fromString('2026-11-10')))->toBeTrue()
        ->and($policy->overlaps(StayDate::fromString('2026-11-11'), StayDate::fromString('2026-11-11')))->toBeTrue()
        ->and($policy->overlaps(StayDate::fromString('2026-11-12'), StayDate::fromString('2026-11-15')))->toBeTrue()
        ->and($policy->overlaps(StayDate::fromString('2026-11-13'), StayDate::fromString('2026-11-15')))->toBeFalse();

    // Invalid date ordering and empty reason are rejected.
    expect(fn () => new OutOfOrderRangePolicy('2026-11-12', '2026-11-10', 'Plumbing'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => new OutOfOrderRangePolicy('2026-11-10', '2026-11-12', '   '))
        ->toThrow(InvalidArgumentException::class);
});
