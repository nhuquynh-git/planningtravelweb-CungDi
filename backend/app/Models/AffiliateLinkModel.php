<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** affiliate_links: target_count là cột sinh -> không đưa vào allowedFields. */
class AffiliateLinkModel extends Model
{
    protected $table            = 'affiliate_links';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'location_id', 'mini_game_id', 'provider', 'link_type', 'title',
        'image_url', 'price', 'url', 'active',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'link_type' => 'required|in_list[hotel,ticket,transport,product]',
        'title'     => 'required|max_length[255]',
        'url'       => 'required|max_length[1000]',
        'price'     => 'permit_empty|integer',
    ];
}
