<?php

declare(strict_types=1);

namespace App\Modules\Guests\Http\Controllers;

use App\Modules\Guests\Contracts\DTOs\GuestDTO;
use App\Modules\Guests\Contracts\DTOs\IdentityDocumentDTO;
use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Guests\Domain\Exceptions\GuestMergeException;
use App\Modules\Guests\Domain\Exceptions\GuestNotFoundException;
use App\Modules\Guests\Domain\Exceptions\ReservationLinkTargetNotFoundException;
use App\Modules\Guests\Domain\IdentityDocumentType;
use App\Modules\Guests\Http\Requests\CreateGuestRequest;
use App\Modules\Guests\Http\Requests\LinkGuestReservationRequest;
use App\Modules\Guests\Http\Requests\MergeGuestRequest;
use App\Modules\Guests\Http\Requests\StoreIdentityDocumentRequest;
use App\Modules\Guests\Http\Requests\UpdateGuestRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * PMS Guest profile endpoints (task P2-07).
 */
final class GuestController
{
    public function __construct(
        private readonly GuestService $guests,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = (string) $request->query('q', '');
        $limit = max(1, min((int) $request->query('limit', '25'), 100));

        $results = $this->guests->search($query, $limit);

        return response()->json([
            'data' => array_map(
                static fn (GuestDTO $guest): array => $guest->toArray(),
                $results,
            ),
        ]);
    }

    public function store(CreateGuestRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $guest = $this->guests->create(
            firstName: (string) $validated['first_name'],
            lastName: (string) $validated['last_name'],
            email: isset($validated['email']) ? (string) $validated['email'] : null,
            phone: isset($validated['phone']) ? (string) $validated['phone'] : null,
            country: isset($validated['country']) ? (string) $validated['country'] : null,
            language: isset($validated['language']) ? (string) $validated['language'] : 'en',
            notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
            userId: Auth::id() !== null ? (int) Auth::id() : null,
        );

        return response()->json($guest->toArray(), 201);
    }

    public function show(int $id): JsonResponse
    {
        $guest = $this->guests->find($id);

        if ($guest === null) {
            return response()->json([
                'message' => GuestNotFoundException::forId($id)->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json($guest->toArray() + [
            'reservation_ids' => $this->guests->reservationsFor($id),
        ]);
    }

    public function update(UpdateGuestRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $guest = $this->guests->update(
                guestId: $id,
                firstName: array_key_exists('first_name', $validated) ? (string) $validated['first_name'] : null,
                lastName: array_key_exists('last_name', $validated) ? (string) $validated['last_name'] : null,
                email: array_key_exists('email', $validated) ? (string) ($validated['email'] ?? '') : null,
                phone: array_key_exists('phone', $validated) ? (string) ($validated['phone'] ?? '') : null,
                country: array_key_exists('country', $validated) ? (string) ($validated['country'] ?? '') : null,
                language: array_key_exists('language', $validated) ? (string) $validated['language'] : null,
                notes: array_key_exists('notes', $validated) ? ($validated['notes'] !== null ? (string) $validated['notes'] : '') : null,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (GuestNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json($guest->toArray());
    }

    public function storeIdentityDocument(StoreIdentityDocumentRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $document = $this->guests->addIdentityDocument(
                guestId: $id,
                type: IdentityDocumentType::from((string) $validated['type']),
                number: (string) $validated['number'],
                country: isset($validated['country']) ? (string) $validated['country'] : null,
                expiry: isset($validated['expiry']) ? (string) $validated['expiry'] : null,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (GuestNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json($document->toArray(), 201);
    }

    public function viewIdentityDocuments(int $id): JsonResponse
    {
        try {
            $documents = $this->guests->viewIdentityDocuments(
                guestId: $id,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (GuestNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json([
            'data' => array_map(
                static fn (IdentityDocumentDTO $doc): array => $doc->toArray(),
                $documents,
            ),
        ]);
    }

    public function linkReservation(LinkGuestReservationRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var 'primary'|'companion' $role */
        $role = isset($validated['role']) ? (string) $validated['role'] : 'companion';

        try {
            $reservationIds = $this->guests->linkToReservation(
                guestId: $id,
                reservationId: (int) $validated['reservation_id'],
                role: $role,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (GuestNotFoundException|ReservationLinkTargetNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json([
            'guest_id' => $id,
            'reservation_ids' => $reservationIds,
        ]);
    }

    public function merge(MergeGuestRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $result = $this->guests->merge(
                sourceGuestId: $id,
                targetGuestId: (int) $validated['target_guest_id'],
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (GuestNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'not_found',
            ], 404);
        } catch (GuestMergeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'refused',
            ], 422);
        }

        return response()->json($result->toArray());
    }
}
