<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AiConversationModel;
use App\Models\AiDraftModel;
use JsonException;
use Throwable;

class AiDraftService
{
    private AiDraftModel $drafts;
    private AiConversationModel $conversations;
    private AiPlannerService $planner;

    public function __construct(
        ?AiDraftModel $drafts = null,
        ?AiConversationModel $conversations = null,
        ?AiPlannerService $planner = null
    ) {
        $this->drafts = $drafts ?? new AiDraftModel();
        $this->conversations = $conversations ?? new AiConversationModel();
        $this->planner = $planner ?? new AiPlannerService();
    }

    /** @return array<string, mixed> */
    public function create(int $userId, mixed $trip, mixed $itinerary): array
    {
        $payload = $this->normalizePayload($trip, $itinerary);
        $db = db_connect();
        $db->transBegin();

        try {
            $conversationId = $this->conversations->insert([
                'user_id' => $userId,
                'kind' => 'draft_plan',
            ], true);

            if (! $conversationId) {
                throw new \RuntimeException('Không thể tạo hội thoại Smart Plan.');
            }

            $draftId = $this->drafts->insert([
                'user_id' => $userId,
                'conversation_id' => $conversationId,
                'payload' => $this->encodePayload($payload),
                'status' => 'saved',
            ], true);

            if (! $draftId || ! $db->transStatus()) {
                throw new \RuntimeException('Không thể lưu lịch trình Smart Plan.');
            }

            $db->transCommit();

            return $this->show($userId, (int) $draftId);
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
    }

    /** @return list<array<string, mixed>> */
    public function listForUser(int $userId): array
    {
        $rows = $this->drafts
            ->where('user_id', $userId)
            ->where('status', 'saved')
            ->orderBy('created_at', 'DESC')
            ->findAll(50);

        return array_map(function (array $row): array {
            $payload = $this->decodePayload($row['payload'] ?? null);
            $itinerary = $payload['itinerary'];

            return [
                'id' => (int) $row['id'],
                'title' => $itinerary['title'],
                'destination' => $itinerary['destination'],
                'estimated_total_vnd' => $itinerary['estimated_total_vnd'],
                'day_count' => count($itinerary['days']),
                'created_at' => $row['created_at'],
            ];
        }, $rows);
    }

    /** @return array<string, mixed> */
    public function show(int $userId, int $draftId): array
    {
        $row = $this->ownedDraft($userId, $draftId);
        $payload = $this->decodePayload($row['payload'] ?? null);

        return [
            'id' => (int) $row['id'],
            'trip' => $payload['trip'],
            'itinerary' => $payload['itinerary'],
            'created_at' => $row['created_at'],
        ];
    }

    /** @return array<string, mixed> */
    public function update(int $userId, int $draftId, mixed $trip, mixed $itinerary): array
    {
        $row = $this->ownedDraft($userId, $draftId);
        $payload = $this->normalizePayload($trip, $itinerary);

        if (! $this->drafts->update($draftId, [
            'payload' => $this->encodePayload($payload),
            'status' => 'saved',
        ])) {
            throw new \RuntimeException('Không thể cập nhật lịch trình đã lưu.');
        }

        return $this->show($userId, $draftId);
    }

    public function discard(int $userId, int $draftId): void
    {
        $this->ownedDraft($userId, $draftId);

        if (! $this->drafts->update($draftId, ['status' => 'discarded'])) {
            throw new \RuntimeException('Không thể xóa lịch trình đã lưu.');
        }
    }

    /** @return array{trip: array<string, mixed>, itinerary: array<string, mixed>} */
    private function normalizePayload(mixed $trip, mixed $itinerary): array
    {
        return [
            'trip' => $this->planner->validateTrip($trip),
            'itinerary' => $this->planner->validateItinerary($itinerary),
        ];
    }

    /** @return array{trip: array<string, mixed>, itinerary: array<string, mixed>} */
    private function decodePayload(mixed $payload): array
    {
        if (! is_string($payload)) {
            throw new \RuntimeException('Dữ liệu lịch trình đã lưu không hợp lệ.');
        }

        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \RuntimeException('Dữ liệu lịch trình đã lưu không hợp lệ.', 0, $exception);
        }

        if (! is_array($decoded)) {
            throw new \RuntimeException('Dữ liệu lịch trình đã lưu không hợp lệ.');
        }

        return $this->normalizePayload($decoded['trip'] ?? null, $decoded['itinerary'] ?? null);
    }

    private function encodePayload(array $payload): string
    {
        try {
            return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \RuntimeException('Không thể mã hóa lịch trình đã lưu.', 0, $exception);
        }
    }

    /** @return array<string, mixed> */
    private function ownedDraft(int $userId, int $draftId): array
    {
        $row = $this->drafts->find($draftId);
        if (
            ! is_array($row)
            || (int) ($row['user_id'] ?? 0) !== $userId
            || ($row['status'] ?? '') !== 'saved'
        ) {
            throw new AiDraftException('Không tìm thấy lịch trình đã lưu.', 404);
        }

        return $row;
    }
}
