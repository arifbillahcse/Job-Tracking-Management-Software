<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\ErrorPages;
use App\Core\Request;
use App\Core\Response;
use App\Helpers\Paginator;
use App\Services\AuditService;
use App\Services\CarrierStatement;
use App\Services\InvoiceExport;
use App\Services\InvoiceService;
use App\Services\JobService;

/**
 * Saved invoices (v1.16.0): the list, one invoice (printable), and saving a Carrier Statement as an invoice. Seeing needs
 * invoices.view, changing needs invoices.manage (route level); saving also needs the right to see money, because the lines hold balances.
 */
final class InvoiceController extends Controller
{
    /** @return array{q:string,status:string,type:string,from:string,to:string,company:string,driver:string,customer:string,phone:string} the list's filters, checked */
    private function filters(Request $request): array
    {
        $filters = [
            'q' => trim($request->queryStr('q')),
            'status' => in_array($request->queryStr('status'), ['open', 'paid', 'void'], true) ? $request->queryStr('status') : '',
            'type' => isset(InvoiceService::TYPES[$request->queryStr('type')]) ? $request->queryStr('type') : '',
            'from' => trim($request->queryStr('from')),
            'to' => trim($request->queryStr('to')),
            'company' => mb_substr(trim($request->queryStr('company')), 0, 150),
            'driver' => mb_substr(trim($request->queryStr('driver')), 0, 150),
            'customer' => mb_substr(trim($request->queryStr('customer')), 0, 150),
            'phone' => mb_substr(trim($request->queryStr('phone')), 0, 30),
        ];
        foreach (['from', 'to'] as $key) {
            if (CarrierStatement::parseDate($filters[$key], '')['error'] !== null) {
                $filters[$key] = '';
            }
        }
        return $filters;
    }

    public function index(Request $request): Response
    {
        return $this->listing($request, '');
    }

    /** Invoice / Driver and Invoice / Company: the same list for one type. */
    public function driverList(Request $request): Response
    {
        return $this->listing($request, 'DI');
    }

    public function companyList(Request $request): Response
    {
        return $this->listing($request, 'CI');
    }

    private function listing(Request $request, string $only): Response
    {
        $filters = $this->filters($request);
        if ($only !== '') {
            $filters['type'] = $only;
        }
        $count = (int) InvoiceService::search($filters, 1, 0)['total'];
        $paginator = new Paginator($count, InvoiceService::PER_PAGE, max(1, $request->queryInt('page', 1)));
        $result = InvoiceService::search($filters, InvoiceService::PER_PAGE, $paginator->offset());

        return $this->view('invoices/index', [
            'title' => $only === 'DI' ? 'Invoice / Carrier' : ($only === 'CI' ? 'Company invoices (old)' : 'Invoices'),
            'only' => $only,
            'base' => $only === 'DI' ? '/invoices/driver' : ($only === 'CI' ? '/invoices/company' : '/invoices'),
            'filters' => $filters,
            'invoices' => $result['rows'],
            'paginator' => $paginator,
            'choices' => InvoiceService::choices(),
            'totalsRows' => InvoiceService::search($filters, 500, 0)['rows'],
            'sum' => $result['sum'],
            'openSum' => $result['open_sum'],
            'typeTotals' => $result['types'],
            'canExport' => can('jobs.export'),
            'canManage' => can('invoices.manage'),
        ]);
    }

    /** A blank invoice to type: ?type=DI (driver) or ?type=CI (company). */
    public function create(Request $request): Response
    {
        $type = $request->queryStr('type') === 'CI' ? 'CI' : 'DI';
        // v1.48.0: "New invoice" on a job page opens the carrier invoice with that job on the first line (client request).
        $jobId = $request->queryInt('job');
        if ($type === 'DI' && $jobId > 0) {
            $number = (string) (\App\Core\Database::fetchValue('SELECT job_number FROM jobs WHERE id = ? AND deleted_at IS NULL', [$jobId]) ?? '');
            $found = $number !== '' ? InvoiceService::jobForLine($number) : null;
            if ($found !== null) {
                $line = [
                    'job_id' => $found['job_id'], 'job_number' => $found['job_number'], 'broker' => $found['company'], 'customer' => $found['customer'],
                    'phone' => $found['phone'], 'from_location' => $found['from'], 'to_location' => $found['to'], 'cf' => '', // v1.54.0: the CF is typed, never copied from the job
                    'rate' => $found['rate'], 'balance' => $found['balance'], 'original' => null, 'remarks' => '',
                ];
                return $this->formView(null, $type, [$line], ['carrier' => $found['carrier'], 'driver' => $found['driver'], 'job_id' => $found['job_id'], 'invoices' => $found['invoices']]);
            }
        }
        return $this->formView(null, $type, []);
    }

