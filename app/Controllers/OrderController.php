<?php

declare(strict_types=1);

namespace Patylook\Controllers;

use DateTimeImmutable;

use Patylook\Contracts\OrderBannerServiceInterface;
use Patylook\Contracts\OrderServiceInterface;
use Patylook\Contracts\PublicOrderServiceInterface;
use Patylook\Core\Request;
use Patylook\Core\Response;
use Patylook\Dto\CreateOrderInput;
use Patylook\Dto\OrderItemInput;
use Patylook\Exceptions\HttpException;
use Patylook\Exceptions\ValidationException;
use Patylook\Http\Form;
use Patylook\Http\OrderDraft;
use Patylook\Http\OrderRow;
use Patylook\Http\Pager;
use Patylook\Http\Responder;
use Patylook\Models\FlashKind;
use Patylook\Models\Money;
use Patylook\Models\OrderStatus;
use Patylook\Support\Str;
use Throwable;

final class OrderController extends Controller
{
    public function __construct(
        Responder $responder,
        private readonly OrderServiceInterface $orders,
        private readonly OrderBannerServiceInterface $banners,
        private readonly PublicOrderServiceInterface $publicOrders,
    ) {
        parent::__construct($responder);
    }

    public function index(Request $request): Response
    {
        $q = $request->query('q');
        $status = OrderStatus::tryFrom($request->query('status'));
        $from = $this->day($request->query('from'));
        $to = $this->day($request->query('to'));
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        $result = $this->orders->list($this->pageNumber($request), $status, $q, $from, $to);
        $page = $this->responder->newPage($request, 'Pedidos', 'orders');
        $page->data['orders'] = $result->items;
        $page->data['totals'] = $this->orders->totals($status, $q, $from, $to);
        $page->data['query'] = $q;
        $page->data['status'] = $status?->value ?? '';
        $page->data['from'] = $from?->format('Y-m-d') ?? '';
        $page->data['to'] = $to?->format('Y-m-d') ?? '';
        $page->data['pager'] = Pager::for($request, $result);
        return $this->responder->view('order_list', $page);
    }

