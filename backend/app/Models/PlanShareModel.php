<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** plan_shares: user_id NULL cho khách. */
class PlanShareModel extends Model
{
    protected $table            = 'plan_shares';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['plan_id', 'user_id', 'channel'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'plan_id' => 'required|is_natural_no_zero',
        'channel' => 'required|in_list[copy_link,facebook,zalo,other]',
    ];
}