    public function storeTyped(Request $request): Response
    {
        $type = $request->str('type') === 'CI' ? 'CI' : 'DI';
        $result = InvoiceService::saveManual(null, $type, $request->allPost());
        if (!$result['ok']) {
            return $this->redirectWithErrors($request, array_map(static fn (string $m): array => [$m], $result['errors'] ?? [$result['error'] ?? 'The invoice could not be saved.']), '/invoices/new?type=' . $type);
        }
        $this->flash('success', 'Invoice ' . $result['number'] . ' saved.');
        return $this->redirect('/invoices/' . $result['id']);
    }

    public function edit(Request $request, int $id): Response
    {
        $invoice = InvoiceService::find($id);
        if ($invoice === null) {
            return ErrorPages::response(404);
        }
        if (InvoiceService::status($invoice) === 'void') {
            $this->flash('danger', 'A voided invoice cannot be changed.');
            return $this->redirect('/invoices/' . $id);
        }
        $lines = InvoiceService::lines($id);
        $prefill = [];
        // v1.58.0: "Add to this invoice" on a job page opens the invoice with that job as a new line (nothing is saved until Save changes).
        $jobId = $request->queryInt('add_job');
        if ($invoice['type'] === 'DI' && $jobId > 0) {
            $number = (string) (\App\Core\Database::fetchValue('SELECT job_number FROM jobs WHERE id = ? AND deleted_at IS NULL', [$jobId]) ?? '');
            $found = $number !== '' ? InvoiceService::jobForLine($number, $id) : null;
            $already = in_array($jobId, array_map(static fn (array $l): int => (int) ($l['job_id'] ?? 0), $lines), true);
            if ($found !== null && !$already) {
                $lines[] = [
                    'job_id' => $found['job_id'], 'job_number' => $found['job_number'], 'broker' => $found['company'], 'customer' => $found['customer'],
                    'phone' => $found['phone'], 'from_location' => $found['from'], 'to_location' => $found['to'], 'cf' => '', // the CF is typed (v1.54.0)
                    'rate' => $found['rate'], 'balance' => $found['balance'], 'original' => null, 'remarks' => '',
                ];
                $prefill = ['job_id' => $found['job_id'], 'invoices' => $found['invoices'], 'added' => $found['job_number']];
            }
        }
        return $this->formView($invoice, (string) $invoice['type'], $lines, $prefill);
    }

    /** The job page's "Add to an existing invoice" (v1.58.0): opens the chosen carrier invoice with the job as a new line. */
    public function addJob(Request $request): Response
    {
        $jobId = $request->queryInt('job');
        $invoiceId = $request->queryInt('invoice');
        $invoice = $invoiceId > 0 ? InvoiceService::find($invoiceId) : null;
        if ($invoice === null || $jobId <= 0) {
            $this->flash('danger', 'Choose an invoice to add the job to.');
            return $this->redirect($jobId > 0 ? '/jobs/' . $jobId : '/invoices/driver');
        }
        return $this->redirect('/invoices/' . $invoiceId . '/edit?add_job=' . $jobId);
    }

    public function saveLines(Request $request, int $id): Response
    {
        $invoice = InvoiceService::find($id);
        if ($invoice === null) {
            return ErrorPages::response(404);
        }
        $result = InvoiceService::saveManual($id, (string) $invoice['type'], $request->allPost());
        if (!$result['ok']) {
            return $this->redirectWithErrors($request, array_map(static fn (string $m): array => [$m], $result['errors'] ?? [$result['error'] ?? 'The invoice could not be saved.']), '/invoices/' . $id . '/edit');
        }
        $this->flash('success', 'Invoice ' . $result['number'] . ' saved.');
        return $this->redirect('/invoices/' . $id);
    }

