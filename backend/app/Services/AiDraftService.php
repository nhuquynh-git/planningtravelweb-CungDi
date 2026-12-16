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
    private PlanService $plans;

    public function __construct(
        ?AiDraftModel $drafts = null,
        ?AiConversationModel $conversations = null,
        ?AiPlannerService $planner = null,
        ?PlanService $plans = null
    ) {
        $this->drafts = $drafts ?? new AiDraftModel();
        $this->conversations = $conversations ?? new AiConversationModel();
        $this->planner = $planner ?? new AiPlannerService();
        $this->plans = $plans ?? new PlanService();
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
                'plan_id' => $row['saved_plan_id'] === null ? null : (int) $row['saved_plan_id'],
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
            'plan_id' => $row['saved_plan_id'] === null ? null : (int) $row['saved_plan_id'],
            'created_at' => $row['created_at'],
        ];
    }

    /** @return array<string, mixed> */
    public function update(int $userId, int $draftId, mixed $trip, mixed $itinerary): array
    {
        $row = $this->ownedDraft($userId, $draftId);
        if ($row['saved_plan_id'] !== null) {
            throw new AiDraftException('Bản nháp này đã được chuyển thành plan và không thể sửa tiếp.', 409);
        }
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
        $row = $this->ownedDraft($userId, $draftId);
        if ($row['saved_plan_id'] !== null) {
            throw new AiDraftException('Bản nháp đã được chuyển thành plan nên không thể xóa tại đây.', 409);
        }

        if (! $this->drafts->update($draftId, ['status' => 'discarded'])) {
            throw new \RuntimeException('Không thể xóa lịch trình đã lưu.');
        }
    }

    /** @return array{plan_id:?int,activities:list<array<string,mixed>>} */
    public function conversionPreview(int $userId, int $draftId): array
    {
        $row = $this->ownedDraft($userId, $draftId);
        $payload = $this->decodePayload($row['payload'] ?? null);
        $names = [];
        foreach ($payload['itinerary']['days'] as $day) {
            foreach ($day['activities'] as $activity) {
                $names[] = $activity['name'];
            }
        }

        $locationsByName = [];
        if ($names !== []) {
            $placeholders = implode(',', array_fill(0, count(array_unique($names)), '?'));
            $rows = db_connect()->query(
                'SELECT l.id, l.name, l.address
                 FROM locations l
                 WHERE l.name IN (' . $placeholders . ')
                   AND (l.provider <> ? OR EXISTS (
                       SELECT 1 FROM location_submissions ls
                       WHERE ls.location_id = l.id AND ls.status = ?
                   ))
                 ORDER BY l.name, l.id',
                [...array_values(array_unique($names)), 'manual', 'approved']
            )->getResultArray();
            foreach ($rows as $location) {
                $locationsByName[mb_strtolower((string) $location['name'])][] = [
                    'id' => (int) $location['id'],
                    'name' => (string) $location['name'],
                    'address' => (string) ($location['address'] ?? ''),
                ];
            }
        }

        $activities = [];
        foreach ($payload['itinerary']['days'] as $day) {
            foreach ($day['activities'] as $index => $activity) {
                $matches = $locationsByName[mb_strtolower($activity['name'])] ?? [];
                $matchedLocation = count($matches) === 1 ? $matches[0] : null;
                $activities[] = [
                    'key' => $day['day_number'] . ':' . $index,
                    'day_number' => $day['day_number'],
                    'activity_index' => $index,
                    'name' => $activity['name'],
                    'area' => $activity['area'],
                    'time' => $activity['time'],
                    'location_id' => $matchedLocation['id'] ?? null,
                    'location_name' => $matchedLocation['name'] ?? null,
                    'address' => $matchedLocation['address'] ?? null,
                ];
            }
        }

        return [
            'plan_id' => $row['saved_plan_id'] === null ? null : (int) $row['saved_plan_id'],
            'activities' => $activities,
        ];
    }

    /** @return array{plan_id:int,already_created:bool} */
    public function convertToPlan(int $userId, int $draftId, mixed $locationMappings): array
    {
        $db = db_connect();
        $db->transBegin();

        try {
            $row = $db->query(
                'SELECT * FROM ai_drafts WHERE id = ? AND user_id = ? AND status = ? FOR UPDATE',
                [$draftId, $userId, 'saved']
            )->getRowArray();
            if (! is_array($row)) {
                throw new AiDraftException('Không tìm thấy lịch trình đã lưu.', 404);
            }
            if ($row['saved_plan_id'] !== null) {
                $db->transCommit();

                return ['plan_id' => (int) $row['saved_plan_id'], 'already_created' => true];
            }

            $payload = $this->decodePayload($row['payload'] ?? null);
            $mappings = $this->normalizeLocationMappings($locationMappings, $payload['itinerary']['days']);
            $locationIds = array_values(array_unique(array_column($mappings, 'location_id')));
            $placeholders = implode(',', array_fill(0, count($locationIds), '?'));
            $locations = $db->query(
                'SELECT l.id FROM locations l
                 WHERE l.id IN (' . $placeholders . ')
                   AND (l.provider <> ? OR EXISTS (
                       SELECT 1 FROM location_submissions ls
                       WHERE ls.location_id = l.id AND ls.status = ?
                   ))',
                [...$locationIds, 'manual', 'approved']
            )->getResultArray();
            $approvedIds = array_fill_keys(array_map(static fn (array $location): int => (int) $location['id'], $locations), true);
            foreach ($locationIds as $locationId) {
                if (! isset($approvedIds[$locationId])) {
                    throw new AiDraftException('Hãy chọn địa điểm trong danh bạ đã duyệt cho mọi hoạt động.', 422);
                }
            }

            $trip = $payload['trip'];
            $itinerary = $payload['itinerary'];
            $startDate = $trip['start_date'];
            $endDate = $startDate === null
                ? null
                : (new \DateTimeImmutable($startDate))
                    ->modify('+' . (count($itinerary['days']) - 1) . ' days')
                    ->format('Y-m-d');
            $plan = $this->plans->create($userId, [
                'title' => $itinerary['title'],
                'destination' => $trip['destination'],
                'description' => $itinerary['budget_note'],
                'type' => 'kham_pha',
                'plan_tier' => 'standard',
                'visibility' => 'private',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'duration_days' => count($itinerary['days']),
                'idempotency_key' => 'ai_draft_' . $draftId,
            ]);
            $routesByDay = [];
            foreach ($plan['routes'] as $route) {
                $routesByDay[(int) $route['day_number']] = (int) $route['id'];
            }

            foreach ($itinerary['days'] as $day) {
                foreach ($day['activities'] as $index => $activity) {
                    $key = $day['day_number'] . ':' . $index;
                    $scheduledTime = $startDate === null
                        ? null
                        : (new \DateTimeImmutable($startDate))
                            ->modify('+' . ($day['day_number'] - 1) . ' days')
                            ->format('Y-m-d') . ' ' . $activity['time'] . ':00';
                    $notes = array_filter([
                        $activity['description'],
                        $activity['cost_note'] === '' ? null : 'Chi phí: ' . $activity['cost_note'],
                        $activity['travel_note'] === '' ? null : 'Di chuyển: ' . $activity['travel_note'],
                    ], static fn (?string $note): bool => $note !== null && $note !== '');

                    $this->plans->addItem($routesByDay[$day['day_number']], $userId, [
                        'location_id' => $mappings[$key]['location_id'],
                        'category' => $activity['category'],
                        'estimated_cost' => $activity['estimated_cost_vnd'] ?? 0,
                        'scheduled_time' => $scheduledTime,
                        'note' => $notes === [] ? null : implode("\n", $notes),
                    ]);
                }
            }

            $estimatedTotal = $db->table('location_items li')
                ->select('COALESCE(SUM(li.estimated_cost), 0) AS total')
                ->join('routes r', 'r.id = li.route_id')
                ->where('r.plan_id', (int) $plan['id'])
                ->get()->getRowArray();
            $db->table('plans')->where('id', (int) $plan['id'])->update([
                'estimated_total_cost' => (int) ($estimatedTotal['total'] ?? 0),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $db->table('ai_drafts')->where('id', $draftId)->update([
                'saved_plan_id' => (int) $plan['id'],
            ]);

            if (! $db->transStatus()) {
                throw new \RuntimeException('Không thể chuyển bản nháp thành plan.');
            }
            $db->transCommit();

            return ['plan_id' => (int) $plan['id'], 'already_created' => false];
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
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

    /** @param list<array<string,mixed>> $days
     *  @return array<string,array{location_id:int}>
     */
    private function normalizeLocationMappings(mixed $locationMappings, array $days): array
    {
        if (! is_array($locationMappings) || ! array_is_list($locationMappings)) {
            throw new AiDraftException('Dữ liệu ghép địa điểm không hợp lệ.', 400);
        }

        $expectedCount = 0;
        foreach ($days as $day) {
            $expectedCount += count($day['activities']);
        }

        $mappings = [];
        foreach ($locationMappings as $mapping) {
            if (! is_array($mapping)) {
                throw new AiDraftException('Dữ liệu ghép địa điểm không hợp lệ.', 400);
            }
            $dayNumber = $mapping['day_number'] ?? null;
            $activityIndex = $mapping['activity_index'] ?? null;
            $locationId = $mapping['location_id'] ?? null;
            foreach ([$dayNumber, $activityIndex, $locationId] as $value) {
                if (is_string($value) && ctype_digit($value)) {
                    continue;
                }
                if (! is_int($value)) {
                    throw new AiDraftException('Dữ liệu ghép địa điểm không hợp lệ.', 400);
                }
            }
            $dayNumber = (int) $dayNumber;
            $activityIndex = (int) $activityIndex;
            $locationId = (int) $locationId;
            if (
                $dayNumber < 1
                || ! isset($days[$dayNumber - 1])
                || (int) $days[$dayNumber - 1]['day_number'] !== $dayNumber
                || $activityIndex < 0
                || ! isset($days[$dayNumber - 1]['activities'][$activityIndex])
                || $locationId < 1
            ) {
                throw new AiDraftException('Dữ liệu ghép địa điểm không hợp lệ.', 400);
            }
            $key = $dayNumber . ':' . $activityIndex;
            if (isset($mappings[$key])) {
                throw new AiDraftException('Không được ghép trùng hoạt động.', 400);
            }
            $mappings[$key] = ['location_id' => $locationId];
        }

        if (count($mappings) !== $expectedCount) {
            throw new AiDraftException('Chọn địa điểm đã duyệt cho mọi hoạt động trước khi tạo plan.', 422);
        }

        return $mappings;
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
