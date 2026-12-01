<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** expense_shares: giữ payment_status/covered_by_plan_member_id cũ để đối chiếu. */
class ExpenseShareModel extends Model
{
    protected $table            = 'expense_shares';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'plan_id', 'plan_member_id', 'location_item_id', 'amount_owed', 'amount_paid',
        'status', 'paid_at', 'covered_by_share_id', 'is_paid',
        'payment_status', 'covered_by_plan_member_id',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // Giữ giá trị legacy trong validation đến khi team chốt map (AUDIT §8).
    protected $validationRules = [
        'plan_member_id'  => 'required|is_natural_no_zero',
        'location_item_id'=> 'required|is_natural_no_zero',
        'status'          => 'permit_empty|in_list[unpaid,paid,covers_other,covered,advanced,short,waived,partial,pays_for_all,free]',
        'amount_owed'     => 'permit_empty|integer',
        'amount_paid'     => 'permit_empty|integer',
    ];
}
