<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** mini_game_tags: tag_type equipment|setting; bảng không có updated_at. */
class MiniGameTagModel extends Model
{
    protected $table            = 'mini_game_tags';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = ['mini_game_id', 'tag_type', 'value', 'created_at'];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $validationRules = [
        'mini_game_id' => 'required|is_natural_no_zero',
        'tag_type'     => 'required|in_list[equipment,setting]',
        'value'        => 'required|max_length[16]',
    ];
}
