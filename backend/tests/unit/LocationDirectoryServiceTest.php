<?php

declare(strict_types=1);

use App\Services\LocationDirectoryService;
use CodeIgniter\Test\CIUnitTestCase;

final class LocationDirectoryServiceTest extends CIUnitTestCase
{
    public function testManualSubmissionRejectsLatitudeOutsideWgs84Range(): void
    {
        try {
            (new LocationDirectoryService())->submit(
                null,
                1,
                'Hidden place',
                '',
                null,
                false,
                ['lat' => '90.0001', 'lng' => '0', 'address' => '']
            );
            $this->fail('Expected invalid coordinates to be rejected');
        } catch (RuntimeException $exception) {
            $this->assertSame(422, $exception->getCode());
        }
    }

    public function testManualSubmissionRejectsLongitudeOutsideWgs84Range(): void
    {
        try {
            (new LocationDirectoryService())->submit(
                null,
                1,
                'Hidden place',
                '',
                null,
                false,
                ['lat' => '0', 'lng' => '-180.0001', 'address' => '']
            );
            $this->fail('Expected invalid coordinates to be rejected');
        } catch (RuntimeException $exception) {
            $this->assertSame(422, $exception->getCode());
        }
    }
}
