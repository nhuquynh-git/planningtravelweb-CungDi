<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** credit_orders: đơn mua lượt; transaction_ref là idempotency key. */
class CreditOrderModel extends Model
{
    protected $table            = 'credit_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'user_id', 'package', 'credits', 'amount_paid', 'payment_method',
        'transaction_ref', 'status', 'paid_at', 'gateway_payload', 'expires_at',
        'received_amount', 'confirmed_by', 'confirmed_at', 'admin_note', 'updated_at',
        'review_status', 'review_requested_at', 'review_resolved_at', 'reviewed_by',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'user_id'        => 'required|is_natural_no_zero',
        'package'        => 'required|in_list[credits_1,credits_10,credits_20]',
        'credits'        => 'required|is_natural_no_zero',
        'amount_paid'    => 'required|is_natural',
        'payment_method' => 'required|in_list[momo,bank,zalopay]',
        'transaction_ref'=> 'required|max_length[100]',
        'status'         => 'permit_empty|in_list[pending,success,failed,refunded]',
    ];
}
