<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Captcha extends BaseConfig
{
    public bool $enabled = false;
    public string $secretKey = '';
    public string $verifyUrl = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
}
