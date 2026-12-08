<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Địa điểm mẫu đã duyệt cho môi trường dev/demo.
 * Idempotent theo cặp (provider, provider_place_id).
 *
 * Lưu ý: chỉ dùng cho dev/demo. Trên môi trường thật, địa điểm do người dùng
 * đề xuất phải đi qua luồng chờ admin duyệt (LocationDirectoryService).
 */
class LocationSampleSeeder extends Seeder
{
    private const SAMPLES = [
        [
            'name' => 'Hồ Hoàn Kiếm',
            'address' => 'Đinh Tiên Hoàng, Quận Hoàn Kiếm, Hà Nội',
            'description' => 'Trái tim của Hà Nội, nơi có Tháp Rùa và đền Ngọc Sơn.',
            'lat' => 21.0286670,
            'lng' => 105.8524440,
            'provider_class' => 'historic',
            'provider_type' => 'attraction',
        ],
        [
            'name' => 'Văn Miếu - Quốc Tử Giám',
            'address' => '58 Quốc Tử Giám, Quận Đống Đa, Hà Nội',
            'description' => 'Trường đại học đầu tiên của Việt Nam, không gian cổ kính.',
            'lat' => 21.0273000,
            'lng' => 105.8355000,
            'provider_class' => 'historic',
            'provider_type' => 'museum',
        ],
        [
            'name' => 'Hồ Tây',
            'address' => 'Quận Tây Hồ, Hà Nội',
            'description' => 'Hồ lớn nhất Hà Nội, đẹp nhất lúc hoàng hôn và ven đường Thanh Niên.',
            'lat' => 21.0553000,
            'lng' => 105.8231000,
            'provider_class' => 'leisure',
            'provider_type' => 'park',
        ],
        [
            'name' => 'Chợ Bến Thành',
            'address' => 'Lê Lợi, Quận 1, TP. Hồ Chí Minh',
            'description' => 'Khu chợ biểu tượng của Sài Gòn, nhiều đặc sản và quà lưu niệm.',
            'lat' => 10.7725000,
            'lng' => 106.6980000,
            'provider_class' => 'shop',
            'provider_type' => 'supermarket',
        ],
        [
            'name' => 'Dinh Độc Lập',
            'address' => '135 Nam Kỳ Khởi Nghĩa, Quận 1, TP. Hồ Chí Minh',
            'description' => 'Di tích lịch sử quan trọng, kiến trúc độc đáo giữa trung tâm thành phố.',
            'lat' => 10.7772000,
            'lng' => 106.6958000,
            'provider_class' => 'historic',
            'provider_type' => 'attraction',
        ],
        [
            'name' => 'Bà Nà Hills',
            'address' => 'Hòa Ninh, Huyện Hòa Vang, Đà Nẵng',
            'description' => 'Khu du lịch trên núi với Cầu Vàng và khí hậu mát mẻ quanh năm.',
            'lat' => 15.9951000,
            'lng' => 107.9967000,
            'provider_class' => 'tourism',
            'provider_type' => 'attraction',
        ],
        [
            'name' => 'Cầu Rồng',
            'address' => 'Đường Nguyễn Văn Linh, Quận Hải Châu, Đà Nẵng',
            'description' => 'Cây cầu hình rồng phun lửa và nước vào cuối tuần.',
            'lat' => 16.0616000,
            'lng' => 108.2274000,
            'provider_class' => 'tourism',
            'provider_type' => 'attraction',
        ],
        [
            'name' => 'Phố cổ Hội An',
            'address' => 'Phường Minh An, TP. Hội An, Quảng Nam',
            'description' => 'Di sản văn hóa thế giới với những dãy nhà cổ và đèn lồng về đêm.',
            'lat' => 15.8801000,
            'lng' => 108.3380000,
            'provider_class' => 'tourism',
            'provider_type' => 'attraction',
        ],
    ];

    public function run(): void
    {
        $admin = $this->db->table('users')->where('role', 'admin')->orderBy('id', 'asc')->get()->getRowArray();
        $submitterId = $admin !== null ? (int) $admin['id'] : 1;
        $reviewerId = $admin !== null ? (int) $admin['id'] : 1;
        $now = date('Y-m-d H:i:s');
        $inserted = 0;

        foreach (self::SAMPLES as $sample) {
            $providerPlaceId = 'coords:'
                . number_format($sample['lat'], 7, '.', '')
                . ',' . number_format($sample['lng'], 7, '.', '');

            $existing = $this->db->table('locations')
                ->where('provider', 'manual')
                ->where('provider_place_id', $providerPlaceId)
                ->get()->getRowArray();
            if ($existing !== null) {
                continue;
            }

            $this->db->transBegin();
            $this->db->table('locations')->insert([
                'provider' => 'manual',
                'provider_place_id' => $providerPlaceId,
                'name' => $sample['name'],
                'address' => $sample['address'],
                'description' => $sample['description'],
                'lat' => $sample['lat'],
                'lng' => $sample['lng'],
                'provider_class' => $sample['provider_class'],
                'provider_type' => $sample['provider_type'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $locationId = (int) $this->db->insertID();

            $this->db->table('location_submissions')->insert([
                'location_id' => $locationId,
                'submitted_by_user_id' => $submitterId,
                'status' => 'approved',
                'reviewed_by_user_id' => $reviewerId,
                'reviewed_at' => $now,
                'proposed_name' => $sample['name'],
                'description' => $sample['description'],
                'proposed_address' => $sample['address'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                continue;
            }
            $this->db->transCommit();
            $inserted++;
        }

        echo "Đã seed {$inserted} địa điểm mẫu đã duyệt (nếu chưa có).\n";
    }
}
