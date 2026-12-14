<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** plans: giữ cả cột cũ (owner_user_id/destination_name) để service chưa chuyển vẫn chạy. */
class PlanModel extends Model
{
    protected $table            = 'plans';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'owner_user_id', 'owner_id', 'invite_code', 'title',
        'destination_source_kind', 'destination_source_key', 'destination_source_reference',
        'destination_name', 'destination', 'destination_city_id', 'description',
        'plan_tier', 'type', 'plan_photo_url', 'status', 'visibility',
        'estimated_total_cost', 'actual_total_cost', 'start_date', 'end_date', 'duration_days',
        'upgraded_at', 'copied_from_plan_id', 'credit_refunded_at',
        'ai_messages_used', 'is_official', 'create_idempotency_key',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'title'      => 'required|max_length[255]',
        // Giữ giá trị cũ + mới đến khi team chốt mapping (AUDIT §8).
        'type'       => 'permit_empty|in_list[resort,eco,adventure,entertainment,food_shopping,mice,culture,sport,nghi_duong,sinh_thai,kham_pha,mao_hiem,giai_tri]',
        'plan_tier'  => 'permit_empty|in_list[standard,premium]',
        'status'     => 'permit_empty|in_list[active,hidden_by_admin,deleted]',
        'visibility' => 'permit_empty|in_list[private,public]',
        'invite_code'=> 'permit_empty|max_length[16]',
    ];
}
