<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class PublicTravelContentSeeder extends Seeder
{
    public function run(): void
    {
        $admin = $this->db->table('users')->where('role', 'admin')->orderBy('id', 'asc')->get()->getRowArray();
        if ($admin === null) {
            echo "Cần chạy AdminSeeder trước khi seed nội dung công khai.\n";
            return;
        }

        $adminId = (int) $admin['id'];
        $now = date('Y-m-d H:i:s');
        $locationIds = [];
        $locationCount = 0;

        foreach ($this->locations() as $sample) {
            $providerPlaceId = 'sample:' . mb_strtolower(preg_replace('/[^a-z0-9]+/i', '-', $sample['name']));
            $row = $this->db->table('locations')
                ->where('provider', 'manual')
                ->where('provider_place_id', $providerPlaceId)
                ->get()->getRowArray();

            if ($row === null) {
                $this->db->table('locations')->insert([
                    'provider' => 'manual',
                    'provider_place_id' => $providerPlaceId,
                    'name' => $sample['name'],
                    'address' => $sample['address'],
                    'description' => $sample['description'],
                    'lat' => $sample['lat'],
                    'lng' => $sample['lng'],
                    'coords_cached_at' => $now,
                    'rating_avg' => 0,
                    'rating_count' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $locationId = (int) $this->db->insertID();
                $locationCount++;

                $this->db->table('location_submissions')->insert([
                    'location_id' => $locationId,
                    'submitted_by_user_id' => $adminId,
                    'status' => 'approved',
                    'reviewed_by_user_id' => $adminId,
                    'reviewed_at' => $now,
                    'proposed_name' => $sample['name'],
                    'proposed_address' => $sample['address'],
                    'description' => $sample['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $locationId = (int) $row['id'];
            }

            $locationIds[$sample['name']] = $locationId;
        }

        $planCount = 0;
        foreach ($this->plans() as $plan) {
            $existing = $this->db->table('plans')
                ->where('title', $plan['title'])
                ->where('owner_user_id', $adminId)
                ->get()->getRowArray();
            if ($existing !== null) {
                continue;
            }

            $inviteCode = 'CD' . strtoupper(bin2hex(random_bytes(4)));
            $this->db->transBegin();
            $this->db->table('plans')->insert([
                'owner_user_id' => $adminId,
                'owner_id' => $adminId,
                'title' => $plan['title'],
                'description' => $plan['description'],
                'start_date' => null,
                'end_date' => null,
                'destination_source_kind' => 'manual',
                'destination_source_key' => null,
                'destination_source_reference' => null,
                'destination_name' => $plan['destination'],
                'destination' => $plan['destination'],
                'destination_address' => $plan['destination_address'],
                'destination_latitude' => $plan['lat'],
                'destination_longitude' => $plan['lng'],
                'invite_code' => $inviteCode,
                'type' => 'resort',
                'status' => 'active',
                'visibility' => 'public',
                'duration_days' => $plan['duration_days'],
                'estimated_total_cost' => $plan['estimated_cost'],
                'actual_total_cost' => null,
                'est_cost_per_person_day' => intdiv($plan['estimated_cost'], $plan['duration_days']),
                'like_count' => 0,
                'comment_count' => 0,
                'share_count' => 0,
                'save_count' => 0,
                'plan_tier' => 'standard',
                'is_official' => 1,
                'ai_messages_used' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $planId = (int) $this->db->insertID();

            $this->db->table('plan_members')->insert([
                'plan_id' => $planId,
                'user_id' => $adminId,
                'added_by_user_id' => $adminId,
                'joined_at' => $now,
                'role' => 'truong_nhom',
                'status' => 'active',
            ]);

            foreach ($plan['days'] as $dayIndex => $day) {
                $this->db->table('routes')->insert([
                    'plan_id' => $planId,
                    'name' => $day['name'],
                    'day_number' => $dayIndex + 1,
                    'order_index' => $dayIndex,
                    'total_distance' => 0,
                    'total_duration_minutes' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $routeId = (int) $this->db->insertID();

                foreach ($day['locations'] as $locationIndex => $locationName) {
                    $locationId = $locationIds[$locationName] ?? null;
                    if ($locationId === null) {
                        continue;
                    }
                    $this->db->table('location_items')->insert([
                        'route_id' => $routeId,
                        'location_id' => $locationId,
                        'category' => $locationIndex === 0 ? 'noi_o' : 'vui_choi',
                        'order_index' => $locationIndex,
                        'is_anchor' => $locationIndex === 0 ? 1 : 0,
                        'estimated_cost' => $locationIndex === 0 ? 300000 : 120000,
                        'actual_cost' => null,
                        'scheduled_time' => null,
                        'note' => 'Hoạt động tham khảo trong plan mẫu.',
                        'travel_mode' => 'motorbike',
                        'distance_from_anchor' => null,
                        'duration_from_anchor_minutes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                continue;
            }
            $this->db->transCommit();
            $planCount++;
        }

        echo "Đã seed {$locationCount} địa điểm mới và {$planCount} plan mẫu công khai (nếu chưa có).\n";
    }

    private function locations(): array
    {
        $sets = [
            'Đà Lạt' => [
                ['Hồ Xuân Hương', 'Quận 1, Đà Lạt, Lâm Đồng', 11.9407, 108.4375],
                ['Quảng trường Lâm Viên', 'Trần Quốc Toản, Đà Lạt', 11.9441, 108.4445],
                ['Chợ đêm Đà Lạt', 'Nguyễn Thị Nghĩa, Đà Lạt', 11.9448, 108.4367],
                ['Dinh Bảo Đại', 'Trường Lê Hồng Phong, Đà Lạt', 11.9495, 108.4262],
                ['Ga Đà Lạt', 'Quang Trung, Đà Lạt', 11.9444, 108.4592],
                ['Thung lũng tình yêu', 'Mai Anh Đào, Đà Lạt', 11.9813, 108.4501],
                ['Thiền viện Trúc Lâm', 'Phường 3, Đà Lạt', 11.9018, 108.4332],
                ['Chùa Linh Phước', 'Tự Phước, Trạm Hành, Đà Lạt', 11.9739, 108.4962],
                ['Domaine de Marie', 'Mai Anh Đào, Đà Lạt', 11.9406, 108.4335],
                ['Vườn hoa thành phố', 'Phù Đổng Thiên Vương, Đà Lạt', 11.9519, 108.4392],
                ['Hồ Tuyền Lâm', 'Phường Tứ Phương, Đà Lạt', 11.8966, 108.4194],
                ['Đồi Cù', 'Phù Đổng Thiên Vương, Đà Lạt', 11.9621, 108.4381],
                ['Thác Cam Ly', 'Dùng Sĩ Bình, Đà Lạt', 11.9609, 108.4327],
                ['Thác Datanla', 'QL20, Đà Lạt', 11.9059, 108.4467],
                ['Đồi chè Cầu Đất', 'Xã Trạm Hành, Đà Lạt', 11.7593, 108.4864],
                ['Hầm rượu Vang Đà Lạt', 'Vạn Thành, Đà Lạt', 11.9254, 108.4241],
                ['Cáp treo Đồi Robin', 'Tùng Lâm, Đà Lạt', 11.9441, 108.4428],
                ['Langbiang', 'Lạc Dương, Đà Lạt', 12.0146, 108.4177],
                ['Fresh Garden', 'Cam Ly, Đà Lạt', 11.9613, 108.4439],
                ['Cảm Tưởng Đà Lạt', 'Võ Trường Toản, Đà Lạt', 11.9281, 108.4334],
                ['Làng Cù Lần', 'Suối Cạn, Lạc Dương', 12.0176, 108.4191],
                ['Thác Prenn', 'QL20, Đà Lạt', 11.8408, 108.4315],
                ['Hồ Than Thở', 'Quốc lộ 20, Đà Lạt', 11.9784, 108.4425],
                ['Trường Đại học Đà Lạt', 'Phù Đổng Thiên Vương, Đà Lạt', 11.9564, 108.4376],
                ['Phố ẩm thực Lãnh Binh Thăng', 'Lãnh Binh Thăng, Đà Lạt', 11.9416, 108.4379],
            ],
            'Nha Trang' => [
                ['Tháp Bà Ponagar', 'Vĩnh Phước, Nha Trang', 12.2651, 109.1953],
                ['Viện Hải dương học', 'Cầu Đá, Nha Trang', 12.2259, 109.2894],
                ['Hòn Chồng', 'Vĩnh Phước, Nha Trang', 12.2724, 109.2052],
                ['Hòn Một', 'Vĩnh Nguyên, Nha Trang', 12.2139, 109.2582],
                ['Hòn Mun', 'Vịnh Nha Trang', 12.1632, 109.2902],
                ['Vinpearl Harbour', 'Vĩnh Nguyên, Nha Trang', 12.2382, 109.2547],
                ['VinWonders Nha Trang', 'Hòn Tre, Nha Trang', 12.2179, 109.2416],
                ['Bãi Tranh', 'Hòn Tre, Nha Trang', 12.1843, 109.2164],
                ['Bãi Dài Nha Trang', 'Cam Hải Đông, Cam Ranh', 12.0991, 109.1502],
                ['Đồi Con Heo', 'Vĩnh Hòa, Nha Trang', 12.2397, 109.2107],
                ['Chùa Long Sơn', '23 Tháng 10, Nha Trang', 12.2536, 109.1962],
                ['Nhà thờ Núi', 'Thái Nguyên, Nha Trang', 12.2451, 109.1901],
                ['Cầu Trần Phú', 'Trần Phú, Nha Trang', 12.2499, 109.1947],
                ['Bãi biển Nha Trang', 'Trần Phú, Nha Trang', 12.2453, 109.1958],
                ['Khu du lịch Ba Hồ', 'Ninh Ích, Ninh Hòa', 12.3914, 109.1211],
                ['Thác Yang Bay', 'Khánh Phú, Khánh Vĩnh', 12.3057, 109.0223],
                ['Vườn nho Ba Mợn', 'Ba Ngòi, Cam Ranh', 11.9411, 109.1562],
                ['Đầm Sen Nha Trang', 'Vĩnh Thạnh, Nha Trang', 12.2819, 109.2046],
                ['Hòn Tằm', 'Vịnh Nha Trang', 12.1887, 109.2212],
                ['Làng Yến đảo Yến', 'Hòn Nội, Nha Trang', 12.1894, 109.2557],
                ['Đảo Điệp Sơn', 'Vạn Ninh, Khánh Hòa', 12.6984, 109.3148],
                ['Công viên Phố Biển', 'Trần Phú, Nha Trang', 12.2672, 109.2023],
                ['Chợ Đầm', 'Trần Phú, Nha Trang', 12.2446, 109.1961],
                ['Am Chúa', 'Diên Khánh, Khánh Hòa', 12.2356, 109.2311],
                ['Hồ Đá Bàn', 'Lương Hòa, Ninh Hòa', 12.5286, 109.2031],
            ],
            'Vũng Tàu' => [
                ['Tượng Chúa Kitô Vua', 'Núi Nhỏ, Vũng Tàu', 10.3261, 107.0841],
                ['Ngọn Hải đăng Vũng Tàu', 'Núi Nhỏ, Vũng Tàu', 10.3266, 107.0824],
                ['Bạch Dinh', 'Trần Phú, Vũng Tàu', 10.3395, 107.0781],
                ['Bãi Sau', 'Thùy Vân, Vũng Tàu', 10.3533, 107.0741],
                ['Bãi Trước', 'Quang Trung, Vũng Tàu', 10.3428, 107.0735],
                ['Bãi Dứa', 'Hạ Long, Vũng Tàu', 10.3529, 107.0835],
                ['Hòn Bà', 'Bãi Sau, Vũng Tàu', 10.3571, 107.0718],
                ['Chùa Nietban Tịnh Xá', 'Hạ Long, Vũng Tàu', 10.3621, 107.0927],
                ['Chùa Đại Tòng Lâm', 'Núi Dinh, Bà Rịa', 10.5675, 107.2248],
                ['Mũi Nghinh Phong', 'Núi Nhỏ, Vũng Tàu', 10.3248, 107.0911],
                ['Cáp treo Vũng Tàu', 'Quang Trung, Vũng Tàu', 10.3386, 107.0731],
                ['Hồ Mây', 'Trần Phú, Vũng Tàu', 10.3617, 107.0771],
                ['Khu nhà lồng 1970', 'Võ Thị Sáu, Vũng Tàu', 10.3461, 107.0758],
                ['Bến đò Bạch Đằng', 'Bạch Đằng, Vũng Tàu', 10.3453, 107.0727],
                ['Dinh Cô', 'Long Sơn, Vũng Tàu', 10.4251, 107.2104],
                ['Đảo Gò Găng', 'Gò Găng, Vũng Tàu', 10.3898, 107.0812],
                ['Sân Golf Long Tân', 'Long Tân, Bà Rịa', 10.5238, 107.2261],
                ['Suối Nghệ', 'Châu Đức, Bà Rịa', 10.6981, 107.2844],
                ['Đồi Rồng', 'Bà Rịa, Vũng Tàu', 10.5261, 107.1752],
                ['Bãi Phước Hải', 'Đất Đỏ, Bà Rịa', 10.4141, 107.2692],
                ['Khu du lịch Ba Vì', 'Long Hải, Long Điền', 10.4932, 107.2441],
                ['Chùa Quan Âm', 'Lê Lợi, Vũng Tàu', 10.3524, 107.0812],
                ['Vũng Tàu Marina', 'Quang Trung, Vũng Tàu', 10.3455, 107.0708],
                ['Bảo tàng Vũ khí', 'Lê Lai, Vũng Tàu', 10.3473, 107.0832],
                ['Chợ Xóm Lưới', 'Xóm Lưới, Vũng Tàu', 10.3501, 107.0701],
            ],
            'Phú Quốc' => [
                ['Bãi Sao', 'An Thới, Phú Quốc', 10.0067, 104.0177],
                ['Bãi Dài', 'Gành Dầu, Phú Quốc', 10.3301, 103.8331],
                ['Bãi Kem', 'An Thới, Phú Quốc', 10.0034, 104.0126],
                ['VinWonders Phú Quốc', 'Gành Dầu, Phú Quốc', 10.3314, 103.8608],
                ['Vinpearl Safari', 'Gành Dầu, Phú Quốc', 10.3415, 103.8521],
                ['Grand World Phú Quốc', 'Bãi Thơm, Phú Quốc', 10.3248, 103.8697],
                ['Dinh Cậu', 'Dương Đông, Phú Quốc', 10.2125, 103.9634],
                ['Chợ đêm Phú Quốc', 'Dương Đông, Phú Quốc', 10.2132, 103.9687],
                ['Nhà tù Phú Quốc', 'An Thới, Phú Quốc', 10.0324, 104.0055],
                ['Rạch Vẹm', 'Gành Dầu, Phú Quốc', 10.3774, 103.9121],
                ['Hòn Thơm', 'An Thới, Phú Quốc', 10.0031, 104.0241],
                ['Hòn Móng Tay', 'An Thới, Phú Quốc', 9.9891, 104.0121],
                ['Hòn Gầm Ghì', 'An Thới, Phú Quốc', 9.9636, 103.9821],
                ['Suối Tranh', 'Dương Tơ, Phú Quốc', 10.1732, 104.0031],
                ['Suối Đá Bàn', 'Cửa Cạn, Phú Quốc', 10.2931, 103.9552],
                ['Hồ Tràm', 'Cửa Cạn, Phú Quốc', 10.2616, 103.9141],
                ['Vườn tiêu Phú Quốc', 'Dương Tơ, Phú Quốc', 10.1446, 104.0077],
                ['Rừng trùng duệ', 'Gành Dầu, Phú Quốc', 10.2912, 103.8211],
                ['Cầu Hôn', 'An Thới, Phú Quốc', 10.0021, 104.0157],
                ['Cột cờ Phú Quốc', 'Dương Đông, Phú Quốc', 10.2122, 103.9641],
                ['Khu bảo tồn Hòn Thơm', 'An Thới, Phú Quốc', 10.0012, 104.0213],
                ['Phú Quốc Bee Farm', 'Cửa Cạn, Phú Quốc', 10.2334, 103.9114],
                ['Sim wine Phú Quốc', 'Dương Tơ, Phú Quốc', 10.1721, 104.0081],
                ['Pepper Farm', 'Gành Dầu, Phú Quốc', 10.3184, 103.8751],
                ['Cảng An Thới', 'An Thới, Phú Quốc', 10.0271, 104.0202],
            ],
        ];

        $result = [];
        foreach ($sets as $city => $items) {
            foreach ($items as $item) {
                $result[] = [
                    'name' => $item[0],
                    'address' => $item[1],
                    'description' => 'Điểm tham quan nổi bật tại ' . $city . ', tham khảo khi lên lịch trình.',
                    'lat' => $item[2],
                    'lng' => $item[3],
                ];
            }
        }
        return $result;
    }

    private function plans(): array
    {
        $destinations = [
            'Đà Lạt' => ['Xã/Phường Đà Lạt, Lâm Đồng', 11.9404, 108.4583],
            'Nha Trang' => ['Phường Nha Trang, Khánh Hòa', 12.2388, 109.1967],
            'Vũng Tàu' => ['Thành phố Vũng Tàu, Bà Rịa - Vũng Tàu', 10.3460, 107.0843],
            'Phú Quốc' => ['Thành phố Phú Quốc, Kiên Giang', 10.2230, 103.9680],
        ];
        $durationTemplates = [
            1 => [
                ['Ngắm cảnh buổi sáng', 1],
                ['Khám phá trung tâm', 1],
                ['Thưởng thức ẩm thực', 1],
            ],
            2 => [
                ['Ngày 1 - Khám phá', 1],
                ['Ngày 1 - Trải nghiệm', 1],
                ['Ngày 2 - Thiên nhiên', 2],
            ],
            3 => [
                ['Ngày 1 - Thành phố', 1],
                ['Ngày 1 - Văn hóa', 1],
                ['Ngày 2 - Thiên nhiên', 2],
                ['Ngày 2 - Nghỉ dưỡng', 2],
                ['Ngày 3 - Trải nghiệm', 3],
            ],
        ];
        $locationNames = [
            'Đà Lạt' => ['Hồ Xuân Hương', 'Quảng trường Lâm Viên', 'Dinh Bảo Đại', 'Thung lũng tình yêu', 'Thiền viện Trúc Lâm', 'Hồ Tuyền Lâm', 'Thác Datanla', 'Ga Đà Lạt', 'Chùa Linh Phước'],
            'Nha Trang' => ['Bãi biển Nha Trang', 'Tháp Bà Ponagar', 'Chùa Long Sơn', 'Viện Hải dương học', 'VinWonders Nha Trang', 'Hòn Tằm', 'Hòn Mun', 'Chợ Đầm', 'Đầm Sen Nha Trang'],
            'Vũng Tàu' => ['Bãi Trước', 'Bạch Dinh', 'Tượng Chúa Kitô Vua', 'Ngọn Hải đăng Vũng Tàu', 'Bãi Sau', 'Hòn Bà', 'Hồ Mây', 'Mũi Nghinh Phong', 'Chùa Đại Tòng Lâm'],
            'Phú Quốc' => ['Dinh Cậu', 'Chợ đêm Phú Quốc', 'Bãi Dài', 'VinWonders Phú Quốc', 'Suối Tranh', 'Bãi Sao', 'Hòn Thơm', 'Nhà tù Phú Quốc', 'Grand World Phú Quốc'],
        ];

        $plans = [];
        foreach ($destinations as $destination => [$address, $lat, $lng]) {
            $names = $locationNames[$destination];
            foreach ([1, 2, 3] as $duration) {
                $days = [];
                $template = $durationTemplates[$duration];
                $cursor = 0;
                foreach ($template as $index => [$name, $dayNumber]) {
                    if (! isset($days[$dayNumber - 1])) {
                        $days[$dayNumber - 1] = ['name' => 'Ngày ' . $dayNumber . ' - ' . $destination, 'locations' => []];
                    }
                    $days[$dayNumber - 1]['locations'][] = $names[$cursor % count($names)];
                    $cursor++;
                    if ($duration === 3 && $dayNumber === 1) {
                        $days[$dayNumber - 1]['locations'][] = $names[($cursor + 1) % count($names)];
                        $cursor++;
                    }
                    if ($duration >= 2 && $dayNumber === 2) {
                        $days[$dayNumber - 1]['locations'][] = $names[($cursor + 2) % count($names)];
                        $cursor++;
                    }
                }
                ksort($days);
                $days = array_values($days);

                $plans[] = [
                    'title' => 'Lịch trình ' . $destination . ' ' . $duration . ' ngày',
                    'description' => 'Plan mẫu tham khảo cho chuyến đi ' . $destination . ' trong ' . $duration . ' ngày.',
                    'destination' => $destination,
                    'destination_address' => $address,
                    'lat' => $lat,
                    'lng' => $lng,
                    'duration_days' => $duration,
                    'estimated_cost' => $duration * 1500000,
                    'days' => $days,
                ];
            }
        }
        return $plans;
    }
}
