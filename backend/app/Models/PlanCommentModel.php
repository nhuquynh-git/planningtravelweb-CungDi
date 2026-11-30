<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** plan_comments: reply phải cùng plan (FK ghép parent_comment_id + plan_id). */
class PlanCommentModel extends Model
{
    protected $table            = 'plan_comments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['plan_id', 'user_id', 'parent_comment_id', 'content', 'status'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'plan_id' => 'required|is_natural_no_zero',
        'user_id' => 'required|is_natural_no_zero',
        'content' => 'required',
        'status'  => 'permit_empty|in_list[visible,hidden,deleted]',
    ];
}
