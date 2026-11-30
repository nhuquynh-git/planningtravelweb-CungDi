<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** ai_conversations: kind draft_plan|plan_assistant; plan_id NULL khi tạo nháp. */
class AiConversationModel extends Model
{
    protected $table            = 'ai_conversations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['user_id', 'plan_id', 'kind'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'user_id' => 'required|is_natural_no_zero',
        'kind'    => 'required|in_list[draft_plan,plan_assistant]',
    ];
}
