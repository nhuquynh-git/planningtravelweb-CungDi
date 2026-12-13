<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** credit_payment_logs: nhật ký đối soát thanh toán (webhook, xác nhận tay, hủy, hết hạn…). */
class CreditPaymentLogModel extends Model
{
    protected $table            = 'credit_payment_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'order_id', 'provider', 'event', 'status', 'transaction_ref',
        'payment_code', 'amount', 'message', 'context', 'ip',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $validationRules = [
        'event'  => 'required|max_length[40]',
        'status' => 'required|max_length[40]',
    ];
}
