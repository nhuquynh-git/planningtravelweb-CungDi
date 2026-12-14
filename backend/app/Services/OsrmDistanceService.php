<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Tính quãng đường và thời gian di chuyển theo đường bộ qua OSRM (OpenStreetMap).
 * Không dùng Google Maps API.
 */
class OsrmDistanceService
{
    private const DEFAULT_BASE_URL = 'https://router.project-osrm.org';
    private const DEFAULT_TIMEOUT  = 6;

    /** @var callable|null */
    private $httpGet;

    /**
     * @param callable|null $httpGet Hàm giả lập HTTP GET cho unit test:
     *                               fn(string $url, array $options): array{status:int, body:string}
     */
    public function __construct(?callable $httpGet = null)
    {
        $this->httpGet = $httpGet;
    }

    /**
     * Tính quãng đường (mét) và thời gian (phút) của chặng từ địa điểm liền trước ($from)
     * tới địa điểm hiện tại ($to). Phương tiện lấy theo travel_mode của điểm đích.
     *
     * @param array<string,mixed> $from
     * @param array<string,mixed> $to
     * @return array{distance_m:int,duration_min:int}
     */
    public function calculate(array $from, array $to): array
    {
        if (! isset($from['lat'], $from['lng'], $to['lat'], $to['lng'])
            || ! is_numeric($from['lat']) || ! is_numeric($from['lng'])
            || ! is_numeric($to['lat']) || ! is_numeric($to['lng'])) {
            throw new \RuntimeException('Thiếu tọa độ địa điểm để tính quãng đường', 422);
        }

        $fromLat = (float) $from['lat'];
        $fromLng = (float) $from['lng'];
        $toLat   = (float) $to['lat'];
        $toLng   = (float) $to['lng'];
        $mode    = $this->normalizeTravelMode((string) ($to['travel_mode'] ?? 'motorbike'));

        if (abs($fromLat - $toLat) < 1e-6 && abs($fromLng - $toLng) < 1e-6) {
            return ['distance_m' => 0, 'duration_min' => 0];
        }

        // Trong môi trường PHPUnit không có mock HTTP và không bật mạng thật, dùng ước lượng offline ổn định.
        if ($this->httpGet === null
            && defined('ENVIRONMENT') && ENVIRONMENT === 'testing'
            && ! filter_var(env('OSRM_USE_NETWORK_IN_TEST', false), FILTER_VALIDATE_BOOLEAN)) {
            return $this->offlineEstimate($fromLat, $fromLng, $toLat, $toLng, $mode);
        }

        $url  = $this->buildUrl($fromLat, $fromLng, $toLat, $toLng, $mode);
        $resp = $this->request($url);

        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            throw new \RuntimeException('OSRM phản hồi mã lỗi HTTP ' . $resp['status'], 502);
        }

        $decoded = json_decode($resp['body'], true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('OSRM trả về dữ liệu JSON không hợp lệ', 502);
        }

