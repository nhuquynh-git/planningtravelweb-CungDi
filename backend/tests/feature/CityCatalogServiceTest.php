<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CityCatalogService;
use Tests\Support\DatabaseTestCase;

final class CityCatalogServiceTest extends DatabaseTestCase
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
    }

    public function testSearchMatchesVietnameseInputAgainstAsciiCityName(): void
    {
        $this->db->table('cities')->insert([
            'geoname_id' => 999990101,
            'name' => 'Ðà Lạt',
            'ascii_name' => 'Da Lat',
            'country_code' => 'VN',
            'latitude' => 11.9404,
            'longitude' => 108.4583,
            'population' => 1000,
        ]);

        $service = new CityCatalogService($this->db);
        $this->assertCount(
            1,
            $this->db->table('cities')->where('ascii_name', 'Da Lat')->get()->getResultArray()
        );
        $this->assertCount(1, $service->search('Da Lat'));
        $cities = $service->search('Đà Lạt');

        $this->assertCount(1, $cities);
        $this->assertSame(999990101, (int) $cities[0]['id']);
    }

    public function testSearchMatchesVietnameseCityAliasWithAndWithoutDiacritics(): void
    {
        $this->db->table('cities')->insert([
            'geoname_id' => 999990102,
            'name' => 'Beijing',
            'name_vi' => 'Bắc Kinh',
            'ascii_name' => 'Beijing',
            'alternate_names' => 'Peking,Pei-ching',
            'country_code' => 'CN',
            'feature_type' => 'city',
            'latitude' => 39.9075,
            'longitude' => 116.3972,
            'population' => 1000,
        ]);

        $service = new CityCatalogService($this->db);
        foreach (['Bắc Kinh', 'Bac Kinh', 'Beijing', 'Pei-ching'] as $query) {
            $cities = $service->search($query);
            $this->assertCount(1, $cities, $query);
            $this->assertSame('Bắc Kinh', $cities[0]['name_vi']);
        }
    }

    public function testSearchIncludesAdministrativeRegionsButNearestOnlyReturnsCities(): void
    {
        $this->db->table('cities')->insertBatch([
            [
                'geoname_id' => 999990103,
                'name' => 'Hokkaido',
                'name_vi' => null,
                'ascii_name' => 'Hokkaido',
                'country_code' => 'JP',
                'feature_type' => 'region',
                'latitude' => 43.0644,
                'longitude' => 141.3467,
                'population' => 5111691,
                'alternate_names' => null,
                'capital_geoname_id' => 999990104,
            ],
            [
                'geoname_id' => 999990104,
                'name' => 'Sapporo',
                'name_vi' => null,
                'ascii_name' => 'Sapporo',
                'country_code' => 'JP',
                'feature_type' => 'city',
                'latitude' => 43.0645,
                'longitude' => 141.3468,
                'population' => 1000,
                'alternate_names' => null,
                'capital_geoname_id' => null,
            ],
        ]);

        $service = new CityCatalogService($this->db);
        $regions = $service->search('Hokkaido');

        $this->assertEqualsCanonicalizing(
            [999990103, 999990104],
            array_map(static fn ($row) => (int) $row['id'], $regions)
        );
        $region = array_values(array_filter($regions, static fn ($row) => $row['feature_type'] === 'region'))[0];
        $this->assertSame(999990103, (int) $region['id']);
        $this->assertSame(999990104, (int) $service->nearest(43.0644, 141.3467)['id']);
    }

    public function testSearchMatchesFormerProvinceAliasAndReturnsItsCapital(): void
    {
        $this->db->table('cities')->insertBatch([
            [
                'geoname_id' => 999990105,
                'name' => 'Dong Thap',
                'name_vi' => 'Đồng Tháp',
                'ascii_name' => 'Dong Thap',
                'alternate_names' => 'Tiền Giang,Tien Giang',
                'country_code' => 'VN',
                'feature_type' => 'region',
                'latitude' => null,
                'longitude' => null,
                'population' => 0,
                'capital_geoname_id' => 999990106,
            ],
            [
                'geoname_id' => 999990106,
                'name' => 'My Tho',
                'name_vi' => 'Mỹ Tho',
                'ascii_name' => 'My Tho',
                'alternate_names' => null,
                'country_code' => 'VN',
                'feature_type' => 'city',
                'latitude' => 10.36,
                'longitude' => 106.36,
                'population' => 1000,
                'capital_geoname_id' => null,
            ],
        ]);

        $results = (new CityCatalogService($this->db))->search('Tien Giang');
        $this->assertEqualsCanonicalizing(
            [999990105, 999990106],
            array_map(static fn ($row) => (int) $row['id'], $results)
        );
    }
}
