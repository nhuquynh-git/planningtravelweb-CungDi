<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** notifications: ENUM 14 type SPEC + premium_expiring (legacy, giữ tạm). */
class NotificationModel extends Model
{
    protected $table            = 'notifications';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'recipient_id', 'actor_id', 'type', 'plan_id', 'comment_id',
        'data', 'group_key', 'count', 'is_read',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'recipient_id' => 'required|is_natural_no_zero',
        'type'         => 'required|max_length[32]',
        'count'        => 'permit_empty|integer',
    ];
}
