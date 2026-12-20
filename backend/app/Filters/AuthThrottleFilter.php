<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthThrottleFilter implements FilterInterface
{
    private const LIMITS = [
        'login'             => [10, 60],
        'register'          => [5, 60],
        'verify-otp'        => [10, 60],
        'resend-otp'        => [3, 60],
        'forgot-password'   => [5, 60],
        'verify-reset-otp'  => [10, 60],
        'reset-password'    => [5, 60],
    ];

    public function before(RequestInterface $request, $arguments = null): ResponseInterface|null
    {
        $path = trim($request->getUri()->getPath(), '/');
        $action = substr($path, strrpos($path, '/') + 1);

        if (! isset(self::LIMITS[$action])) {
            return null;
        }

        [$capacity, $seconds] = self::LIMITS[$action];
        $ip = $this->clientIp($request);
        $throttler = service('throttler');
        $key = 'auth_' . $action . '_' . hash('sha256', $ip);

        if ($throttler->check($key, $capacity, $seconds)) {
            return null;
        }

        $retryAfter = max(1, $throttler->getTokenTime());

        return service('response')
            ->setStatusCode(429)
            ->setHeader('Retry-After', (string) $retryAfter)
            ->setJSON([
                'success' => false,
                'error' => [
                    'code' => 'RATE_LIMITED',
                    'message' => 'Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.',
                ],
            ]);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): ResponseInterface|null
    {
        return null;
    }

    private function clientIp(RequestInterface $request): string
    {
        if (ENVIRONMENT === 'production') {
            $forwarded = $request->getHeaderLine('X-Forwarded-For');
            if ($forwarded !== '') {
                return trim(explode(',', $forwarded)[0]);
            }
        }

        return $request->getIPAddress();
    }
}
