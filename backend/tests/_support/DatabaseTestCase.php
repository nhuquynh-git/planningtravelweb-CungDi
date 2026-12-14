<?php

namespace Tests\Support;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;

/**
 * Base case for MySQL integration tests.
 *
 * Uses the `tests` connection group only. Refuses to run against the
 * development database name or any database that does not include "test".
 */
abstract class DatabaseTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $refresh   = true;
    protected $DBGroup   = 'tests';

    protected function setUp(): void
    {
        $this->assertIsolatedTestDatabase();
        $this->clearCityMigrationData();
        parent::setUp();
    }

    /**
     * Dọn sạch thông báo trước khi `refresh` chạy lại ở test kế tiếp.
     *
     * Migration `AddNotificationActionTypes::down()` cố tình từ chối gỡ enum khi
     * còn dữ liệu dùng type mới, còn `CreateGroup2CommunitySchema::down()` áp lại
     * CHECK cũ nên mọi dòng còn sót (plan_hidden, plan_upgraded, plan_deleted…)
     * đều làm refresh gãy. Thông báo chỉ là dữ liệu phụ trong test nên dọn hết.
     */
    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->tableExists('notifications')) {
            $this->db->table('notifications')->emptyTable();
        }

        parent::tearDown();
    }

    protected function assertIsolatedTestDatabase(): void
    {
        DatabaseIsolation::assertSafe(config(Database::class));
    }

    private function clearCityMigrationData(): void
    {
        $db = Database::connect('tests');
        if ($db->tableExists('location_items') && $db->fieldExists('city_geoname_id', 'location_items')) {
            $db->table('location_items')
                ->where('city_geoname_id IS NOT NULL', null, false)
                ->update(['city_geoname_id' => null]);
        }
        if ($db->tableExists('plans') && $db->fieldExists('destination_city_id', 'plans')) {
            $db->table('plans')
                ->where('destination_city_id IS NOT NULL', null, false)
                ->update(['destination_city_id' => null]);
        }
        if ($db->tableExists('cities')) {
            $db->table('cities')->emptyTable();
        }
    }
}