    /** @param array<string,mixed>|null $invoice @param array<int,array<string,mixed>> $lines */
    /** Typed invoice: what a Job # fills in (JSON, v1.44.0). */
    public function jobLookup(Request $request): Response
    {
        $except = $request->queryInt('invoice');
        $found = InvoiceService::jobForLine($request->queryStr('number'), $except > 0 ? $except : null);
        return Response::json($found === null ? ['found' => false] : ['found' => true] + $found);
    }

    /** @param array<string,mixed> $prefill carrier, driver, job_id and invoices when opened from a job page */
    private function formView(?array $invoice, string $type, array $lines, array $prefill = []): Response
    {
        return $this->view('invoices/form', [
            'title' => $invoice === null ? ($type === 'DI' ? 'New carrier invoice' : 'New company invoice') : 'Edit ' . InvoiceService::number($invoice),
            'invoice' => $invoice,
            'type' => $type,
            'lines' => $lines,
            'prefill' => $prefill,
            'drivers' => \App\Services\DriverService::names(),
            'companies' => \App\Services\CompanyService::names(),
            'carriers' => \App\Services\CarrierList::all(),
        ]);
    }

    /** The invoices that match the list's filters as CSV (invoices or lines) or as one ZIP. Needs the export permission as well (it is money data). */
    public function export(Request $request): Response
    {
        if (!can('jobs.export')) {
            return ErrorPages::response(403);
        }
        $filters = $this->filters($request);
        $kind = in_array($request->queryStr('kind'), ['lines', 'zip'], true) ? $request->queryStr('kind') : 'summary';
        $date = \App\Core\Clock::today();
        if ($kind === 'zip') {
            $count = (int) InvoiceService::search($filters, 1, 0)['total'];
            $response = InvoiceExport::zipResponse($filters);
        } elseif ($kind === 'lines') {
            $rows = InvoiceExport::lineRows($filters);
            $count = count($rows) - 1;
            $response = InvoiceExport::csvResponse($rows, 'invoice-lines-' . $date . '.csv');
        } else {
            $rows = InvoiceExport::summaryRows($filters);
            $count = count($rows) - 1;
            $response = InvoiceExport::csvResponse($rows, 'invoices-' . $date . '.csv');
        }
        AuditService::record('invoices_exported', 'invoice', null, null, ['kind' => $kind, 'rows' => (string) $count, 'filters' => json_encode(array_filter($filters), JSON_UNESCAPED_UNICODE)]);
        return $response;
    }

    public function show(Request $request, int $id): Response
    {
        $invoice = InvoiceService::find($id);
        if ($invoice === null) {
            return ErrorPages::response(404);
        }
        return $this->view('invoices/show', [
            'title' => 'Invoice ' . InvoiceService::number($invoice),
            'invoice' => $invoice,
            'lines' => InvoiceService::lines($id),
            'number' => InvoiceService::number($invoice),
            'status' => InvoiceService::status($invoice),
            'direction' => CarrierStatement::direction(number_format((float) $invoice['total'], 2, '.', '')),
            'children' => InvoiceService::children($id),
            'source' => $invoice['source_invoice_id'] === null ? null : InvoiceService::find((int) $invoice['source_invoice_id']),
            'canManage' => can('invoices.manage'),
            'payments' => \App\Services\InvoicePaymentService::forInvoice($id),
            'paySummary' => \App\Services\InvoicePaymentService::summary($invoice),
            'autoprint' => $request->queryStr('print') === '1',
        ]);
    }

