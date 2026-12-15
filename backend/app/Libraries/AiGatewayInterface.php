<?php

declare(strict_types=1);

namespace App\Libraries;

interface AiGatewayInterface
{
    /**
     * @param list<array{role: string, content: string}> $messages
     */
    public function complete(string $model, array $messages, int $maxTokens, string $modelSetting): string;
}
