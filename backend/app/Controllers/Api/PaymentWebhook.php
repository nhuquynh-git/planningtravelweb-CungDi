<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\CreditService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Webhook biến động số dư ngân hàng (công khai, xác thực bằng HMAC).
 *
 * Hợp đồng: POST /api/payments/bank/webhook
 * - Header `X-SePay-Signature`: HMAC-SHA256 của `{timestamp}.{raw body}` với `payment.webhookSecret`.
 * - Header `X-SePay-Timestamp`: Unix timestamp, chỉ nhận trong vòng ±5 phút.
 * - Body JSON tối thiểu: {content, transferAmount, referenceCode}
 *   (chấp nhận thêm description/amount/transactionId và object `data` lồng nhau).
 * - Không cộng lượt nếu chữ ký sai, số tiền thiếu, mã đơn không khớp hoặc đơn hết hạn.
 */
class PaymentWebhook extends BaseApiController
{
    public function bank(): ResponseInterface
    {
        try {
            $rawBody   = $this->request->getBody() ?? '';
            $config    = config('Payment');
            $signature = $this->request->getHeaderLine($config->webhookSignatureHeader);
            $timestamp = $this->request->getHeaderLine($config->webhookTimestampHeader);
            $result    = (new CreditService())->handleBankWebhook(
                $rawBody,
                $signature,
                $this->request->getIPAddress(),
                $timestamp
            );

            return $this->response->setJSON(['success' => true, 'data' => $result]);
        } catch (\RuntimeException $e) {
            $code   = $e->getCode();
            $status = in_array($code, [401, 403, 404, 409, 422, 503], true) ? $code : 400;

            return $this->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            log_message('error', 'Payment webhook error: ' . $e->getMessage());

            return $this->error('Không thể xử lý webhook thanh toán', 500);
        }
    }
}
