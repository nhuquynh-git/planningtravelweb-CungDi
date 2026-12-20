<?php

declare(strict_types=1);

namespace App\Libraries\Payment;

use Config\Payment;

/**
 * Chuyển khoản ngân hàng qua VietQR (ảnh TKNH.jpg: Vietcombank – VU THI NHU QUYNH).
 *
 * - Tạo hướng dẫn: số tiền + nội dung chuyển khoản = mã đơn (bắt buộc giữ nguyên).
 * - Xác nhận: webhook biến động số dư có HMAC-SHA256; không tin ảnh chụp màn hình.
 * - Dịch vụ webhook có thể gửi tên trường khác nhau, nên parseCallback chấp nhận
 *   nhiều khoá phổ biến và gộp cả object `data` lồng nhau.
 */
class BankQrGateway implements PaymentGatewayInterface
{
    private Payment $config;

    public function __construct(?Payment $config = null)
    {
        $this->config = $config ?? config('Payment');
    }

    public function method(): string
    {
        return 'bank';
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled('bank');
    }

    public function webhookConfigured(): bool
    {
        return trim($this->config->webhookSecret) !== '';
    }

    public function instruction(array $order): array
    {
        $amount  = (int) ($order['amount_paid'] ?? 0);
        $content = (string) ($order['transaction_ref'] ?? '');

        $baseUrl = str_replace(
            ['{bank}', '{account}'],
            [$this->config->bankCode, $this->config->bankAccountNumber],
            $this->config->qrTemplate
        );

        $query = http_build_query([
            'amount'      => $amount,
            'addInfo'     => $content,
            'accountName' => $this->config->bankAccountName,
        ], '', '&', PHP_QUERY_RFC3986);

        return [
            'method'         => 'bank',
            'bank_code'      => $this->config->bankCode,
            'bank_name'      => $this->config->bankName,
            'account_number' => $this->config->bankAccountNumber,
            'account_name'   => $this->config->bankAccountName,
            'amount'         => $amount,
            'content'        => $content,
            'qr_url'         => $baseUrl . '?' . $query,
            'expires_at'     => $order['expires_at'] ?? null,
            'guidance'       => 'Quét VietQR hoặc chuyển đúng số tiền, giữ nguyên nội dung chuyển khoản. Hệ thống tự xác nhận khi nhận được tiền.',
        ];
    }

    public function verifySignature(string $rawBody, string $signature, string $timestamp): bool
    {
        $secret = trim($this->config->webhookSecret);
        if ($secret === '' || ! ctype_digit($timestamp) || strlen($timestamp) > 12) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        $actual   = strtolower(trim($signature));

        return preg_match('/^sha256=[a-f0-9]{64}$/', $actual) === 1
            && hash_equals($expected, $actual);
    }

    public function parseCallback(string $rawBody): array
    {
        $data = json_decode($rawBody, true);
        if (! is_array($data)) {
            throw new \RuntimeException('Dữ liệu webhook không phải JSON hợp lệ', 422);
        }

        // Một số cổng bọc payload trong `data`; gộp để đọc chung một bộ khoá.
        if (isset($data['data']) && is_array($data['data'])) {
            $data = array_merge($data, $data['data']);
        }

        if (strtolower($this->firstString($data, ['transferType', 'transfer_type'])) !== 'in') {
            throw new \RuntimeException('Webhook không phải giao dịch tiền vào', 422);
        }

        $content = $this->firstString($data, [
            'content', 'description', 'transferContent', 'transaction_content', 'transfer_content', 'remark',
        ]);
        $amount = $this->firstAmount($data, [
            'transferAmount', 'transfer_amount', 'amount', 'amount_in', 'creditAmount',
        ]);

        if ($content === '') {
            throw new \RuntimeException('Webhook thiếu nội dung chuyển khoản', 422);
        }
        if ($amount === null || $amount <= 0) {
            throw new \RuntimeException('Webhook thiếu số tiền chuyển khoản hợp lệ', 422);
        }

        return [
            'gateway_transaction_id' => $this->firstString($data, [
                'id', 'referenceCode', 'transactionId', 'transaction_id', 'reference_number',
            ]),
            'content'    => $content,
            'amount'     => $amount,
            'occurred_at'=> $this->firstString($data, ['transactionDate', 'transaction_date', 'occurred_at', 'created_at']) ?: null,
            'raw'        => $data,
        ];
    }

    /** @param array<string,mixed> $data @param list<string> $keys */
    private function firstString(array $data, array $keys): string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $data) || ! is_scalar($data[$key])) {
                continue;
            }
            $value = trim((string) $data[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /** @param array<string,mixed> $data @param list<string> $keys */
    private function firstAmount(array $data, array $keys): ?int
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $data) || ! is_scalar($data[$key])) {
                continue;
            }
            $raw = $data[$key];
            if (is_numeric($raw)) {
                return (int) $raw;
            }
            // "80.000" / "80,000đ" => 80000
            $digits = preg_replace('/\D/', '', (string) $raw);
            if ($digits !== '') {
                return (int) $digits;
            }
        }

        return null;
    }
}
