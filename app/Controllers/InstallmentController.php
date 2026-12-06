<?php

declare(strict_types=1);

namespace Patylook\Controllers;

use DateTimeZone;
use DateTimeImmutable;
use Patylook\Contracts\OrderInstallmentServiceInterface;
use Patylook\Core\Request;
use Patylook\Core\Response;
use Patylook\Exceptions\ValidationException;
use Patylook\Http\Form;
use Patylook\Http\Pager;
use Patylook\Http\Responder;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;
use Patylook\Models\OrderInstallment;
use Patylook\Support\Str;

final class InstallmentController extends Controller
{
    public function __construct(
        Responder $responder,
        private readonly OrderInstallmentServiceInterface $installments,
        private readonly DateTimeZone $timezone,
    ) {
        parent::__construct($responder);
    }

    public function index(Request $request): Response
    {
        $order = trim($request->query('order'));
        $customer = trim($request->query('customer'));
        $status = InstallmentStatus::tryFrom($request->query('status'));
        // An order number that is not a number matches nothing, rather than silently listing everything.
        $orderId = $order === '' ? null : (Str::toInt(ltrim($order, '#')) ?? 0);

        $startDate = $this->parseDate($request->query('start_date'));
        $endDate = $this->parseDate($request->query('end_date'));

        $result = $this->installments->list($this->pageNumber($request), $orderId, $customer, $status, $startDate, $endDate);
        $page = $this->responder->newPage($request, 'Parcelas', 'installments');
        $page->data['installments'] = $result->items;
        $page->data['order'] = $order;
        $page->data['customer'] = $customer;
        $page->data['status'] = $status?->value ?? '';
        $page->data['startDate'] = $request->query('start_date') ?: $this->getFirstDayOfMonth();
        $page->data['endDate'] = $request->query('end_date') ?: $this->getTodayDate();
        $page->data['pager'] = Pager::for($request, $result);
        $page->data['totalAmount'] = $this->calculateTotalAmount($result->items);
        return $this->responder->view('installment_list', $page);
    }

    public function show(Request $request): Response
    {
        return $this->detail($request, 200, $this->installments->get($this->routeId($request)));
    }

    private function parseDate(string $dateStr): ?DateTimeImmutable
    {
        if ($dateStr === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($dateStr);
        } catch (\Exception) {
            return null;
        }
    }

    private function getFirstDayOfMonth(): string
    {
        $now = new DateTimeImmutable('now', $this->timezone);
        return $now->format('Y-m-01');
    }

    private function getTodayDate(): string
    {
        return (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
    }

    /** @param \Patylook\Models\OrderInstallment[] $installments */
    private function calculateTotalAmount(array $installments): Money
    {
        $total = 0;
        foreach ($installments as $installment) {
            $total += $installment->amount->cents;
        }
        return new Money($total);
    }

    public function update(Request $request): Response
    {
        $id = $this->routeId($request);
        $form = new Form($request);
        $status = InstallmentStatus::tryFrom($form->str('status'));
        if ($status === null) {
            $form->errors->add('status', 'Status inválido');
        }
        $payDate = $form->date('pay_date', 'Data do pagamento', $this->timezone);

        try {
            $form->throwIfInvalid();
            $this->installments->changeStatus($id, $status ?? InstallmentStatus::Open, $payDate);
        } catch (ValidationException $e) {
            return $this->detail($request, 422, $this->installments->get($id), $e->fields(), $form->str('status'), $form->str('pay_date'));
        }
        return $this->responder->success($request, '/installments/' . $id, 'Parcela atualizada.');
    }

    /**
     * @param array<string, string> $errors
     * @param string $status the status typed in the form, when it is being shown again after an error
     */
    private function detail(Request $request, int $httpStatus, OrderInstallment $installment, array $errors = [], string $status = '', string $payDate = ''): Response
    {
        $page = $this->responder->newPage($request, sprintf('Parcela %d/%d do pedido #%d', $installment->installmentNumber, $installment->installmentCount, $installment->orderId), 'installments');
        $page->errors = $errors;
        $page->data['installment'] = $installment;
        $page->data['formStatus'] = $status !== '' ? $status : ($installment->status === InstallmentStatus::Paid ? 'paid' : 'open');
        $page->data['formPayDate'] = $payDate !== '' ? $payDate : ($installment->payDate ?? new \DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        return $this->responder->view('installment_detail', $page, $httpStatus);
    }
}
