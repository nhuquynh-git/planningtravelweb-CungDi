<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** ai_drafts: lưu nháp không tốn lượt Premium; saved_plan_id NULL khi chưa lưu. */
class AiDraftModel extends Model
{
    protected $table            = 'ai_drafts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['user_id', 'conversation_id', 'payload', 'status', 'saved_plan_id'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'user_id'        => 'required|is_natural_no_zero',
        'conversation_id'=> 'required|is_natural_no_zero',
        'status'         => 'permit_empty|in_list[draft,saved,discarded]',
    ];
}
