<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\OsrmDistanceService;
use CodeIgniter\Test\CIUnitTestCase;

/** Kiểm thử OsrmDistanceService (không gọi mạng thật). */
final class OsrmDistanceServiceTest extends CIUnitTestCase
{
    public function testBuildUrlUsesLongitudeBeforeLatitudeAndCorrectProfile(): void
    {
        $service = new OsrmDistanceService();

        $carUrl = $service->buildUrl(11.940419, 108.458313, 11.976542, 108.448905, 'car');
        $this->assertStringContainsString('/route/v1/driving/108.458313,11.940419;108.448905,11.976542', $carUrl);

        $walkUrl = $service->buildUrl(11.940419, 108.458313, 11.976542, 108.448905, 'walking');
        $this->assertStringContainsString('/route/v1/foot/108.458313,11.940419;108.448905,11.976542', $walkUrl);
    }

    public function testCalculateParsesOsrmResponseAndAdjustsMotorbikeDuration(): void
    {
        $capturedUrl = '';
        $mockHttp = static function (string $url) use (&$capturedUrl): array {
            $capturedUrl = $url;

            return [
                'status' => 200,
                'body'   => json_encode([
                    'code'   => 'Ok',
                    'routes' => [
                        ['distance' => 4320.6, 'duration' => 600.0],
                    ],
                ], JSON_THROW_ON_ERROR),
            ];
        };

        $service = new OsrmDistanceService($mockHttp);
        $anchor  = ['lat' => 11.940419, 'lng' => 108.458313];

        $car = $service->calculate($anchor, ['lat' => 11.976542, 'lng' => 108.448905, 'travel_mode' => 'car']);
        $this->assertSame(4321, $car['distance_m']);
        $this->assertSame(10, $car['duration_min']);
        $this->assertStringContainsString('/route/v1/driving/', $capturedUrl);

        $motorbike = $service->calculate($anchor, ['lat' => 11.976542, 'lng' => 108.448905, 'travel_mode' => 'motorbike']);
        $this->assertSame(4321, $motorbike['distance_m']);
        $this->assertSame(11, $motorbike['duration_min']);
    }

    public function testCalculateReturnsZeroForIdenticalCoordinatesWithoutCallingHttp(): void
    {
        $called = false;
        $service = new OsrmDistanceService(static function () use (&$called): array {
            $called = true;

            return ['status' => 500, 'body' => ''];
        });

        $result = $service->calculate(
            ['lat' => 11.940419, 'lng' => 108.458313],
            ['lat' => 11.940419, 'lng' => 108.458313, 'travel_mode' => 'motorbike']
        );

        $this->assertFalse($called);
        $this->assertSame(['distance_m' => 0, 'duration_min' => 0], $result);
    }

    public function testCalculateThrowsOnMissingCoordinatesOrOsrmError(): void
    {
        $service = new OsrmDistanceService(static fn (): array => [
            'status' => 503,
            'body'   => 'Service Unavailable',
        ]);

        try {
            $service->calculate(['lat' => null, 'lng' => 108.4], ['lat' => 11.9, 'lng' => 108.4]);
            $this->fail('Phải báo lỗi khi thiếu tọa độ');
        } catch (\RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        try {
            $service->calculate(
                ['lat' => 11.94, 'lng' => 108.45],
                ['lat' => 11.98, 'lng' => 108.44, 'travel_mode' => 'car']
            );
            $this->fail('Phải báo lỗi khi OSRM trả HTTP 503');
        } catch (\RuntimeException $e) {
            $this->assertSame(502, $e->getCode());
        }
    }
}
