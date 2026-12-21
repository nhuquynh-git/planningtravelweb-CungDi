<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class Cities5000Seeder extends Seeder
{
    public function run(): void
    {
        $path = dirname(APPPATH) . DIRECTORY_SEPARATOR . 'data'
            . DIRECTORY_SEPARATOR . 'cities5000.txt';
        if (! is_file($path) || ! is_readable($path)) {
            throw new \RuntimeException('Không tìm thấy backend/data/cities5000.txt để nạp danh mục thành phố.');
        }
        $regionsPath = dirname(APPPATH) . DIRECTORY_SEPARATOR . 'data'
            . DIRECTORY_SEPARATOR . 'admin1CodesASCII.txt';
        if (! is_file($regionsPath) || ! is_readable($regionsPath)) {
            throw new \RuntimeException('Không tìm thấy backend/data/admin1CodesASCII.txt để nạp vùng hành chính.');
        }
        $admin1Ids = $this->loadAdmin1Ids($regionsPath);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Không thể đọc backend/data/cities5000.txt.');
        }

        $batch = [];
        $inserted = 0;
        $cityIds = [];
        $administrativeSeats = [];
        try {
            while (($line = fgets($handle)) !== false) {
                $fields = explode("\t", rtrim($line, "\r\n"));
                if (count($fields) < 15 || ! ctype_digit($fields[0])
                    || ! is_numeric($fields[4]) || ! is_numeric($fields[5])
                    || ! ctype_digit($fields[14])) {
                    continue;
                }

                $name = $fields[1];
                if ($fields[8] === 'VN') {
                    $name = strtr($name, ['Ð' => 'Đ', 'ð' => 'đ']);
                }

                $cityId = (int) $fields[0];
                $cityIds[$cityId] = true;
                $admin1Key = $fields[10] === '' ? '' : $fields[8] . '.' . $fields[10];
                $seatRank = match ($fields[7]) {
                    'PPLC' => 2,
                    'PPLA' => 1,
                    default => 0,
                };
                if ($admin1Key !== '' && $seatRank > 0) {
                    $candidate = [
                        'rank' => $seatRank,
                        'population' => (int) $fields[14],
                        'geoname_id' => $cityId,
                        'latitude' => (float) $fields[4],
                        'longitude' => (float) $fields[5],
                    ];
                    $current = $administrativeSeats[$admin1Key] ?? null;
                    if ($current === null || $candidate['rank'] > $current['rank']
                        || ($candidate['rank'] === $current['rank']
                            && $candidate['population'] > $current['population'])) {
                        $administrativeSeats[$admin1Key] = $candidate;
                    }
                }

                $batch[] = [
                    'geoname_id' => $cityId,
                    'name' => mb_substr($name, 0, 200),
                    'name_vi' => null,
                    'ascii_name' => mb_substr($fields[2], 0, 200),
                    'country_code' => strtoupper(mb_substr($fields[8], 0, 2)),
                    'feature_type' => 'city',
                    'latitude' => (float) $fields[4],
                    'longitude' => (float) $fields[5],
                    'population' => (int) $fields[14],
                    'alternate_names' => $fields[3] === '' ? null : $fields[3],
                    'capital_geoname_id' => null,
                    'admin1_geoname_id' => $admin1Ids[$admin1Key] ?? null,
                ];
                if (count($batch) >= 500) {
                    $inserted += $this->insertBatch($batch);
                    $batch = [];
                }
            }
        } finally {
            fclose($handle);
        }

        if ($batch !== []) {
            $inserted += $this->insertBatch($batch);
        }
        $translated = $this->seedVietnameseNames();
        $regions = $this->seedAdmin1Regions($regionsPath, $administrativeSeats, $cityIds);
        $assignedLocations = $this->assignExistingLocationsToCities();
        $assigned = $this->assignExistingStopsToCities();
        echo "Đã nạp/cập nhật {$inserted} thành phố, {$translated} bí danh tiếng Việt cho thành phố, "
            . "{$regions['count']} vùng hành chính ({$regions['capitals']} có thủ phủ), "
            . "{$regions['legacy_aliases']} bí danh tỉnh cũ, gắn {$assignedLocations} địa điểm công khai và "
            . "{$assigned} điểm dừng với thành phố gần nhất.\n";
    }

    /** @return array<string,int> */
    private function loadAdmin1Ids(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Không thể đọc backend/data/admin1CodesASCII.txt.');
        }

        $ids = [];
        try {
            while (($line = fgets($handle)) !== false) {
                $fields = explode("\t", rtrim($line, "\r\n"));
                if (count($fields) !== 4 || ! ctype_digit($fields[3])) {
                    throw new \RuntimeException('Dữ liệu GeoNames admin1CodesASCII.txt không hợp lệ.');
                }
                $ids[$fields[0]] = (int) $fields[3];
            }
        } finally {
            fclose($handle);
        }

        return $ids;
    }

    private function seedVietnameseNames(): int
    {
        $translations = [
            1816670 => ['Beijing', 'Bắc Kinh'],
            1796236 => ['Shanghai', 'Thượng Hải'],
            1809858 => ['Guangzhou', 'Quảng Châu'],
            1795565 => ['Shenzhen', 'Thâm Quyến'],
            1815286 => ['Chengdu', 'Thành Đô'],
            1814906 => ['Chongqing', 'Trùng Khánh'],
            1790630 => ["Xi'an", 'Tây An'],
            1808926 => ['Hangzhou', 'Hàng Châu'],
            1799962 => ['Nanjing', 'Nam Kinh'],
            1791247 => ['Wuhan', 'Vũ Hán'],
            1792947 => ['Tianjin', 'Thiên Tân'],
            1793743 => ['Suzhou', 'Tô Châu'],
            1797929 => ['Qingdao', 'Thanh Đảo'],
            1804651 => ['Kunming', 'Côn Minh'],
            2037013 => ['Harbin', 'Cáp Nhĩ Tân'],
        ];

        foreach ($translations as $geonameId => [$asciiName, $nameVi]) {
            $city = $this->db->table('cities')
                ->where('geoname_id', $geonameId)
                ->where('country_code', 'CN')
                ->where('ascii_name', $asciiName)
                ->get()->getRowArray();
            if ($city === null) {
                throw new \RuntimeException('Không tìm thấy thành phố GeoNames cần gắn tên tiếng Việt: ' . $asciiName);
            }
            $this->db->table('cities')
                ->where('geoname_id', $geonameId)
                ->update(['name_vi' => $nameVi]);
        }

        return count($translations);
    }

    /**
     * @param array<string,array{rank:int,population:int,geoname_id:int,latitude:float,longitude:float}> $seats
     * @param array<int,true> $cityIds
     * @return array{count:int,capitals:int,legacy_aliases:int}
     */
    private function seedAdmin1Regions(string $path, array $seats, array $cityIds): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Không thể đọc backend/data/admin1CodesASCII.txt.');
        }

        $vietnamRegions = $this->vietnamRegions();
        $foundVietnamRegions = [];
        $regionBatch = [];
        $regionIds = [];
        $count = 0;
        $capitalCount = 0;
        $legacyAliasCount = 0;
        try {
            while (($line = fgets($handle)) !== false) {
                $fields = explode("\t", rtrim($line, "\r\n"));
                if (count($fields) !== 4 || ! ctype_digit($fields[3])) {
                    throw new \RuntimeException('Dữ liệu GeoNames admin1CodesASCII.txt không hợp lệ.');
                }

                $admin1Key = $fields[0];
                $regionId = (int) $fields[3];
                if (isset($regionIds[$regionId]) || isset($cityIds[$regionId])) {
                    throw new \RuntimeException('GeoNames ID vùng bị trùng hoặc trùng với ID thành phố: ' . $regionId);
                }
                $regionIds[$regionId] = true;
                [$countryCode] = explode('.', $admin1Key, 2);
                $metadata = $vietnamRegions[$admin1Key] ?? null;
                if ($metadata !== null) {
                    $foundVietnamRegions[$admin1Key] = true;
                }
                $seat = $seats[$admin1Key] ?? null;
                if ($seat !== null && ! isset($cityIds[$seat['geoname_id']])) {
                    throw new \RuntimeException('Không tìm thấy thủ phủ GeoNames trong danh mục thành phố: ' . $admin1Key);
                }
                $aliases = $this->expandAliases($metadata['aliases'] ?? []);
                $legacyAliasCount += count($metadata['aliases'] ?? []);

                $regionBatch[] = [
                    'geoname_id' => $regionId,
                    'name' => mb_substr($fields[1], 0, 200),
                    'name_vi' => $metadata['name_vi'] ?? null,
                    'ascii_name' => mb_substr($fields[2], 0, 200),
                    'country_code' => strtoupper(mb_substr($countryCode, 0, 2)),
                    'feature_type' => 'region',
                    'latitude' => $seat['latitude'] ?? null,
                    'longitude' => $seat['longitude'] ?? null,
                    'population' => $seat['population'] ?? 0,
                    'alternate_names' => $aliases === [] ? null : implode(',', $aliases),
                    'capital_geoname_id' => $seat['geoname_id'] ?? null,
                    'admin1_geoname_id' => null,
                ];
                if (count($regionBatch) >= 500) {
                    $this->assertRegionBatchHasNoCityCollisions($regionBatch);
                    $this->insertBatch($regionBatch);
                    $count += count($regionBatch);
                    $capitalCount += count(array_filter(
                        $regionBatch,
                        static fn (array $row): bool => $row['capital_geoname_id'] !== null
                    ));
                    $regionBatch = [];
                }
            }
        } finally {
            fclose($handle);
        }

        if ($regionBatch !== []) {
            $this->assertRegionBatchHasNoCityCollisions($regionBatch);
            $this->insertBatch($regionBatch);
            $count += count($regionBatch);
            $capitalCount += count(array_filter(
                $regionBatch,
                static fn (array $row): bool => $row['capital_geoname_id'] !== null
            ));
        }
        $missingVietnamRegions = array_diff(array_keys($vietnamRegions), array_keys($foundVietnamRegions));
        if ($missingVietnamRegions !== []) {
            throw new \RuntimeException(
                'GeoNames thiếu vùng Việt Nam: ' . implode(', ', $missingVietnamRegions)
            );
        }

        return [
            'count' => $count,
            'capitals' => $capitalCount,
            'legacy_aliases' => $legacyAliasCount,
        ];
    }

    /**
     * @param list<array<string,int|float|string|null>> $rows
     */
    private function assertRegionBatchHasNoCityCollisions(array $rows): void
    {
        $ids = array_column($rows, 'geoname_id');
        $existing = $this->db->table('cities')
            ->select('geoname_id, feature_type')
            ->whereIn('geoname_id', $ids)
            ->get()->getResultArray();
        foreach ($existing as $row) {
            if ($row['feature_type'] !== 'region') {
                throw new \RuntimeException('Không ghi đè thành phố bằng bản ghi vùng GeoNames: ' . $row['geoname_id']);
            }
        }
    }

    /** @return array<string,array{name_vi:string,aliases:list<string>}> */
    private function vietnamRegions(): array
    {
        return [
            'VN.01' => ['name_vi' => 'Hà Nội', 'aliases' => []],
            'VN.04' => ['name_vi' => 'Cao Bằng', 'aliases' => []],
            'VN.08' => ['name_vi' => 'Tuyên Quang', 'aliases' => ['Hà Giang']],
            'VN.11' => ['name_vi' => 'Điện Biên', 'aliases' => []],
            'VN.12' => ['name_vi' => 'Lai Châu', 'aliases' => []],
            'VN.14' => ['name_vi' => 'Sơn La', 'aliases' => []],
            'VN.15' => ['name_vi' => 'Lào Cai', 'aliases' => ['Yên Bái']],
            'VN.19' => ['name_vi' => 'Thái Nguyên', 'aliases' => ['Bắc Kạn']],
            'VN.20' => ['name_vi' => 'Lạng Sơn', 'aliases' => []],
            'VN.22' => ['name_vi' => 'Quảng Ninh', 'aliases' => []],
            'VN.24' => ['name_vi' => 'Bắc Ninh', 'aliases' => ['Bắc Giang']],
            'VN.25' => ['name_vi' => 'Phú Thọ', 'aliases' => ['Hòa Bình', 'Vĩnh Phúc']],
            'VN.31' => ['name_vi' => 'Hải Phòng', 'aliases' => ['Hải Dương']],
            'VN.33' => ['name_vi' => 'Hưng Yên', 'aliases' => ['Thái Bình']],
            'VN.37' => ['name_vi' => 'Ninh Bình', 'aliases' => ['Hà Nam', 'Nam Định']],
            'VN.38' => ['name_vi' => 'Thanh Hóa', 'aliases' => []],
            'VN.40' => ['name_vi' => 'Nghệ An', 'aliases' => []],
            'VN.42' => ['name_vi' => 'Hà Tĩnh', 'aliases' => []],
            'VN.44' => ['name_vi' => 'Quảng Trị', 'aliases' => ['Quảng Bình']],
            'VN.46' => ['name_vi' => 'Huế', 'aliases' => ['Thừa Thiên Huế']],
            'VN.48' => ['name_vi' => 'Đà Nẵng', 'aliases' => ['Quảng Nam']],
            'VN.51' => ['name_vi' => 'Quảng Ngãi', 'aliases' => ['Kon Tum']],
            'VN.52' => ['name_vi' => 'Gia Lai', 'aliases' => ['Bình Định']],
            'VN.56' => ['name_vi' => 'Khánh Hòa', 'aliases' => ['Ninh Thuận']],
            'VN.66' => ['name_vi' => 'Đắk Lắk', 'aliases' => ['Phú Yên']],
            'VN.68' => ['name_vi' => 'Lâm Đồng', 'aliases' => ['Đắk Nông', 'Bình Thuận']],
            'VN.75' => ['name_vi' => 'Đồng Nai', 'aliases' => ['Bình Phước']],
            'VN.79' => ['name_vi' => 'Thành phố Hồ Chí Minh', 'aliases' => ['Bình Dương', 'Bà Rịa - Vũng Tàu']],
            'VN.80' => ['name_vi' => 'Tây Ninh', 'aliases' => ['Long An']],
            'VN.82' => ['name_vi' => 'Đồng Tháp', 'aliases' => ['Tiền Giang']],
            'VN.86' => ['name_vi' => 'Vĩnh Long', 'aliases' => ['Bến Tre', 'Trà Vinh']],
            'VN.91' => ['name_vi' => 'An Giang', 'aliases' => ['Kiên Giang']],
            'VN.92' => ['name_vi' => 'Cần Thơ', 'aliases' => ['Sóc Trăng', 'Hậu Giang']],
            'VN.96' => ['name_vi' => 'Cà Mau', 'aliases' => ['Bạc Liêu']],
        ];
    }

    /** @param list<string> $aliases
     *  @return list<string>
     */
    private function expandAliases(array $aliases): array
    {
        $expanded = [];
        foreach ($aliases as $alias) {
            $expanded[] = $alias;
            $normalized = \Normalizer::normalize($alias, \Normalizer::FORM_D);
            if ($normalized === false) {
                throw new \RuntimeException('Không thể chuẩn hóa bí danh vùng: ' . $alias);
            }
            $ascii = preg_replace('/\p{Mn}+/u', '', $normalized);
            if ($ascii === null) {
                throw new \RuntimeException('Không thể chuẩn hóa bí danh vùng: ' . $alias);
            }
            $ascii = strtr($ascii, ['Đ' => 'D', 'đ' => 'd']);
            if ($ascii !== $alias) {
                $expanded[] = $ascii;
            }
        }

        return array_values(array_unique($expanded));
    }

    private function assignExistingStopsToCities(): int
    {
        $locations = $this->db->table('location_items li')
            ->select('DISTINCT l.id, l.lat, l.lng', false)
            ->join('locations l', 'l.id = li.location_id')
            ->where('li.city_geoname_id IS NULL', null, false)
            ->where('l.lat IS NOT NULL', null, false)
            ->where('l.lng IS NOT NULL', null, false)
            ->get()->getResultArray();
        $cities = new \App\Services\CityCatalogService();
        $assigned = 0;
        foreach ($locations as $location) {
            $city = $cities->nearest((float) $location['lat'], (float) $location['lng']);
            if ($city === null) {
                continue;
            }
            $this->db->table('location_items')
                ->where('location_id', $location['id'])
                ->where('city_geoname_id IS NULL', null, false)
                ->update(['city_geoname_id' => (int) $city['id']]);
            $assigned += $this->db->affectedRows();
        }

        return $assigned;
    }

    private function assignExistingLocationsToCities(): int
    {
        $locations = $this->db->table('locations l')
            ->select('l.id, l.lat, l.lng')
            ->where('l.city_geoname_id IS NULL', null, false)
            ->where('l.lat IS NOT NULL', null, false)
            ->where('l.lng IS NOT NULL', null, false)
            ->get()->getResultArray();
        $cities = new \App\Services\CityCatalogService();
        $assigned = 0;
        foreach ($locations as $location) {
            $city = $cities->nearest((float) $location['lat'], (float) $location['lng']);
            if ($city === null) {
                continue;
            }
            $this->db->table('locations')
                ->where('id', $location['id'])
                ->where('city_geoname_id IS NULL', null, false)
                ->update(['city_geoname_id' => (int) $city['id']]);
            $assigned += $this->db->affectedRows();
        }

        return $assigned;
    }

    /** @param list<array<string,int|float|string|null>> $rows */
    private function insertBatch(array $rows): int
    {
        $values = [];
        foreach ($rows as $row) {
            $values[] = '(' . implode(', ', array_map(
                fn ($value) => $this->db->escape($value),
                array_values($row)
            )) . ')';
        }
        $this->db->query(
            'INSERT INTO cities (geoname_id, name, name_vi, ascii_name, country_code, feature_type, latitude, longitude, population, alternate_names, capital_geoname_id, admin1_geoname_id) VALUES '
            . implode(', ', $values)
            . ' ON DUPLICATE KEY UPDATE name = VALUES(name), ascii_name = VALUES(ascii_name), '
            . 'name_vi = COALESCE(VALUES(name_vi), name_vi), country_code = VALUES(country_code), '
            . 'feature_type = VALUES(feature_type), latitude = VALUES(latitude), longitude = VALUES(longitude), '
            . 'population = VALUES(population), alternate_names = COALESCE(VALUES(alternate_names), alternate_names), '
            . 'capital_geoname_id = COALESCE(VALUES(capital_geoname_id), capital_geoname_id), '
            . 'admin1_geoname_id = COALESCE(VALUES(admin1_geoname_id), admin1_geoname_id)'
        );

        return count($rows);
    }
}
