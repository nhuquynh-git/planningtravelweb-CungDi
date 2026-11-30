<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** ai_budget_daily: usage_date UNIQUE; vượt ngân sách -> disabled=1. */
class AiBudgetDailyModel extends Model
{
    protected $table            = 'ai_budget_daily';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['usage_date', 'total_tokens', 'estimated_cost', 'disabled'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'usage_date'     => 'required|valid_date',
        'total_tokens'   => 'permit_empty|integer',
        'estimated_cost' => 'permit_empty|integer', // số nguyên VND
    ];
}
