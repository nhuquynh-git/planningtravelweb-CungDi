<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\MiniGameService;
use Tests\Support\DatabaseTestCase;

/** Kiểm tra lọc/random mini game và affiliate chỉ lấy link active. */
final class MiniGameServiceTest extends DatabaseTestCase
{
    protected $namespace = ['CodeIgniter\Settings', 'CodeIgniter\Shield', 'App'];

    protected function setUp(): void
    {
        ob_start();
        try {
            parent::setUp();
        } finally {
            ob_end_clean();
        }
        $this->seedGames();
    }

    public function testFilterByEquipmentAndRandomStaysInsideFilteredSet(): void
    {
        $service = new MiniGameService();
        $filtered = $service->list(['equipment' => 'phone', 'players' => 4]);
        $this->assertCount(1, $filtered);
        $this->assertSame('Chụp ảnh đồng đội', $filtered[0]['name']);

        $random = $service->random(['equipment' => 'phone', 'players' => 4]);
        $this->assertNotNull($random);
        $this->assertSame('Chụp ảnh đồng đội', $random['name']);
    }

    public function testAffiliatesOnlyReturnActive(): void
    {
        $service = new MiniGameService();
        $rows = $service->affiliates([]);
        $this->assertCount(1, $rows);
        $this->assertSame('Link hoạt động', $rows[0]['title']);
    }

    private function seedGames(): void
    {
        $this->db->table('mini_games')->insert([
            'name' => 'Chụp ảnh đồng đội', 'description' => 'Chụp theo chủ đề', 'rules' => 'Quy tục đơn giản',
            'min_players' => 4, 'max_players' => 8, 'min_minutes' => 30, 'max_minutes' => 60,
            'is_published' => 1, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $phoneGame = (int) $this->db->insertID();

        $this->db->table('mini_games')->insert([
            'name' => 'Đố vui', 'description' => 'Câu hỏi nhanh', 'rules' => 'Trả lời đúng được điểm',
            'min_players' => 2, 'max_players' => 12, 'min_minutes' => 15, 'max_minutes' => 45,
            'is_published' => 1, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $cardGame = (int) $this->db->insertID();

        $this->db->table('mini_game_tags')->insertBatch([
            ['mini_game_id' => $phoneGame, 'tag_type' => 'equipment', 'value' => 'phone', 'created_at' => date('Y-m-d H:i:s')],
            ['mini_game_id' => $cardGame, 'tag_type' => 'equipment', 'value' => 'cards', 'created_at' => date('Y-m-d H:i:s')],
        ]);

        $this->db->table('affiliate_links')->insert([
            'mini_game_id' => $phoneGame, 'location_id' => null, 'provider' => 'sample',
            'link_type' => 'product', 'title' => 'Link hoạt động', 'image_url' => null,
            'price' => 1000, 'url' => 'https://example.com', 'active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $this->db->table('affiliate_links')->insert([
            'mini_game_id' => $cardGame, 'location_id' => null, 'provider' => 'sample',
            'link_type' => 'product', 'title' => 'Link ẩn', 'image_url' => null,
            'price' => 2000, 'url' => 'https://example.com', 'active' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
