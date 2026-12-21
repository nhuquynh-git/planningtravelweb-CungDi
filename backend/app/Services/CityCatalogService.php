<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

class CityCatalogService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? \Config\Database::connect();
    }

    /** @return list<array<string,mixed>> */
    public function search(string $query): array
    {
        [$query, $asciiQuery] = $this->normalizeQuery($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        $builder = $this->db->table('cities')
            ->select('geoname_id AS id, name, name_vi, ascii_name, country_code, feature_type, latitude, longitude, admin1_geoname_id, capital_geoname_id')
            ->groupStart()
            ->like('name', $query)
            ->orLike('name_vi', $query)
            ->orLike('ascii_name', $query)
            ->orLike('alternate_names', $query)
            ->orLike('country_code', $query);
        if ($asciiQuery !== '' && strcasecmp($asciiQuery, $query) !== 0) {
            $builder->orLike('ascii_name', $asciiQuery)
                ->orLike('name_vi', $asciiQuery)
                ->orLike('alternate_names', $asciiQuery);
        }
        $capitalIds = $this->capitalCityIdsForSearch($query);
        if ($capitalIds !== []) {
            $builder->orWhereIn('geoname_id', $capitalIds);
        }

        return $builder->groupEnd()
            ->orderBy('population', 'DESC')
            ->limit(20)
            ->get()->getResultArray();
    }

    /** @return list<int> */
    public function capitalCityIdsForSearch(string $query): array
    {
        [$query, $asciiQuery] = $this->normalizeQuery($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        $builder = $this->db->table('cities')
            ->select('capital_geoname_id')
            ->where('feature_type', 'region')
            ->where('capital_geoname_id IS NOT NULL', null, false)
            ->groupStart()
            ->like('name', $query)
            ->orLike('name_vi', $query)
            ->orLike('ascii_name', $query)
            ->orLike('alternate_names', $query)
            ->orLike('country_code', $query);
        if ($asciiQuery !== '' && strcasecmp($asciiQuery, $query) !== 0) {
            $builder->orLike('name_vi', $asciiQuery)
                ->orLike('ascii_name', $asciiQuery)
                ->orLike('alternate_names', $asciiQuery);
        }

        $rows = $builder->groupEnd()->get()->getResultArray();
        $ids = array_map(static fn (array $row): int => (int) $row['capital_geoname_id'], $rows);

        return array_values(array_unique($ids));
    }

    /** @return array<string,mixed>|null */
    public function findById(int $cityId): ?array
    {
        return $this->db->table('cities')
            ->select('geoname_id AS id, name, name_vi, ascii_name, country_code, feature_type, latitude, longitude, admin1_geoname_id, capital_geoname_id')
            ->where('geoname_id', $cityId)
            ->get()->getRowArray();
    }

    /** @return array<string,mixed>|null */
    public function nearest(float $latitude, float $longitude, float $maxDistanceKm = 50): ?array
    {
        if (! is_finite($latitude) || ! is_finite($longitude)
            || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new \RuntimeException('Tọa độ địa điểm không hợp lệ', 422);
        }

        $row = $this->db->query(
            'SELECT geoname_id AS id, name, name_vi, ascii_name, country_code, feature_type, latitude, longitude,
                    6371 * 2 * ASIN(SQRT(LEAST(1,
                        POWER(SIN(RADIANS(latitude - ?) / 2), 2)
                        + COS(RADIANS(?)) * COS(RADIANS(latitude))
                        * POWER(SIN(RADIANS(longitude - ?) / 2), 2)
                    ))) AS distance_km
             FROM cities
             WHERE feature_type = ?
             ORDER BY distance_km ASC
             LIMIT 1',
            [$latitude, $latitude, $longitude, 'city']
        )->getRowArray();

        return $row !== null && (float) $row['distance_km'] <= $maxDistanceKm ? $row : null;
    }

    /** @return array{string,string} */
    private function normalizeQuery(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) > 100) {
            throw new \RuntimeException('Từ khóa thành phố không được vượt quá 100 ký tự', 422);
        }
        if (mb_strlen($query) < 2) {
            return [$query, ''];
        }
        if (! mb_check_encoding($query, 'UTF-8')) {
            throw new \RuntimeException('Từ khóa thành phố không đúng định dạng Unicode', 422);
        }
        $normalizedQuery = \Normalizer::normalize($query, \Normalizer::FORM_D);
        if ($normalizedQuery === false) {
            throw new \RuntimeException('Không thể chuẩn hóa từ khóa thành phố', 500);
        }
        $asciiQuery = preg_replace('/\p{Mn}+/u', '', $normalizedQuery);
        if ($asciiQuery === null) {
            throw new \RuntimeException('Không thể chuẩn hóa từ khóa thành phố', 500);
        }

        return [$query, strtr($asciiQuery, ['Đ' => 'D', 'đ' => 'd'])];
    }
}
