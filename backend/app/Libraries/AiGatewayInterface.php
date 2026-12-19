<?php

declare(strict_types=1);

namespace App\Libraries;

interface AiGatewayInterface
{
    /**
     * @param list<array{role: string, content: string}> $messages
     * @param array<string,mixed>|null $responseFormat
     */
    public function complete(
        string $model,
        array $messages,
        int $maxTokens,
        string $modelSetting,
        ?array $responseFormat = null
    ): string;
}
