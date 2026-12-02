<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Tìm địa điểm qua OpenStreetMap Nominatim và cache vào bảng locations.
 * Không dùng Google Maps. Nominatim public giới hạn 1 request/giây và cấm autocomplete,
 * nên UI chỉ gọi khi người dùng bấm "Tìm kiếm" (không gọi per-keystroke).
 */
class LocationService
{
    private const NOMINATIM_URL = 'https://nominatim.openstreetmap.org/search';
    private const THROTTLE_FILE = 'cungdi_nominatim_last_call';

    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /** @return list<array<string,mixed>> */
    public function search(string $query, int $limit = 8): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        if (mb_strlen($query) > 200) {
            throw new \RuntimeException('Từ khóa tìm kiếm quá dài', 422);
        }
        if (strtolower((string) env('LOCATION_PROVIDER', 'nominatim')) !== 'nominatim') {
            throw new \RuntimeException('Chỉ hỗ trợ LOCATION_PROVIDER=nominatim', 422);
        }

        $places = $this->nominatimSearch($query, min(max($limit, 1), 10));

        $out = [];
        foreach ($places as $place) {
            $out[] = $this->cache($place);
        }

        return $out;
    }

    /**
     * Chuyển một kết quả Nominatim sang cột của bảng locations.
     * Tách riêng để test không cần gọi mạng.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public function mapNominatimRow(array $item): array
    {
        $osmType = (string) ($item['osm_type'] ?? '');
        $osmId   = (string) ($item['osm_id'] ?? '');
        $display = (string) ($item['display_name'] ?? '');
        $name    = (string) ($item['name'] ?? '');
        if ($name === '' && $display !== '') {
            $name = trim(explode(',', $display)[0]);
        }

        return [
            'provider'          => 'osm',
            'provider_place_id' => ($osmType !== '' && $osmId !== '') ? $osmType . '/' . $osmId : '',
            'name'              => $name,
            'address'           => $display,
            'provider_class'    => (string) ($item['category'] ?? $item['class'] ?? ''),
            'provider_type'     => (string) ($item['type'] ?? ''),
            'lat'               => isset($item['lat']) ? (float) $item['lat'] : null,
            'lng'               => isset($item['lon']) ? (float) $item['lon'] : null,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function nominatimSearch(string $query, int $limit): array
    {
        $this->throttle();

        $response = service('curlrequest')->get(self::NOMINATIM_URL, [
            'query' => [
                'format'        => 'jsonv2',
                'q'             => $query,
                'limit'         => $limit,
                'accept-language' => 'vi',
            ],
            'headers' => [
                'User-Agent'     => $this->userAgent(),
                'Accept-Language'=> 'vi',
            ],
            'timeout' => 8,
        ]);

        $body = json_decode($response->getBody(), true);
        if (! is_array($body) || isset($body['error'])) {
            throw new \RuntimeException('Nominatim không trả kết quả hợp lệ', 502);
        }

        $rows = [];
        foreach ($body as $item) {
            if (! is_array($item)) {
                continue;
            }
            $row = $this->mapNominatimRow($item);
            if ($row['provider_place_id'] !== '') {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function userAgent(): string
    {
        $contact = trim((string) env('LOCATION_CONTACT_EMAIL', 'local-development'));

        return 'CungDi/1.0 (contact: ' . $contact . ')';
    }

    /** Giới hạn tối đa 1 request/giây theo chính sách Nominatim public. */
    private function throttle(): void
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . self::THROTTLE_FILE;
        $last = file_exists($file) ? (float) @file_get_contents($file) : 0.0;
        $wait = 1.1 - (microtime(true) - $last);
        if ($wait > 0) {
            usleep((int) ($wait * 1000000));
        }
        @file_put_contents($file, (string) microtime(true));
    }

    /** @param array<string,mixed> $place */
    private function cache(array $place): array
    {
        $existing = $this->db->table('locations')
            ->where('provider', $place['provider'])
            ->where('provider_place_id', $place['provider_place_id'])
            ->get()->getRowArray();
        if ($existing !== null) {
            if (($existing['provider_class'] ?? '') === '' || ($existing['provider_type'] ?? '') === '') {
                $this->db->table('locations')->where('id', $existing['id'])->update([
                    'provider_class' => ($existing['provider_class'] ?? '') ?: $place['provider_class'],
                    'provider_type' => ($existing['provider_type'] ?? '') ?: $place['provider_type'],
                ]);
                $existing['provider_class'] = ($existing['provider_class'] ?? '') ?: $place['provider_class'];
                $existing['provider_type'] = ($existing['provider_type'] ?? '') ?: $place['provider_type'];
            }

            return $existing;
        }

        $this->db->table('locations')->insert([
            'provider'          => $place['provider'],
            'provider_place_id' => $place['provider_place_id'],
            'provider_class'    => $place['provider_class'],
            'provider_type'     => $place['provider_type'],
            'name'              => $place['name'],
            'address'           => $place['address'],
            'lat'               => $place['lat'],
            'lng'               => $place['lng'],
            'coords_cached_at'  => date('Y-m-d H:i:s'),
            'created_at'        => date('Y-m-d H:i:s'),
        ]);
        $place['id'] = $this->db->insertID();

        return $place;
    }
}
