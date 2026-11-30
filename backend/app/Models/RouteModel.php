<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** routes: 1 route = 1 ngày; anchor_item_id FK thêm ở P3. */
class RouteModel extends Model
{
    protected $table            = 'routes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'plan_id', 'name', 'order_index', 'day_number', 'anchor_item_id',
        'total_distance', 'total_duration_minutes',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'plan_id' => 'required|is_natural_no_zero',
        'name'    => 'required|max_length[255]',
    ];
}