    /** Save the statement the person is looking at (its filters are posted again; everything is recomputed from the jobs). */
    public function store(Request $request): Response
    {
        if (!(new JobService())->canSeeFinancials()) {
            return ErrorPages::response(403);
        }
        $carrier = trim($request->str('carrier'));
        $driver = trim($request->str('driver'));
        $broker = trim($request->str('company'));
        $from = CarrierStatement::parseDate($request->str('from'), 'From date');
        $to = CarrierStatement::parseDate($request->str('to'), 'To date');
        $labor = CarrierStatement::parseMoney($request->str('labor'), 'Labor cost');
        $pads = CarrierStatement::parseMoney($request->str('pads'), 'Pads');
        $paid = CarrierStatement::parseMoney($request->str('paid'), 'Paid');
        $back = list_url('/jobs/statement', [
            'carrier' => $carrier, 'driver' => $driver, 'company' => $broker, 'from' => $from['value'], 'to' => $to['value'],
            'labor' => $labor['value'], 'pads' => $pads['value'], 'paid' => $paid['value'], 'go' => '1',
        ]);
        foreach ([$from['error'], $to['error'], $labor['error'], $pads['error'], $paid['error']] as $error) {
            if ($error !== null) {
                $this->flash('danger', $error);
                return $this->redirect($back);
            }
        }

        $result = InvoiceService::create(
            $carrier, $driver, $broker, $from['value'], $to['value'], $labor['cents'], $pads['cents'], $paid['cents'],
            $request->str('remarks'), $request->str('invoice_date'), $request->str('include_invoiced') === '1'
        );
        if (!$result['ok']) {
            $this->flash('danger', (string) $result['error']);
            return $this->redirect($back);
        }
        $this->flash('success', 'Invoice ' . $result['number'] . ' saved.');
        return $this->redirect('/invoices/' . $result['id']);
    }

    public function update(Request $request, int $id): Response
    {
        $result = InvoiceService::update($id, [
            'invoice_date' => $request->str('invoice_date'), 'labor' => $request->str('labor'), 'pads' => $request->str('pads'),
            'paid_amount' => $request->str('paid_amount'), 'remarks' => $request->str('remarks'),
        ]);
        return $this->done($result, $id, 'The invoice was updated.');
    }

    /** Make the company invoices (CI) of a driver invoice. */
    public function companies(Request $request, int $id): Response
    {
        $result = InvoiceService::generateCompanyInvoices($id);
        if (($result['error'] ?? '') === 'not_found') {
            return ErrorPages::response(404);
        }
        if (!$result['ok']) {
            $this->flash('danger', (string) $result['error']);
            return $this->redirect('/invoices/' . $id);
        }
        $skipped = (int) ($result['skipped'] ?? 0);
        $this->flash('success', 'Company invoices made: ' . implode(', ', $result['numbers'] ?? []) . '.' . ($skipped > 0 ? ' ' . $skipped . ' job' . ($skipped === 1 ? ' has' : 's have') . ' no company and ' . ($skipped === 1 ? 'was' : 'were') . ' left out.' : ''));
        return $this->redirect('/invoices/' . $id);
    }

    public function paid(Request $request, int $id): Response
    {
        return $this->done(InvoiceService::markPaid($id, $request->str('paid_on')), $id, 'The invoice is marked as paid.');
    }

    /** v1.60.0: record a payment (partial or the rest) on an invoice. */
    public function addPayment(Request $request, int $id): Response
    {
        $r = \App\Services\InvoicePaymentService::record($id, $request->str('amount'), $request->str('paid_on'), $request->str('note'));
        $message = $r['ok'] ? 'Payment of ' . fmt_money($r['amount']) . ' recorded. ' . (!empty($r['paid']) ? 'Nothing is left to pay: the invoice is marked as paid.' : 'Balance: ' . fmt_money($r['balance']) . '.') : '';
        return $this->done($r, $id, $message);
    }

    public function removePayment(Request $request, int $id, int $payment): Response
    {
        $r = \App\Services\InvoicePaymentService::remove($id, $payment);
        return $this->done($r, $id, $r['ok'] ? 'The payment of ' . fmt_money($r['amount']) . ' was taken back.' . (!empty($r['reopened']) ? ' The invoice is open again.' : '') : '');
    }

    public function open(Request $request, int $id): Response
    {
        return $this->done(InvoiceService::markOpen($id), $id, 'The invoice is marked as not paid.');
    }

    public function void(Request $request, int $id): Response
    {
        return $this->done(InvoiceService::void($id, $request->str('reason')), $id, 'The invoice was voided. Its jobs can be invoiced again.');
    }

    /** @param array{ok:bool,error?:string} $result */
    private function done(array $result, int $id, string $message): Response
    {
        if (($result['error'] ?? '') === 'not_found') {
            return ErrorPages::response(404);
        }
        $this->flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? $message : (string) $result['error']);
        return $this->redirect('/invoices/' . $id);
    }
}
