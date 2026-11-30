<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Gói lượt Premium (SPEC §9): giá để trong config, không hard-code ở controller/service.
 * Giá là ví dụ theo SPEC; team chốt giá cuối ở "Việc còn mở" §13.
 */
class CreditPackages extends BaseConfig
{
    /** @var list<array{package:string,credits:int,price_vnd:int}> */
    public array $packages = [
        ['package' => 'credits_1',  'credits' => 1,  'price_vnd' => 10000],
        ['package' => 'credits_10', 'credits' => 10, 'price_vnd' => 80000],
        ['package' => 'credits_20', 'credits' => 20, 'price_vnd' => 140000],
    ];

    /** @return array{package:string,credits:int,price_vnd:int}|null */
    public function find(string $package): ?array
    {
        foreach ($this->packages as $item) {
            if ($item['package'] === $package) {
                return $item;
            }
        }

        return null;
    }
}
