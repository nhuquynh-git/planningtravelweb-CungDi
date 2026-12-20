<?php

declare(strict_types=1);

namespace App\Services;

class CaptchaService
{
    public function verify(string $token, string $ipAddress): void
    {
        $config = config('Captcha');

        if (! $config->enabled) {
            return;
        }

        if ($token === '' || $config->secretKey === '') {
            throw new \RuntimeException('Vui lòng xác minh CAPTCHA');
        }

        try {
            $response = service('curlrequest')->post($config->verifyUrl, [
                'form_params' => [
                    'secret'   => $config->secretKey,
                    'response' => $token,
                    'remoteip' => $ipAddress,
                ],
                'timeout' => 5,
            ]);
            $body = json_decode($response->getBody(), true);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Không thể xác minh CAPTCHA. Vui lòng thử lại.', 0, $e);
        }

        if (! is_array($body) || ($body['success'] ?? false) !== true) {
            throw new \RuntimeException('Xác minh CAPTCHA thất bại. Vui lòng thử lại.');
        }
    }
}
