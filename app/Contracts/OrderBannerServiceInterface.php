<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use Patylook\Dto\OrderShare;

interface OrderBannerServiceInterface
{
    /**
     * The banner image of a completed order, generated on demand (never stored). $baseUrl is the site's address
     * ("https://host", no trailing slash), used to build the link that follows the order.
     *
     * @throws \Patylook\Exceptions\NotFoundException
     * @throws \Patylook\Exceptions\HttpException when the order is not completed
     */
    public function png(int $orderId, string $baseUrl): string;

    /**
     * Customer and seller data for the WhatsApp dialog.
     *
     * @throws \Patylook\Exceptions\NotFoundException
     * @throws \Patylook\Exceptions\HttpException when the order is not completed
     */
    public function share(int $orderId): OrderShare;
}
