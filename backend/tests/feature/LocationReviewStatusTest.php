<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Config\Database;
use Tests\Support\DatabaseTestCase;

final class LocationReviewStatusTest extends DatabaseTestCase
{
    protected $namespace = ['CodeIgniter\Settings', 'CodeIgniter\Shield', 'App'];

    protected function setUp(): void
    {
        ob_start();
        try {
            $db = Database::connect('tests');
            if ($db->tableExists('location_reviews')) {
                $db->table('location_reviews')->whereIn('status', ['pending', 'rejected'])->delete();
            }
            if ($db->tableExists('locations')) {
                $db->table('locations')->where('provider', 'manual')->delete();
            }
            parent::setUp();
        } finally {
            ob_end_clean();
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->tableExists('location_reviews')) {
            $this->db->table('location_reviews')->whereIn('status', ['pending', 'rejected'])->delete();
        }
        if (isset($this->db) && $this->db->tableExists('locations')) {
            $this->db->table('locations')->like('provider_place_id', 'review:%', 'both')->delete();
        }
        parent::tearDown();
    }

    public function testPendingAndRejectedReviewStatusesAreAllowed(): void
    {
        $user = $this->createUser();
        $locationId = $this->createLocation();

        $inserted = $this->db->table('location_reviews')->insert([
            'user_id' => $user->id,
            'location_id' => $locationId,
            'rating' => 5,
            'comment' => 'Review có ảnh đang chờ duyệt',
            'pending_photo_key' => 'f46a86f471b9b6950047c9f5c687b064.jpg',
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->assertTrue($inserted);

        $this->db->table('location_reviews')
            ->where('user_id', $user->id)
            ->where('location_id', $locationId)
            ->update(['status' => 'rejected', 'updated_at' => date('Y-m-d H:i:s')]);

        $row = $this->db->table('location_reviews')
            ->where('user_id', $user->id)
            ->where('location_id', $locationId)
            ->get()->getRowArray();

        $this->assertSame('rejected', $row['status']);
    }

    private function createUser(): User
    {
        $user = new User([
            'username' => 'reviewer_' . bin2hex(random_bytes(4)),
            'email' => bin2hex(random_bytes(6)) . '@example.test',
            'password' => 'current-password-123',
            'active' => 1,
        ]);
        (new UserModel())->save($user);
        $row = $this->db->table('users')
            ->select('id')
            ->where('username', $user->username)
            ->get()->getRowArray();
        $this->assertNotNull($row);
        $user->id = (int) $row['id'];

        return $user;
    }

    private function createLocation(): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('locations')->insert([
            'provider' => 'manual',
            'provider_place_id' => 'review:' . bin2hex(random_bytes(8)),
            'name' => 'Địa điểm review',
            'address' => 'Địa chỉ review',
            'lat' => 10.7725,
            'lng' => 106.6980,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }
}
