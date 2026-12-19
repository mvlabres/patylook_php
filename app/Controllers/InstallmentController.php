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

        // Asking for an order or a customer lists all their installments, whenever they fall due: the dates (which
        // the form always submits, prefilled with the current month) would hide the ones due in the coming months.
        $byPerson = $orderId !== null || $customer !== '';
        // Likewise a status: while the dates are still the prefilled ones the user has not asked for a period, and
        // "Aberto" would only show the installments already due this month. Changing a date applies the period.
        $defaultPeriod = ($request->query('start_date') === '' || $request->query('start_date') === $this->getFirstDayOfMonth())
            && ($request->query('end_date') === '' || $request->query('end_date') === $this->getTodayDate());
        $ignoreDates = $byPerson || ($status !== null && $defaultPeriod);
        $startDate = $ignoreDates ? null : $this->parseDate($request->query('start_date'));
        $endDate = $ignoreDates ? null : $this->parseDate($request->query('end_date'));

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

    /** The paid installments by payment date; the current month until the form is submitted (empty dates leave the period open). */
    public function paid(Request $request): Response
    {
        $submitted = array_key_exists('start_date', $request->queryAll()) || array_key_exists('end_date', $request->queryAll());
        $startValue = $submitted ? $request->query('start_date') : $this->getFirstDayOfMonth();
        $endValue = $submitted ? $request->query('end_date') : $this->getTodayDate();
        $from = $this->parseDate($startValue);
        $to = $this->parseDate($endValue);
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $report = $this->installments->listPaid($this->pageNumber($request), $from, $to);
        $page = $this->responder->newPage($request, 'Parcelas pagas', 'paid-installments');
        $page->data['report'] = $report;
        $page->data['startDate'] = $from?->format('Y-m-d') ?? '';
        $page->data['endDate'] = $to?->format('Y-m-d') ?? '';
        $page->data['pager'] = Pager::for($request, $report->page);
        return $this->responder->view('paid_installment_list', $page);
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
        // An empty amount leaves the recorded one untouched.
        $amount = $form->str('amount') === '' ? null : $form->money('amount', 'Valor', true);

        try {
            $form->throwIfInvalid();
            $this->installments->changeStatus($id, $status ?? InstallmentStatus::Open, $payDate, $amount);
        } catch (ValidationException $e) {
            return $this->detail($request, 422, $this->installments->get($id), $e->fields(), $form->str('status'), $form->str('pay_date'), $form->str('amount'));
        }
        return $this->responder->success($request, '/installments/' . $id, 'Parcela atualizada.');
    }

    /**
     * @param array<string, string> $errors
     * @param string $status the status typed in the form, when it is being shown again after an error
     * @param string $amount the amount typed in the form, likewise
     */
    private function detail(Request $request, int $httpStatus, OrderInstallment $installment, array $errors = [], string $status = '', string $payDate = '', string $amount = ''): Response
    {
        $page = $this->responder->newPage($request, sprintf('Parcela %d/%d do pedido #%d', $installment->installmentNumber, $installment->installmentCount, $installment->orderId), 'installments');
        $page->errors = $errors;
        $plan = $this->installments->plan($installment->orderId);
        $page->data['installment'] = $installment;
        $page->data['plan'] = $plan;
        $page->data['pendingBefore'] = $installment->firstPendingBefore($plan);
        $page->data['formAmount'] = $amount !== '' ? $amount : $installment->amount->input();
        $page->data['formStatus'] = $status !== '' ? $status : ($installment->status === InstallmentStatus::Paid ? 'paid' : 'open');
        $page->data['formPayDate'] = $payDate !== '' ? $payDate : ($installment->payDate ?? new \DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        return $this->responder->view('installment_detail', $page, $httpStatus);
    }
}
