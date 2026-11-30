<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** ai_messages: KHÔNG lưu dữ liệu thành viên/bảng đóng tiền (SPEC §10). */
class AiMessageModel extends Model
{
    protected $table            = 'ai_messages';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'conversation_id', 'role', 'content', 'model', 'input_tokens', 'output_tokens', 'status',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'conversation_id' => 'required|is_natural_no_zero',
        'role'            => 'required|in_list[user,assistant,tool]',
        'content'         => 'required|max_length[500]', // tin nhắn ≤ ~500 ký tự (§10)
        'status'          => 'permit_empty|in_list[ok,error,blocked]',
    ];
}
