<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDestinationRegionsAndVietnameseNames extends Migration
{
    public function up(): void
    {
        $columns = [];
        if (! $this->db->fieldExists('feature_type', 'cities')) {
            $columns['feature_type'] = [
                'type' => 'varchar',
                'constraint' => 16,
                'default' => 'city',
            ];
        }
        if (! $this->db->fieldExists('name_vi', 'cities')) {
            $columns['name_vi'] = [
                'type' => 'varchar',
                'constraint' => 200,
                'null' => true,
            ];
        }
        if ($columns !== []) {
            $this->forge->addColumn('cities', $columns);
        }
    }

    public function down(): void
    {
        if (! $this->db->tableExists('cities')) {
            return;
        }
        if ($this->db->fieldExists('feature_type', 'cities')) {
            $nonCityDestinations = (int) $this->db->table('cities')
                ->where('feature_type !=', 'city')
                ->countAllResults();
            if ($nonCityDestinations > 0) {
                throw new \RuntimeException('Không thể rollback khi danh mục còn vùng hành chính.');
            }
        }
        if ($this->db->fieldExists('name_vi', 'cities')) {
            $translatedCities = (int) $this->db->table('cities')
                ->where('name_vi IS NOT NULL', null, false)
                ->countAllResults();
            if ($translatedCities > 0) {
                throw new \RuntimeException('Không thể rollback khi danh mục còn bí danh tiếng Việt.');
            }
        }
        foreach (['name_vi', 'feature_type'] as $column) {
            if ($this->db->fieldExists($column, 'cities')) {
                $this->forge->dropColumn('cities', $column);
            }
        }
    }
}
