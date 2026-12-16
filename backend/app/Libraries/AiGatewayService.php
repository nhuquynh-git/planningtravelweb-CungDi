<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Services\AiServiceException;
use JsonException;

class AiGatewayService implements AiGatewayInterface
{
    public function complete(
        string $model,
        array $messages,
        int $maxTokens,
        string $modelSetting,
        ?array $responseFormat = null
    ): string
    {
        $provider = strtolower(trim((string) env('AI_PROVIDER', '')));
        $baseUrl = rtrim(trim((string) env('AI_BASE_URL', '')), '/');
        $apiKey = trim((string) env('AI_API_KEY', ''));

        if ($provider !== '9router') {
            throw new AiServiceException('AI_PROVIDER phải được cấu hình là 9router.', 503);
        }

        $baseUrlParts = parse_url($baseUrl);
        if (
            ! is_array($baseUrlParts)
            || ! in_array($baseUrlParts['scheme'] ?? '', ['http', 'https'], true)
            || empty($baseUrlParts['host'])
            || isset($baseUrlParts['user'])
            || isset($baseUrlParts['pass'])
        ) {
            throw new AiServiceException('AI_BASE_URL chưa được cấu hình đúng.', 503);
        }

        if ($apiKey === '') {
            throw new AiServiceException('Dịch vụ AI chưa được cấu hình. Vui lòng thử lại sau.', 503);
        }

        if ($model === '') {
            throw new AiServiceException($modelSetting . ' chưa được cấu hình.', 503);
        }

        if (! $this->isValidModelId($model)) {
            throw new AiServiceException($modelSetting . ' đang cấu hình không hợp lệ.', 503);
        }

        if (! function_exists('curl_init')) {
            throw new AiServiceException('Backend chưa bật cURL để kết nối dịch vụ AI.', 503);
        }

        try {
            $request = [
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => $maxTokens,
                'stream' => false,
            ];
            if ($responseFormat !== null) {
                $request['response_format'] = $responseFormat;
            }
            $payload = json_encode($request, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AiServiceException('Không thể chuẩn bị yêu cầu tới dịch vụ AI.', 500);
        }

        $curl = curl_init($baseUrl . '/chat/completions');
        if ($curl === false) {
            throw new AiServiceException('Không thể khởi tạo kết nối tới dịch vụ AI.', 502);
        }

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 35,
        ]);

        $responseBody = curl_exec($curl);
        $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlErrorNumber = curl_errno($curl);
        curl_close($curl);

        if ($responseBody === false) {
            log_message('error', '9Router request failed with cURL error code {code}.', [
                'code' => $curlErrorNumber,
            ]);

            if ($curlErrorNumber === CURLE_OPERATION_TIMEDOUT) {
                throw new AiServiceException('Dịch vụ AI phản hồi quá lâu. Vui lòng thử lại.', 504);
            }

            throw new AiServiceException('Không thể kết nối dịch vụ AI. Vui lòng thử lại sau.', 502);
        }

        if ($httpStatus < 200 || $httpStatus >= 300) {
            log_message('error', '9Router request failed with HTTP status {status}.', [
                'status' => $httpStatus,
            ]);

            throw $this->providerException($httpStatus, $responseBody, $modelSetting);
        }

        try {
            $result = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            log_message('error', '9Router returned an invalid JSON response.');
            throw new AiServiceException('Dịch vụ AI trả về kết quả không hợp lệ. Vui lòng thử lại.', 502);
        }

        $content = $result['choices'][0]['message']['content'] ?? null;
        $answer = is_string($content) ? trim($content) : '';

        if ($answer === '') {
            log_message('error', '9Router returned no text output.');
            throw new AiServiceException('AI chưa thể tạo câu trả lời. Vui lòng thử lại.', 502);
        }

        return $answer;
    }

    private function isValidModelId(string $model): bool
    {
        return preg_match('~^[A-Za-z0-9._/-]+$~', $model) === 1;
    }

    private function providerException(int $httpStatus, string $responseBody, string $modelSetting): AiServiceException
    {
        $decoded = json_decode($responseBody, true);
        $providerMessage = is_array($decoded) ? ($decoded['error']['message'] ?? '') : '';
        $providerMessage = is_string($providerMessage) ? strtolower($providerMessage) : '';

        if ($httpStatus === 401 || str_contains($providerMessage, 'api key') || str_contains($providerMessage, 'api_key_invalid')) {
            return new AiServiceException('API key 9Router không hợp lệ. Vui lòng kiểm tra cấu hình backend.', 502);
        }

        if ($httpStatus === 403) {
            return new AiServiceException('9Router từ chối quyền truy cập model hoặc provider đã chọn.', 502);
        }

        if ($httpStatus === 404) {
            return new AiServiceException('Model không được 9Router cung cấp. Vui lòng kiểm tra ' . $modelSetting . '.', 502);
        }

        if ($httpStatus === 429) {
            return new AiServiceException('9Router hoặc provider đã hết hạn mức/đang quá tải. Vui lòng thử lại sau.', 429);
        }

        if ($httpStatus === 503) {
            $message = str_contains($providerMessage, 'high demand')
                ? 'Mô hình AI đang quá tải tạm thời. Vui lòng đợi khoảng 30 giây rồi thử lại.'
                : 'Dịch vụ AI tạm thời không khả dụng. Vui lòng thử lại sau.';

            return new AiServiceException($message, 503);
        }

        if ($httpStatus === 400) {
            return new AiServiceException('9Router không chấp nhận yêu cầu. Vui lòng kiểm tra model và cấu hình.', 502);
        }

        return new AiServiceException('AI đang gặp sự cố. Vui lòng thử lại sau.', 502);
    }
}
