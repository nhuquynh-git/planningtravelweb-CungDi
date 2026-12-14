<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** location_items: giữ cột km/phút cũ để code cũ chạy; dùng *_m/_min theo SPEC. */
class LocationItemModel extends Model
{
    protected $table            = 'location_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'route_id', 'location_id', 'category', 'order_index', 'is_anchor',
        'estimated_cost', 'actual_cost', 'scheduled_time', 'note', 'travel_mode',
        'distance_from_anchor', 'duration_from_anchor_minutes',
        'distance_from_anchor_m', 'duration_from_anchor_min', 'city_geoname_id',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'route_id'    => 'required|is_natural_no_zero',
        'location_id' => 'required|is_natural_no_zero',
        'travel_mode' => 'permit_empty|in_list[motorbike,car,walking]',
        'estimated_cost' => 'permit_empty|integer',
        'actual_cost'    => 'permit_empty|integer',
    ];
}
