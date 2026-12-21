<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\LocalStorage;
use CodeIgniter\HTTP\Files\UploadedFile;

class AdminGameService
{
    private $db;
    private AdminAuditService $audit;

    public function __construct(?AdminAuditService $audit = null)
    {
        $this->db = \Config\Database::connect();
        $this->audit = $audit ?? new AdminAuditService();
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function catalog(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $query = trim((string) ($filters['q'] ?? ''));
        $builder = $this->db->table('mini_games');
        if ($query !== '') {
            $builder->groupStart()->like('name', $query)->orLike('description', $query)->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $items = $builder->orderBy('id', 'desc')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();
        foreach ($items as &$item) {
            $id = (int) $item['id'];
            $item['tags'] = $this->db->table('mini_game_tags')->select('tag_type, value')
                ->where('mini_game_id', $id)->orderBy('tag_type')->orderBy('value')->get()->getResultArray();
            $item['rule_steps'] = $this->db->table('mini_game_rule_steps')->select('order_index, title, content')
                ->where('mini_game_id', $id)->orderBy('order_index')->get()->getResultArray();
        }
        unset($item);

        return ['items' => $items, 'pagination' => $this->paginationResult($page, $perPage, (int) $total)];
    }

    public function saveMiniGame(array $input, int $adminId, ?int $gameId = null): int
    {
        $data = $this->validateGame($input);
        $tags = $data['tags'];
        $steps = $data['rule_steps'];
        unset($data['tags'], $data['rule_steps']);
        if ($gameId !== null) {
            foreach (['tags', 'rule_steps', 'tips', 'role_suggestions'] as $field) {
                if (! array_key_exists($field, $input)) {
                    if ($field === 'rule_steps') {
                        unset($data['rules']);
                    } else {
                        unset($data[$field]);
                    }
                }
            }
        } else {
            $data['is_published'] = 1;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            if ($gameId === null) {
                $data['created_at'] = $now;
                $data['updated_at'] = $now;
                $this->db->table('mini_games')->insert($data);
                $gameId = (int) $this->db->insertID();
                $action = 'create';
            } else {
                if ($this->db->table('mini_games')->where('id', $gameId)->countAllResults() === 0) {
                    throw new \RuntimeException('Không tìm thấy mini game', 404);
                }
                $data['updated_at'] = $now;
                $this->db->table('mini_games')->where('id', $gameId)->update($data);
                $action = 'update';
            }

            if (array_key_exists('tags', $input)) {
                $this->db->table('mini_game_tags')->where('mini_game_id', $gameId)->delete();
                foreach ($tags as $tag) {
                    $this->db->table('mini_game_tags')->insert([
                        'mini_game_id' => $gameId,
                        'tag_type'     => $tag['tag_type'],
                        'value'        => $tag['value'],
                        'created_at'   => $now,
                    ]);
                }
            }
            if (array_key_exists('rule_steps', $input)) {
                $this->db->table('mini_game_rule_steps')->where('mini_game_id', $gameId)->delete();
                foreach ($steps as $index => $step) {
                    $this->db->table('mini_game_rule_steps')->insert([
                        'mini_game_id' => $gameId,
                        'order_index'  => $index + 1,
                        'title'        => $step['title'],
                        'content'      => $step['content'],
                    ]);
                }
            }

            $this->audit->record($adminId, $action, 'mini_game', $gameId, ['name' => $data['name']]);
            $this->db->transCommit();

            return $gameId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function bulkCatalog(array $ids, string $action, int $adminId): void
    {
        if (! in_array($action, ['publish', 'unpublish', 'hard_delete'], true)) {
            throw new \RuntimeException('Thao tác mini game không hợp lệ', 422);
        }
        foreach ($ids as $id) {
            if ($action === 'hard_delete') {
                $game = $this->db->table('mini_games')->select('id,name')->where('id', $id)->get()->getRowArray();
                if ($game === null) throw new \RuntimeException('Không tìm thấy mini game', 404);
                $this->db->transBegin();
                try {
                    $this->db->table('mini_games')->where('id', $id)->delete();
                    $this->audit->record($adminId, 'delete', 'mini_game', $id, ['name' => $game['name'], 'bulk' => true]);
                    $this->db->transCommit();
                } catch (\Throwable $e) {
                    $this->db->transRollback();
                    throw $e;
                }
            } else {
                $this->setPublished($id, $adminId, $action === 'publish');
            }
        }
    }

    public function setPublished(int $gameId, int $adminId, bool $published): void
    {
        $game = $this->db->table('mini_games')->where('id', $gameId)->get()->getRowArray();
        if ($game === null) {
            throw new \RuntimeException('Không tìm thấy mini game', 404);
        }
        if ((bool) $game['is_published'] === $published) {
            throw new \RuntimeException('Mini game đã ở trạng thái yêu cầu', 409);
        }

        $this->db->transBegin();
        try {
            $this->db->table('mini_games')->where('id', $gameId)->update([
                'is_published' => $published ? 1 : 0,
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
            $this->audit->record($adminId, $published ? 'publish' : 'unpublish', 'mini_game', $gameId, ['name' => $game['name']]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function saveMiniGamePhoto(int $gameId, int $adminId, ?UploadedFile $file): array
    {
        $game = $this->db->table('mini_games')->select('id,name,cover_url')->where('id', $gameId)->get()->getRowArray();
        if ($game === null) {
            throw new \RuntimeException('Không tìm thấy mini game', 404);
        }
        if ($file === null) {
            throw new \RuntimeException('Vui lòng chọn ảnh', 422);
        }

        $storage = new LocalStorage('public/uploads/mini-games', '/uploads/mini-games');
        $path = $storage->save($file);
        $this->db->transBegin();
        try {
            $this->db->table('mini_games')->where('id', $gameId)->update([
                'cover_url'  => $path,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->audit->record($adminId, 'update', 'mini_game', $gameId, [
                'name'      => $game['name'],
                'cover_url' => $path,
            ]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            $storage->delete($path);
            throw $e;
        }

        $oldUrl = (string) ($game['cover_url'] ?? '');
        if (str_starts_with($oldUrl, '/uploads/mini-games/')) {
            $storage->delete($oldUrl);
        }

        return ['cover_url' => $path];
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function affiliates(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $query = trim((string) ($filters['q'] ?? ''));
        $builder = $this->db->table('affiliate_links a')
            ->join('mini_games mg', 'mg.id = a.mini_game_id', 'left')
            ->join('locations l', 'l.id = a.location_id', 'left');
        if ($query !== '') {
            $builder->groupStart()->like('a.title', $query)->orLike('a.provider', $query)->orLike('mg.name', $query)->orLike('l.name', $query)->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $items = $builder->select('a.id, a.location_id, a.mini_game_id, a.provider, a.link_type, a.title, a.image_url,
                a.price, a.url, a.active, mg.name AS mini_game_name, l.name AS location_name', false)
            ->orderBy('a.id', 'desc')->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();

        return ['items' => $items, 'pagination' => $this->paginationResult($page, $perPage, (int) $total)];
    }

    public function saveAffiliate(array $input, int $adminId, ?int $affiliateId = null): int
    {
        $data = $this->validateAffiliate($input);
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            if ($affiliateId === null) {
                $data['created_at'] = $now;
                $data['updated_at'] = $now;
                $this->db->table('affiliate_links')->insert($data);
                $affiliateId = (int) $this->db->insertID();
                $action = 'create';
            } else {
                if ($this->db->table('affiliate_links')->where('id', $affiliateId)->countAllResults() === 0) {
                    throw new \RuntimeException('Không tìm thấy liên kết affiliate', 404);
                }
                $data['updated_at'] = $now;
                $this->db->table('affiliate_links')->where('id', $affiliateId)->update($data);
                $action = 'update';
            }
            $targetId = (int) ($data['mini_game_id'] ?? $data['location_id']);
            $targetType = $data['mini_game_id'] !== null ? 'mini_game' : 'location';
            $this->audit->record($adminId, $action, 'affiliate_link', $affiliateId, [
                'target_type' => $targetType,
                'target_id'   => $targetId,
                'title'       => $data['title'],
            ]);
            $this->db->transCommit();

            return $affiliateId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function setAffiliateActive(int $affiliateId, int $adminId, bool $active): void
    {
        $affiliate = $this->db->table('affiliate_links')->where('id', $affiliateId)->get()->getRowArray();
        if ($affiliate === null) {
            throw new \RuntimeException('Không tìm thấy liên kết affiliate', 404);
        }
        if ((bool) $affiliate['active'] === $active) {
            throw new \RuntimeException('Liên kết affiliate đã ở trạng thái yêu cầu', 409);
        }

        $this->db->transBegin();
        try {
            $this->db->table('affiliate_links')->where('id', $affiliateId)->update([
                'active'     => $active ? 1 : 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->audit->record($adminId, $active ? 'publish' : 'unpublish', 'affiliate_link', $affiliateId, ['title' => $affiliate['title']]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    private function validateGame(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $coverUrl = trim((string) ($input['cover_url'] ?? ''));
        $minPlayers = $this->positiveInt($input['min_players'] ?? null, 'Số người tối thiểu');
        $maxPlayers = $this->positiveInt($input['max_players'] ?? null, 'Số người tối đa');
        $minMinutes = $this->positiveInt($input['min_minutes'] ?? null, 'Thời gian tối thiểu');
        $maxMinutes = $this->positiveInt($input['max_minutes'] ?? null, 'Thời gian tối đa');
        if ($name === '' || mb_strlen($name) > 255 || mb_strlen($description) > 20000 || mb_strlen($coverUrl) > 500) {
            throw new \RuntimeException('Tên, mô tả hoặc ảnh bìa mini game không hợp lệ', 422);
        }
        if ($minPlayers > $maxPlayers || $minMinutes > $maxMinutes) {
            throw new \RuntimeException('Khoảng số người hoặc thời lượng không hợp lệ', 422);
        }
        if ($coverUrl !== ''
            && ! str_starts_with($coverUrl, '/uploads/mini-games/')
            && ! $this->validUrl($coverUrl)) {
            throw new \RuntimeException('URL ảnh bìa không hợp lệ', 422);
        }

        $tags = $this->validateTags($input['tags'] ?? []);
        $steps = $this->validateSteps($input['rule_steps'] ?? []);
        $tips = $input['tips'] ?? [];
        $roles = $input['role_suggestions'] ?? null;
        if (! is_array($tips) || ! ($roles === null || is_array($roles))) {
            throw new \RuntimeException('Mẹo hoặc gợi ý vai trò không hợp lệ', 422);
        }
        foreach ($tips as $tip) {
            if (! is_string($tip) || trim($tip) === '' || mb_strlen($tip) > 1000) {
                throw new \RuntimeException('Mỗi mẹo chơi phải là nội dung văn bản tối đa 1.000 ký tự', 422);
            }
        }

        return [
            'name'             => $name,
            'description'      => $description !== '' ? $description : null,
            'rules'            => $this->rulesText($steps),
            'min_players'      => $minPlayers,
            'max_players'      => $maxPlayers,
            'min_minutes'      => $minMinutes,
            'max_minutes'      => $maxMinutes,
            'cover_url'        => $coverUrl !== '' ? $coverUrl : null,
            'tips'             => $tips === [] ? null : json_encode(array_values($tips), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'role_suggestions' => $roles === null ? null : json_encode($roles, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'tags'             => $tags,
            'rule_steps'       => $steps,
        ];
    }

    /** @return list<array{tag_type:string,value:string}> */
    private function validateTags($tags): array
    {
        if (! is_array($tags)) {
            throw new \RuntimeException('Danh sách thẻ mini game không hợp lệ', 422);
        }
        $allowed = [
            'equipment' => ['none', 'paper', 'cards', 'phone', 'ball'],
            'setting'   => ['car', 'table', 'room', 'outdoor'],
        ];
        $result = [];
        foreach ($tags as $tag) {
            if (! is_array($tag)
                || ! isset($allowed[$tag['tag_type'] ?? ''])
                || ! in_array($tag['value'] ?? null, $allowed[$tag['tag_type']], true)) {
                throw new \RuntimeException('Thẻ mini game không hợp lệ', 422);
            }
            $key = $tag['tag_type'] . ':' . $tag['value'];
            $result[$key] = ['tag_type' => $tag['tag_type'], 'value' => $tag['value']];
        }

        return array_values($result);
    }

    /** @return list<array{title:string,content:string}> */
    private function validateSteps($steps): array
    {
        if (! is_array($steps)) {
            throw new \RuntimeException('Các bước luật chơi không hợp lệ', 422);
        }
        $result = [];
        foreach ($steps as $step) {
            if (! is_array($step)) {
                throw new \RuntimeException('Một bước luật chơi không hợp lệ', 422);
            }
            $title = trim((string) ($step['title'] ?? ''));
            $content = trim((string) ($step['content'] ?? ''));
            if ($title === '' || $content === '' || mb_strlen($title) > 255 || mb_strlen($content) > 5000) {
                throw new \RuntimeException('Tên bước và nội dung luật chơi là bắt buộc', 422);
            }
            $result[] = ['title' => $title, 'content' => $content];
        }

        return $result;
    }

    private function rulesText(array $steps): ?string
    {
        if ($steps === []) {
            return null;
        }

        return implode("\n\n", array_map(
            static fn (array $step): string => $step['title'] . "\n" . $step['content'],
            $steps
        ));
    }

    /** @return array<string,mixed> */
    private function validateAffiliate(array $input): array
    {
        $locationId = $this->optionalPositiveInt($input['location_id'] ?? null);
        $gameId = $this->optionalPositiveInt($input['mini_game_id'] ?? null);
        if (($locationId === null) === ($gameId === null)) {
            throw new \RuntimeException('Liên kết phải thuộc đúng một địa điểm hoặc mini game', 422);
        }
        if ($locationId !== null && $this->db->table('locations')->where('id', $locationId)->countAllResults() === 0) {
            throw new \RuntimeException('Không tìm thấy địa điểm liên kết', 404);
        }
        if ($gameId !== null && $this->db->table('mini_games')->where('id', $gameId)->countAllResults() === 0) {
            throw new \RuntimeException('Không tìm thấy mini game liên kết', 404);
        }
        $provider = trim((string) ($input['provider'] ?? ''));
        $type = (string) ($input['link_type'] ?? '');
        $title = trim((string) ($input['title'] ?? ''));
        $url = trim((string) ($input['url'] ?? ''));
        $image = trim((string) ($input['image_url'] ?? ''));
        $price = $input['price'] ?? null;
        if ($provider === '' || mb_strlen($provider) > 50 || $title === '' || mb_strlen($title) > 255
            || ! in_array($type, ['hotel', 'ticket', 'transport', 'product'], true)
            || ! $this->validUrl($url) || ($image !== '' && (! $this->validUrl($image) || mb_strlen($image) > 500))) {
            throw new \RuntimeException('Thông tin liên kết affiliate không hợp lệ', 422);
        }
        if ($price !== null && $price !== '' && (! is_numeric($price) || (int) $price < 0 || (string) (int) $price !== (string) $price)) {
            throw new \RuntimeException('Giá affiliate phải là số nguyên VND không âm', 422);
        }

        return [
            'location_id'  => $locationId,
            'mini_game_id' => $gameId,
            'provider'     => $provider,
            'link_type'    => $type,
            'title'        => $title,
            'image_url'    => $image !== '' ? $image : null,
            'price'        => $price === null || $price === '' ? null : (int) $price,
            'url'          => $url,
            'active'       => isset($input['active']) && ! (bool) $input['active'] ? 0 : 1,
        ];
    }

    private function validUrl(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        return in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function positiveInt($value, string $label): int
    {
        $parsed = $this->optionalPositiveInt($value);
        if ($parsed === null) {
            throw new \RuntimeException($label . ' phải là số nguyên dương', 422);
        }
        return $parsed;
    }

    private function optionalPositiveInt($value): ?int
    {
        if ((! is_int($value) && ! is_string($value)) || ! ctype_digit((string) $value) || (int) $value < 1) {
            return null;
        }
        return (int) $value;
    }

    /** @return array{0:int,1:int} */
    private function pagination(array $filters): array
    {
        return [
            max(1, (int) ($filters['page'] ?? 1)),
            min(100, max(1, (int) ($filters['per_page'] ?? 20))),
        ];
    }

    /** @return array{page:int,per_page:int,total:int,total_pages:int} */
    private function paginationResult(int $page, int $perPage, int $total): array
    {
        return [
            'page'        => $page,
            'per_page'    => $perPage,
            'total'       => $total,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }
}
