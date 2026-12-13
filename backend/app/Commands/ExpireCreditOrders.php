<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\CreditService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Đánh dấu các đơn mua lượt quá hạn thanh toán (quy-trinh-thanh-toan.md §2.1).
 * Chạy định kỳ (cron) để đơn hết hạn không nằm mãi ở trạng thái pending.
 *
 *   php spark credits:expire-orders
 */
class ExpireCreditOrders extends BaseCommand
{
    protected $group       = 'Credits';
    protected $name        = 'credits:expire-orders';
    protected $description = 'Đánh dấu failed cho đơn mua lượt pending đã quá hạn thanh toán.';
    protected $usage       = 'credits:expire-orders';

    public function run(array $params): int
    {
        $count = (new CreditService())->expireStaleOrders();

        CLI::write('Đã xử lý ' . $count . ' đơn quá hạn thanh toán.', 'green');

        return EXIT_SUCCESS;
    }
}
