<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** verification_codes: OTP reset/verify (chỉ lưu hash, dùng 1 lần). */
class VerificationCodeModel extends Model
{
    protected $table            = 'verification_codes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'user_id', 'email', 'purpose', 'code_hash', 'expires_at', 'attempts', 'used_at',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = ''; // bảng không có updated_at

    protected $validationRules = [
        'email'     => 'required|valid_email|max_length[254]',
        'purpose'   => 'required|in_list[reset_password,verify_email]',
        'code_hash' => 'required|max_length[255]',
        'expires_at'=> 'required|valid_date',
        'attempts'  => 'permit_empty|integer',
    ];
}