    /** A "YYYY-MM-DD" query value as midnight of that day; null when empty or not a real date. */
    private function day(string $value): ?DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }

    public function create(Request $request): Response
    {
        return $this->form($request, 200, new OrderDraft());
    }

    public function store(Request $request): Response
    {
        $form = new Form($request);
        $customerId = $form->integer('customer_id');
        $paymentTypeId = $form->integer('payment_type_id');
        $paymentMode = $form->str('payment_mode');
        $secondPaymentTypeId = $form->integer('second_payment_type_id');
        $rawPartialPayment = $form->str('partial_payment');
        $notes = $form->str('notes');
        $discount = $form->money('discount', 'Desconto', false);
        $rawInstallments = $form->str('installments');
        $installments = Str::toInt($rawInstallments);
        if ($rawInstallments !== '' && $installments === null) {
            $form->errors->add('installments', 'Quantidade de parcelas inválida');
        }
        $rawDueDay = $form->str('due_day');
        $dueDay = Str::toInt($rawDueDay);
        if ($rawDueDay !== '' && $dueDay === null) {
            $form->errors->add('due_day', 'Dia de vencimento inválido');
        }

        $partialPayment = null;
        if ($paymentMode === 'combined') {
            if ($secondPaymentTypeId === $paymentTypeId && $paymentTypeId !== 0) {
                $form->errors->add('second_payment_type_id', 'A segunda forma de pagamento não pode ser igual à primeira');
            }
            if ($secondPaymentTypeId <= 0) {
                $form->errors->add('second_payment_type_id', 'Segunda forma de pagamento é obrigatória');
            }
            if ($rawPartialPayment === '') {
                $form->errors->add('partial_payment', 'Valor da primeira forma de pagamento é obrigatório');
            } else {
                $partialPayment = Money::parse($rawPartialPayment);
                if ($partialPayment === null || $partialPayment->isNegative()) {
                    $form->errors->add('partial_payment', 'Valor da primeira forma de pagamento inválido');
                }
            }
        }

        $rows = [];
        $items = [];
        $quantities = $request->postList('quantity');
        $discounts = $request->postList('item_discount');
        foreach ($request->postList('product_id') as $i => $rawProduct) {
            if ($rawProduct === '') {
                continue; // empty row
            }
            $row = new OrderRow(
                productId: Str::toInt($rawProduct) ?? 0,
                quantity: $quantities[$i] ?? '',
                discount: $discounts[$i] ?? '',
            );
            $quantity = Str::toInt($row->quantity);
            if ($quantity === null) {
                $form->errors->add('items', 'Quantidade inválida');
            }
            $itemDiscount = Money::zero();
            if ($row->discount !== '') {
                $parsed = Money::parse($row->discount);
                if ($parsed === null) {
                    $form->errors->add('items', 'Desconto do item inválido');
                } else {
                    $itemDiscount = $parsed;
                }
            }
            $rows[] = $row;
            $items[] = new OrderItemInput($row->productId, $quantity ?? 0, $itemDiscount);
        }

        $draft = new OrderDraft($customerId, $paymentTypeId, $form->str('discount'), $notes, $rows, $rawInstallments, $rawDueDay, $paymentMode, $secondPaymentTypeId, $rawPartialPayment);
        try {
            $form->throwIfInvalid();
            $order = $this->orders->create(
                $this->user($request),
                new CreateOrderInput(
                    $customerId, $paymentTypeId, $discount, $notes, $items, $installments, $dueDay,
                    $paymentMode === 'combined' ? $secondPaymentTypeId : null,
                    $paymentMode === 'combined' ? $partialPayment : null,
                ),
            );
        } catch (ValidationException $e) {
            return $this->form($request, 422, $draft, $e->fields());
        }
        return $this->responder->success($request, '/orders/' . $order->id, sprintf('Pedido #%d criado.', $order->id));
    }

    public function show(Request $request): Response
    {
        $order = $this->orders->get($this->routeId($request));
        $page = $this->responder->newPage($request, sprintf('Pedido #%d', $order->id), 'orders');
        $page->data['order'] = $order;
        $page->data['publicPath'] = '/pedido/' . $this->publicOrders->linkToken($order->id);
        // Right after completing the order the page opens the "send by WhatsApp" dialog.
        $page->data['offerWhatsapp'] = $order->status === OrderStatus::Completed && $request->query('whatsapp') === '1';
        return $this->responder->view('order_detail', $page);
    }

    /** The order summary image for WhatsApp, drawn on demand (completed orders only). */
    public function banner(Request $request): Response
    {
        $id = $this->routeId($request);
        return Response::png($this->banners->png($id, $this->baseUrl($request)), sprintf('pedido-%d.png', $id));
    }

    /** "https://host" of this request, for the links drawn on the banner. */
    private function baseUrl(Request $request): string
    {
        $host = $request->host();
        if (preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/D', $host) !== 1) {
            throw new HttpException(400, 'Endereço inválido', 'O endereço do site não pôde ser identificado.');
        }
        $https = $request->server('HTTPS');
        return ($https !== '' && strtolower($https) !== 'off' ? 'https://' : 'http://') . $host;
    }

    /** Customer, seller and chat link for the "send by WhatsApp" dialog. */
    public function share(Request $request): Response
    {
        $s = $this->banners->share($this->routeId($request));
        return Response::json([
            'orderId' => $s->orderId,
            'customerName' => $s->customerName,
            'customerFirstName' => $s->customerFirstName,
            'customerPhone' => $s->customerPhone,
            'chatUrl' => $s->chatUrl,
            'sellerName' => $s->sellerName,
            'sellerPhone' => $s->sellerPhone,
        ]);
    }

    public function changeStatus(Request $request): Response
    {
        $id = $this->routeId($request);
        $next = OrderStatus::tryFrom($request->post('status'));
        $destination = '/orders/' . $id;
        if ($next !== OrderStatus::Completed && $next !== OrderStatus::Canceled) {
            return $this->responder->redirect($request, $destination, FlashKind::Error, 'Status inválido.');
        }
        try {
            $this->orders->changeStatus($id, $next);
        } catch (Throwable $e) {
            return $this->responder->actionError($request, $destination, $e);
        }
        $completed = $next === OrderStatus::Completed;
        return $this->responder->success(
            $request,
            $completed ? $destination . '?whatsapp=1' : $destination,
            $completed ? 'Pedido concluído.' : 'Pedido cancelado e estoque devolvido.',
        );
    }

    /** @param array<string, string> $errors */
    private function form(Request $request, int $status, OrderDraft $draft, array $errors = []): Response
    {
        $data = $this->orders->formData();
        if ($draft->rows === []) {
            $draft = new OrderDraft($draft->customerId, $draft->paymentTypeId, $draft->discount, $draft->notes, [new OrderRow()], $draft->installments, $draft->dueDay, $draft->paymentMode, $draft->secondPaymentTypeId, $draft->partialPayment);
        }
        $page = $this->responder->newPage($request, 'Novo pedido', 'orders');
        $page->errors = $errors;
        $page->data['form'] = $draft;
        $page->data['customers'] = $data->customers;
        $page->data['paymentTypes'] = $data->paymentTypes;
        $page->data['products'] = $data->products;
        return $this->responder->view('order_form', $page, $status);
    }
}
