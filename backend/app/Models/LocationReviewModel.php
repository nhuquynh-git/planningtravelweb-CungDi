<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** location_reviews: 1 user / 1 location, rating 1..5, tối đa 1 ảnh. */
class LocationReviewModel extends Model
{
    protected $table            = 'location_reviews';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'user_id', 'location_id', 'rating', 'comment', 'photo_url', 'status',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'user_id'    => 'required|is_natural_no_zero',
        'location_id'=> 'required|is_natural_no_zero',
        'rating'     => 'required|integer|less_than_equal_to[5]|greater_than_equal_to[1]',
    ];
}
