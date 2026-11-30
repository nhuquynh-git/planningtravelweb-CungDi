<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** plan_saves: UNIQUE(user_id, plan_id). */
class PlanSaveModel extends Model
{
    protected $table            = 'plan_saves';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['user_id', 'plan_id'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'user_id' => 'required|is_natural_no_zero',
        'plan_id' => 'required|is_natural_no_zero',
    ];
}
