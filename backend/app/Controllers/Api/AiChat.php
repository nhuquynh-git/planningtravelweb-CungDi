<?php

namespace App\Controllers\Api;

use App\Services\AiServiceException;
use App\Services\AiChatService;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class AiChat extends BaseApiController
{
    public function send(): ResponseInterface
    {
        $origin = $this->request->getHeaderLine('Origin');
        $allowedOrigins = config('Cors')->default['allowedOrigins'];

        if ($origin !== '' && ! in_array($origin, $allowedOrigins, true)) {
            return $this->chatError('Origin không hợp lệ.', 403);
        }

        try {
            $data = $this->request->getJSON(true);
        } catch (Throwable) {
            return $this->chatError('Dữ liệu JSON không hợp lệ.', 400);
        }

        if (! is_array($data)) {
            return $this->chatError('Dữ liệu JSON không hợp lệ.', 400);
        }

        $service = new AiChatService();

        try {
            $conversation = $service->normalizeConversation(
                $data['message'] ?? null,
                $data['history'] ?? []
            );
            $reply = $service->reply($conversation['message'], $conversation['history']);

            return $this->response->setJSON([
                'success' => true,
                'reply' => $reply,
            ]);
        } catch (AiServiceException $exception) {
            if ($exception->httpStatus() === 429) {
                $this->response->setHeader('Retry-After', '60');
            } elseif ($exception->httpStatus() === 503) {
                $this->response->setHeader('Retry-After', '30');
            }

            return $this->chatError($exception->getMessage(), $exception->httpStatus());
        } catch (Throwable $exception) {
            log_message('error', 'AI chat request failed with {type} at {file}:{line}.', [
                'type' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return $this->chatError('Đã xảy ra lỗi khi xử lý. Vui lòng thử lại sau.', 500);
        }
    }

    public function methodNotAllowed(): ResponseInterface
    {
        return $this->chatError('Method không được hỗ trợ.', 405);
    }

    private function chatError(string $message, int $statusCode): ResponseInterface
    {
        return $this->response
            ->setStatusCode($statusCode)
            ->setJSON([
                'success' => false,
                'message' => $message,
            ]);
    }
}
