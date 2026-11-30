<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Mini game mẫu + tag (SPEC §11). Idempotent theo tên.
 * KHÔNG seed plan/sample plan giả — chỉ seed catalog mini game.
 */
class MiniGameSampleSeeder extends Seeder
{
    private const SAMPLES = [
        [
            'name'        => 'Mò tìm kho báu',
            'description' => 'Tìm các điểm đến bí mật trong khu vực.',
            'rules'       => 'Chia nhóm, mỗi nhóm nhận một bản đồ. Tìm đủ 5 địa điểm trong 60 phút.',
            'min_players' => 2,
            'max_players' => 8,
            'min_minutes' => 30,
            'max_minutes' => 60,
            'tags'        => [
                ['equipment', 'phone'],
                ['setting', 'outdoor'],
            ],
        ],
        [
            'name'        => 'Đố vui du lịch',
            'description' => 'Câu hỏi nhanh về vùng đất đang đi qua.',
            'rules'       => 'Mỗi lượt một câu, trả lời đúng được 1 điểm. Highest score thắng.',
            'min_players' => 2,
            'max_players' => 12,
            'min_minutes' => 15,
            'max_minutes' => 45,
            'tags'        => [
                ['equipment', 'cards'],
                ['setting', 'table'],
            ],
        ],
        [
            'name'        => 'Chụp ảnh đồng đội',
            'description' => 'Chụp ảnh theo chủ đề do nhóm khác bốc thăm.',
            'rules'       => 'Mỗi nhóm bốc 3 chủ đề, có 30 phút để chụp. Ban giám khảo là các nhóm còn lại.',
            'min_players' => 4,
            'max_players' => 16,
            'min_minutes' => 30,
            'max_minutes' => 90,
            'tags'        => [
                ['equipment', 'phone'],
                ['setting', 'room'],
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::SAMPLES as $sample) {
            $exists = $this->db->table('mini_games')
                ->where('name', $sample['name'])
                ->countAllResults();
            if ($exists > 0) {
                continue;
            }

            $this->db->table('mini_games')->insert([
                'name'        => $sample['name'],
                'description' => $sample['description'],
                'rules'       => $sample['rules'],
                'min_players' => $sample['min_players'],
                'max_players' => $sample['max_players'],
                'min_minutes' => $sample['min_minutes'],
                'max_minutes' => $sample['max_minutes'],
                'is_published'=> 1,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
            $gameId = $this->db->insertID();

            foreach ($sample['tags'] as [$tagType, $value]) {
                $this->db->table('mini_game_tags')->insert([
                    'mini_game_id' => $gameId,
                    'tag_type'     => $tagType,
                    'value'        => $value,
                    'created_at'   => date('Y-m-d H:i:s'),
                ]);
            }
        }

        echo "Đã seed " . count(self::SAMPLES) . " mini game mẫu (nếu chưa có).\n";
    }
}