        return $this->parseResponse($decoded, $mode);
    }

    /**
     * Tạo URL gọi OSRM Route API (lưu ý thứ tự tọa độ của OSRM là longitude,latitude).
     */
    public function buildUrl(float $fromLat, float $fromLng, float $toLat, float $toLng, string $travelMode): string
    {
        $baseUrl = rtrim((string) env('OSRM_BASE_URL', self::DEFAULT_BASE_URL), '/');
        if ($baseUrl === '') {
            $baseUrl = self::DEFAULT_BASE_URL;
        }

        $profile = $this->resolveProfile($travelMode);
        $coords  = sprintf('%.6f,%.6f;%.6f,%.6f', $fromLng, $fromLat, $toLng, $toLat);

        return $baseUrl . '/route/v1/' . $profile . '/' . $coords . '?overview=false&alternatives=false&steps=false';
    }

    /**
     * Phân tích JSON trả về từ OSRM Route API.
     *
     * @param array<string,mixed> $body
     * @return array{distance_m:int,duration_min:int}
     */
    public function parseResponse(array $body, string $travelMode): array
    {
        if (($body['code'] ?? '') !== 'Ok' || empty($body['routes'][0]) || ! is_array($body['routes'][0])) {
            $message = isset($body['message']) ? (string) $body['message'] : 'không tìm thấy tuyến đường';
            throw new \RuntimeException('OSRM không tính được quãng đường: ' . $message, 502);
        }

        $route = $body['routes'][0];
        if (! isset($route['distance'], $route['duration'])
            || ! is_numeric($route['distance']) || ! is_numeric($route['duration'])) {
            throw new \RuntimeException('Dữ liệu quãng đường từ OSRM không đầy đủ', 502);
        }

        $distanceM   = max(0, (int) round((float) $route['distance']));
        $durationSec = max(0.0, (float) $route['duration']);

        // OSRM public dùng chung profile driving cho xe máy và ô tô; điều chỉnh nhẹ thời gian cho xe máy.
        if ($this->normalizeTravelMode($travelMode) === 'motorbike') {
            $durationSec *= 1.1;
        }

        $durationMin = $distanceM === 0 ? 0 : max(1, (int) round($durationSec / 60.0));

        return [
            'distance_m'   => $distanceM,
            'duration_min' => $durationMin,
        ];
    }

    private function resolveProfile(string $travelMode): string
    {
        return match ($this->normalizeTravelMode($travelMode)) {
            'walking' => 'foot',
            'car', 'motorbike' => 'driving',
            default => 'driving',
        };
    }

    private function normalizeTravelMode(string $travelMode): string
    {
        return in_array($travelMode, ['motorbike', 'car', 'walking'], true) ? $travelMode : 'motorbike';
    }

    /** @return array{status:int,body:string} */
    private function request(string $url): array
    {
        $timeout = (int) env('OSRM_TIMEOUT', self::DEFAULT_TIMEOUT);
        if ($timeout < 1) {
            $timeout = self::DEFAULT_TIMEOUT;
        }

        $contact = trim((string) env('LOCATION_CONTACT_EMAIL', 'local-development'));
        $options = [
            'headers'     => ['User-Agent' => 'CungDi/1.0 (contact: ' . $contact . ')'],
            'timeout'     => $timeout,
            'http_errors' => false,
        ];

        if ($this->httpGet !== null) {
            $result = ($this->httpGet)($url, $options);
            if (! is_array($result) || ! isset($result['status'], $result['body'])) {
                throw new \RuntimeException('Phản hồi HTTP giả lập OSRM không hợp lệ', 502);
            }

            return [
                'status' => (int) $result['status'],
                'body'   => (string) $result['body'],
            ];
        }

        try {
            $response = service('curlrequest')->get($url, $options);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Không thể kết nối tới dịch vụ OSRM: ' . $e->getMessage(), 502, $e);
        }

        return [
            'status' => $response->getStatusCode(),
            'body'   => (string) $response->getBody(),
        ];
    }

    /**
     * Ước lượng nội bộ chỉ dùng trong môi trường PHPUnit khi không gọi mạng thật.
     *
     * @return array{distance_m:int,duration_min:int}
     */
    private function offlineEstimate(float $fromLat, float $fromLng, float $toLat, float $toLng, string $mode): array
    {
        $lat1 = deg2rad($fromLat);
        $lng1 = deg2rad($fromLng);
        $lat2 = deg2rad($toLat);
        $lng2 = deg2rad($toLng);

        $dLat = $lat2 - $lat1;
        $dLng = $lng2 - $lng1;
        $a    = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * (sin($dLng / 2) ** 2);
        $c    = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        $distanceM = (int) round(6371000.0 * $c * 1.25);
        $metersPerMinute = match ($mode) {
            'car'     => 600.0,
            'walking' => 80.0,
            default   => 500.0,
        };
        $durationMin = $distanceM === 0 ? 0 : max(1, (int) round($distanceM / $metersPerMinute));

        return [
            'distance_m'   => $distanceM,
            'duration_min' => $durationMin,
        ];
    }
}
