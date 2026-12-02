<?php

declare(strict_types=1);

use App\Services\LocationService;
use CodeIgniter\Test\CIUnitTestCase;

/** Kiểm tra ánh xạ kết quả Nominatim sang cột locations (không gọi mạng). */
final class LocationServiceTest extends CIUnitTestCase
{
    public function testMapNominatimRow(): void
    {
        $row = (new LocationService())->mapNominatimRow([
            'osm_type'     => 'node',
            'osm_id'       => '123',
            'category'     => 'amenity',
            'type'         => 'cafe',
            'name'         => 'Cà phê Bụi',
            'display_name' => 'Cà phê Bụi, Phú Quốc, Kiên Giang',
            'lat'          => '10.2241',
            'lon'          => '103.9094',
        ]);

        $this->assertSame('osm', $row['provider']);
        $this->assertSame('node/123', $row['provider_place_id']);
        $this->assertSame('Cà phê Bụi', $row['name']);
        $this->assertSame('Cà phê Bụi, Phú Quốc, Kiên Giang', $row['address']);
        $this->assertSame('amenity', $row['provider_class']);
        $this->assertSame('cafe', $row['provider_type']);
        $this->assertSame(10.2241, $row['lat']);
        $this->assertSame(103.9094, $row['lng']);
    }

    public function testSearchRejectsOverlongQueryBeforeCallingNominatim(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(422);

        (new LocationService())->search(str_repeat('a', 201));
    }
}
