<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** plan_members: giữ status inactive tạm thời theo quyết định P2. */
class PlanMemberModel extends Model
{
    protected $table            = 'plan_members';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'plan_id', 'user_id', 'added_by_user_id', 'role', 'status',
        'joined_at', 'requested_at', 'left_at', 'created_at',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'plan_id' => 'required|is_natural_no_zero',
        'user_id' => 'required|is_natural_no_zero',
        'role'    => 'permit_empty|in_list[truong_nhom,thanh_vien]',
        'status'  => 'permit_empty|in_list[pending,active,left,removed,rejected,cancelled,inactive]',
    ];
}
