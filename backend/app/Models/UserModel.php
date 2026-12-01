<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** users: bảng Shield + cột tương thích SPEC (không thay thế UserModel của Shield). */
class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'username', 'email', 'password_hash', 'name', 'avatar_url',
        'premium_credits', 'role', 'status', 'status_message', 'active', 'last_active',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'email'           => 'permit_empty|valid_email|max_length[254]',
        'role'            => 'permit_empty|in_list[user,admin]',
        'premium_credits' => 'permit_empty|integer',
    ];
}
