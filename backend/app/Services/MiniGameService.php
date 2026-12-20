<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AffiliateLinkModel;
use App\Models\MiniGameModel;
use App\Models\MiniGameTagModel;

/** Catalog mini game + affiliate (GĐ3). Chỉ đọc/random; CRUD admin làm sau. */
class MiniGameService
{
    private $db;
    private MiniGameModel $games;
    private MiniGameTagModel $tags;
    private AffiliateLinkModel $affiliates;

    public function __construct()
    {
        $this->db        = \Config\Database::connect();
        $this->games     = new MiniGameModel();
        $this->tags      = new MiniGameTagModel();
        $this->affiliates = new AffiliateLinkModel();
    }

    /** @return list<array<string,mixed>> */
    public function list(array $filters): array
    {
        $builder = $this->db->table('mini_games')->where('is_published', 1);

        if (! empty($filters['q'])) {
            $builder->groupStart()
                ->like('name', (string) $filters['q'])
                ->orLike('description', (string) $filters['q'])
                ->groupEnd();
        }
        if (! empty($filters['players'])) {
            $players = (int) $filters['players'];
            $builder->where('min_players <=', $players)->where('max_players >=', $players);
        }
        $this->applyDuration($builder, (string) ($filters['duration'] ?? ''));
        $this->applyTag($builder, 'equipment', (string) ($filters['equipment'] ?? ''));
        $this->applyTag($builder, 'setting', (string) ($filters['setting'] ?? ''));

        $rows = $builder->orderBy('id', 'desc')->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['tags'] = $this->tagsOf((int) $row['id']);
        }
        unset($row);

        return $rows;
    }

    /** @return array{games:list<array<string,mixed>>,pagination:array<string,int>} */
    public function pagedList(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 12)));
        $allFilters = $filters;
        unset($allFilters['page'], $allFilters['per_page']);
        $games = $this->list($allFilters);
        $total = count($games);

        return [
            'games' => array_slice($games, ($page - 1) * $perPage, $perPage),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    public function random(array $filters): ?array
    {
        $rows = $this->list($filters);
        if ($rows === []) {
            return null;
        }

        return $rows[array_rand($rows)];
    }

    /** @return array<string,mixed> */
    public function detail(int $id): array
    {
        $game = $this->games->find($id);
        if ($game === null) {
            throw new \RuntimeException('Không tìm thấy mini game', 404);
        }

        $steps = $this->db->table('mini_game_rule_steps')
            ->select('order_index, title, content')->where('mini_game_id', $id)
            ->orderBy('order_index', 'asc')->get()->getResultArray();

        return [
            'game'       => $game,
            'tags'       => $this->tagsOf($id),
            'rules'      => $game['rules'] ?? '',
            'rule_steps' => $steps,
            'affiliates' => $this->affiliates(['mini_game_id' => $id]),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function affiliates(array $filters): array
    {
        $builder = $this->affiliates->where('active', 1);
        if (! empty($filters['mini_game_id'])) {
            $builder->where('mini_game_id', (int) $filters['mini_game_id']);
        }
        if (! empty($filters['location_id'])) {
            $builder->where('location_id', (int) $filters['location_id']);
        }

        return $builder->orderBy('id', 'desc')->get()->getResultArray();
    }

    // --------------------------------------------------------------- helpers

    private function applyDuration($builder, string $duration): void
    {
        $map = [
            'under15' => static fn ($b) => $b->where('max_minutes <=', 15),
            '15-30'   => static fn ($b) => $b->where('min_minutes >=', 15)->where('max_minutes <=', 30),
            '30-60'   => static fn ($b) => $b->where('min_minutes >=', 30)->where('max_minutes <=', 60),
            'over60'  => static fn ($b) => $b->where('max_minutes >', 60),
        ];
        if (isset($map[$duration])) {
            $map[$duration]($builder);
        }
    }

    private function applyTag($builder, string $type, string $value): void
    {
        if ($value === '') {
            return;
        }
        $ids = array_map(static fn ($r) => (int) $r['mini_game_id'], $this->db->table('mini_game_tags')
            ->select('mini_game_id')->where('tag_type', $type)->where('value', $value)
            ->get()->getResultArray());
        $builder->whereIn('id', $ids === [] ? [0] : $ids);
    }

    /** @return list<array<string,mixed>> */
    private function tagsOf(int $gameId): array
    {
        return $this->db->table('mini_game_tags')
            ->select('tag_type, value')->where('mini_game_id', $gameId)
            ->get()->getResultArray();
    }
}
