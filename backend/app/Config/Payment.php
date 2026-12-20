<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Cấu hình thanh toán (quy-trinh-thanh-toan.md §1, §5).
 *
 * Giai đoạn này chỉ mở chuyển khoản ngân hàng: thông tin tài khoản nhận tiền
 * lấy từ ảnh TKNH.jpg (Vietcombank). MoMo/ZaloPay giữ trong enum nhưng chưa mở
 * cho đến khi nối cổng và có callback có chữ ký.
 *
 * Override bằng .env, ví dụ:
 *   payment.bankAccountNumber = replace-with-bank-account-number
 *   payment.webhookSecret = <chuỗi bí mật chia sẻ với dịch vụ biến động số dư>
 */
class Payment extends BaseConfig
{
    /** Phương thức đang mở, phân tách bằng dấu phẩy. Chỉ nhận bank|momo|zalopay. */
    public string $enabledMethods = 'bank';

    /** Thời hạn thanh toán mỗi đơn (quy trình chốt 15 phút). */
    public int $orderTtlMinutes = 15;

    /** Tiền tố nội dung chuyển khoản; phần còn lại là mã đơn ngẫu nhiên. */
    public string $contentPrefix = 'CD';

    public string $bankCode = 'VCB';
    public string $bankName = 'Vietcombank';
    public string $bankAccountNumber = '';
    public string $bankAccountName = '';

    /** URL ảnh VietQR; {bank}/{account} được thay khi tạo hướng dẫn chuyển khoản. */
    public string $qrTemplate = 'https://img.vietqr.io/image/{bank}-{account}-compact2.png';

    /** Bí mật HMAC-SHA256 của webhook biến động số dư. Rỗng => webhook trả 503. */
    public string $webhookSecret = '';

    /** Header chữ ký HMAC-SHA256 của SePay. */
    public string $webhookSignatureHeader = 'X-SePay-Signature';

    /** Header timestamp dùng để chống phát lại webhook SePay. */
    public string $webhookTimestampHeader = 'X-SePay-Timestamp';

    /** @return list<string> */
    public function enabledMethods(): array
    {
        $methods = array_map(
            static fn (string $method): string => strtolower(trim($method)),
            explode(',', $this->enabledMethods)
        );

        return array_values(array_filter(
            $methods,
            static fn (string $method): bool => in_array($method, ['bank', 'momo', 'zalopay'], true)
        ));
    }

    public function isEnabled(string $method): bool
    {
        return in_array($method, $this->enabledMethods(), true);
    }

    public function ttlSeconds(): int
    {
        return max(1, $this->orderTtlMinutes) * 60;
    }
}
