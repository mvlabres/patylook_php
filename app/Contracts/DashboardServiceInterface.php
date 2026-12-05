<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use DateTimeImmutable;
use Patylook\Dto\Dashboard;

interface DashboardServiceInterface
{
    public function load(?DateTimeImmutable $periodStart = null, ?DateTimeImmutable $periodEnd = null): Dashboard;
}
