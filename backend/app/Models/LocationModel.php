<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** locations: dữ liệu vị trí từ nhà cung cấp bản đồ hoặc do người dùng cung cấp. */
class LocationModel extends Model
{
    protected $table            = 'locations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'provider', 'provider_place_id', 'provider_class', 'provider_type',
        'coords_cached_at', 'lat', 'lng', 'name', 'address', 'description',
        'rating_avg', 'rating_count', 'cover_review_id', 'initial_photo_url',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'provider'         => 'permit_empty|in_list[google,goong,osm,manual]',
        'provider_place_id'=> 'required|max_length[191]',
        'name'             => 'required|max_length[255]',
        'lat'              => 'permit_empty|numeric',
        'lng'              => 'permit_empty|numeric',
    ];
}
