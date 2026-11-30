<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** ai_proposals: đề xuất pending; chỉ TN bấm Áp dụng mới ghi vào plan. */
class AiProposalModel extends Model
{
    protected $table            = 'ai_proposals';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['message_id', 'plan_id', 'payload', 'status', 'applied_at'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'message_id' => 'required|is_natural_no_zero',
        'plan_id'    => 'required|is_natural_no_zero',
        'status'     => 'permit_empty|in_list[pending,applied,dismissed]',
    ];
}
