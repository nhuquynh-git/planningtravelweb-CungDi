<?php

declare(strict_types=1);

namespace App\Libraries\Payment;

/**
 * Cổng thanh toán (SPEC §2.21). Driver hiện có: BankQrGateway (chuyển khoản).
 * MoMo/ZaloPay thêm driver sau, không đổi nghiệp vụ cộng lượt trong CreditService.
 */
interface PaymentGatewayInterface
{
    /** Giá trị khớp `credit_orders.payment_method` (bank|momo|zalopay). */
    public function method(): string;

    public function isEnabled(): bool;

    /** Webhook có đủ cấu hình bí mật để xác thực chữ ký hay không. */
    public function webhookConfigured(): bool;

    /**
     * Hướng dẫn thanh toán hiển thị cho khách.
     *
     * @param array<string,mixed> $order Bản ghi credit_orders
     *
     * @return array<string,mixed>
     */
    public function instruction(array $order): array;

    /** Kiểm tra chữ ký HMAC và timestamp trên raw body. */
    public function verifySignature(string $rawBody, string $signature, string $timestamp): bool;

    /**
     * Chuẩn hoá payload webhook thành sự kiện chung.
     *
     * @return array{gateway_transaction_id:string,content:string,amount:int,occurred_at:?string,raw:array<string,mixed>}
     */
    public function parseCallback(string $rawBody): array;
}
