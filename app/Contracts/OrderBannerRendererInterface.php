<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use Patylook\Models\Customer;
use Patylook\Models\MainSeller;
use Patylook\Models\Order;

/** Draws the portrait order summary image that is sent to the customer. */
interface OrderBannerRendererInterface
{
    /**
     * Only credit orders get the seller's PIX key (as text, no QR Code) and the link that follows the
     * installments, the latter when given.
     *
     * @return string PNG file contents; nothing is written to disk
     */
    public function render(Order $order, Customer $customer, ?MainSeller $seller, ?string $trackingUrl = null): string;
}
