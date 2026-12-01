<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * auth_identities: vẫn do Shield quản lý.
 * provider/provider_user_id là cột sinh -> KHÔNG đưa vào allowedFields.
 */
class AuthIdentityModel extends Model
{
    protected $table            = 'auth_identities';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'user_id', 'type', 'name', 'secret', 'secret2', 'expires', 'extra', 'force_reset', 'last_used_at',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'user_id' => 'required|is_natural_no_zero',
        'type'    => 'required|max_length[255]',
        'secret'  => 'required|max_length[255]',
    ];
}
