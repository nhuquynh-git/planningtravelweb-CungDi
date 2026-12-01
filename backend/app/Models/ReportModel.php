<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** reports: reported_review_id là cột thường ở P3; FK sẽ thêm ở P3. */
class ReportModel extends Model
{
    protected $table            = 'reports';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'reporter_id', 'reported_plan_id', 'reported_comment_id', 'reported_review_id',
        'reason', 'description', 'status', 'handled_by', 'resolution_note', 'handled_at',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // reported_target_count/pending_*_key là cột sinh -> không đưa vào allowedFields.
    protected $validationRules = [
        'reporter_id' => 'required|is_natural_no_zero',
        'reason'      => 'required|in_list[spam,offensive,inappropriate_photo,other]',
        'status'      => 'permit_empty|in_list[pending,resolved,dismissed]',
    ];
}
