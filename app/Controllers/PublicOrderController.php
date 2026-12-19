<?php

declare(strict_types=1);

namespace Patylook\Controllers;

use Patylook\Contracts\PublicOrderServiceInterface;
use Patylook\Core\Request;
use Patylook\Core\Response;
use Patylook\Http\Responder;

/**
 * The page where a customer follows their own order, opened without login through a secret link.
 * It only reads: no forms, no ids of the system, and the rest of the application stays behind the login.
 */
final class PublicOrderController extends Controller
{
    public function __construct(
        Responder $responder,
        private readonly PublicOrderServiceInterface $orders,
    ) {
        parent::__construct($responder);
    }

    public function show(Request $request): Response
    {
        $order = $this->orders->summary($request->routeParam('token'));
        $page = $this->responder->newPage($request, sprintf('Pedido #%d', $order->number), 'public-order');
        $page->data['public'] = true;
        $page->data['order'] = $order;
        // A link is a secret: not cached, not indexed, and never sent along as a referrer to other sites.
        return $this->responder->view('public_order', $page)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->withHeader('Referrer-Policy', 'no-referrer');
    }
}
