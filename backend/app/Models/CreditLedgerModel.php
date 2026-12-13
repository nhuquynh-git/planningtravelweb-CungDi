<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** credit_ledger: sổ cái lượt; refund_plan_key là cột sinh (không đưa vào allowedFields). */
class CreditLedgerModel extends Model
{
    protected $table            = 'credit_ledger';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'user_id', 'order_id', 'plan_id', 'type', 'delta', 'balance_after',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'user_id'       => 'required|is_natural_no_zero',
        'type'          => 'required|in_list[purchase,consume_create,consume_upgrade,refund,adjust]',
        'delta'         => 'required|integer',
        'balance_after' => 'required|is_natural',
    ];
}
