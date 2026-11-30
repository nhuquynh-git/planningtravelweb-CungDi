<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** ai_usage_daily: plan_key là cột sinh -> KHÔNG đưa vào allowedFields. */
class AiUsageDailyModel extends Model
{
    protected $table            = 'ai_usage_daily';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['user_id', 'plan_id', 'usage_date', 'kind', 'count'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'user_id'   => 'required|is_natural_no_zero',
        'usage_date'=> 'required|valid_date',
        'kind'      => 'required|in_list[draft,assistant]',
        'count'     => 'permit_empty|integer',
    ];
}
