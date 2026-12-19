<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Cross-Origin Resource Sharing (CORS) Configuration
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
 */
class Cors extends BaseConfig
{
    /**
     * The default CORS configuration.
     *
     * @var array{
     *      allowedOrigins: list<string>,
     *      allowedOriginsPatterns: list<string>,
     *      supportsCredentials: bool,
     *      allowedHeaders: list<string>,
     *      exposedHeaders: list<string>,
     *      allowedMethods: list<string>,
     *      maxAge: int,
     *  }
     */
    public array $default = [
        'allowedOrigins' => [],

        'allowedOriginsPatterns' => [],

        // Required for cookie-based authentication
        'supportsCredentials' => true,

        'allowedHeaders' => [
            'Accept',
            'Content-Type',
            'Authorization',
            'X-Requested-With',
            'Origin',
            'X-CSRF-Token',
            'Idempotency-Key',
        ],

        'exposedHeaders' => [
            'Authorization',
        ],

        'allowedMethods' => [
            'GET',
            'POST',
            'PUT',
            'PATCH',
            'DELETE',
            'OPTIONS',
        ],

        'maxAge' => 7200,
    ];

    public function __construct()
    {
        parent::__construct();

        $configuredOrigins = array_filter(array_map(
            'trim',
            explode(',', (string) env('FRONTEND_ORIGIN', ''))
        ));

        if ($configuredOrigins === [] && ENVIRONMENT === 'production') {
            throw new \RuntimeException('Thiếu biến môi trường FRONTEND_ORIGIN cho production.');
        }

        $localOrigins = ENVIRONMENT === 'development'
            ? ['http://localhost:5173', 'http://127.0.0.1:5173']
            : [];

        $this->default['allowedOrigins'] = array_values(array_unique([
            ...$configuredOrigins,
            ...$localOrigins,
        ]));
    }
}
