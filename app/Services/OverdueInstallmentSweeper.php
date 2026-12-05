<?php

declare(strict_types=1);

namespace Patylook\Services;

use Patylook\Contracts\ClockInterface;
use Patylook\Contracts\LoggerInterface;
use Patylook\Contracts\OrderInstallmentServiceInterface;
use Patylook\Core\Config;
use Patylook\Core\TerminableInterface;

/**
 * Runs the overdue routine once a day. PHP has no long-running process, so the first request of each day
 * triggers it after the response is sent; `php bin/patylook update-installments` does the same from a cron job.
 */
final class OverdueInstallmentSweeper implements TerminableInterface
{
    public function __construct(
        private readonly OrderInstallmentServiceInterface $installments,
        private readonly Config $config,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $log,
    ) {
    }

    public function terminate(): void
    {
        $dir = $this->config->storagePath('cache');
        if (!is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir)) {
            return;
        }
        $marker = $dir . DIRECTORY_SEPARATOR . 'installments-overdue.ok';
        $stamp = $this->clock->now()->format('Y-m-d') . '|' . $this->config->dbName;
        if (@file_get_contents($marker) === $stamp) {
            return;
        }
        $count = $this->installments->markOverdue();
        file_put_contents($marker, $stamp);
        if ($count > 0) {
            $this->log->info('parcelas marcadas como atrasadas', ['count' => $count]);
        }
    }
}
