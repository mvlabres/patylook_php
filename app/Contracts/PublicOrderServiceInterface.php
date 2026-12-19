<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use Patylook\Dto\PublicOrder;

interface PublicOrderServiceInterface
{
    /**
     * The secret that opens the order's public page, created (random, 128 bits) the first time it is asked for.
     *
     * @throws \Patylook\Exceptions\NotFoundException when the order does not exist
     */
    public function linkToken(int $orderId): string;

    /**
     * The summary of the order that owns the token. Anything that is not a token of an existing order is
     * the same not found, so nothing tells a malformed token from a wrong one.
     *
     * @throws \Patylook\Exceptions\NotFoundException
     */
    public function summary(string $token): PublicOrder;
}
