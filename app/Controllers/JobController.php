<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\ErrorPages;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\JobRepository;
use App\Services\JobService;
use App\Services\JobWorkflowService;
use App\Services\TripService;
use App\Validation\JobRules;
use PDOException;

/**
 * Job CRUD. Controllers stay thin: validate, call JobService, pick a response.
 * Unknown or soft-deleted ids answer 404.
 */
final class JobController extends Controller
{
    private JobService $jobs;

    public function __construct()
    {
        $this->jobs = new JobService();
    }

    public function show(Request $request, int $id): Response
    {
        \App\Services\StorageFeeService::refreshIfDue();
        $job = $this->jobs->find($id);
        if ($job === null) {
            return ErrorPages::response(404);
        }

        $workflow = new JobWorkflowService();
        $transitions = $workflow->availableTransitions($job);

        // Reopen the dialog the user was filling in (validation error) or the one a list shortcut asked for (?do=in_transit).
        $wanted = (string) (Session::flashed('open_modal') ?? $request->queryStr('do'));
        $autoOpen = in_array($wanted, array_column($transitions, 'to'), true) ? $wanted : null;

        $trips = new \App\Services\TripService();
        $showTrips = can('trips.view');

        return $this->view('jobs/show', [
            'title' => 'Job ' . $job['job_number'],
            'jobTrips' => $showTrips ? $trips->forJob($id) : [],
            'storagePayments' => $this->jobs->canSeeFinancials() ? \App\Services\StoragePaymentService::forJob($id) : [],
            'jobPayments' => $this->jobs->canSeeFinancials() ? \App\Services\JobPaymentService::forJob($id) : [],
            'canRecordStorage' => $this->jobs->canEditFinancials(),
            'jobInvoices' => can('invoices.view') ? \App\Services\InvoiceService::forJob($id) : [],
            'addableInvoices' => can('invoices.manage') ? \App\Services\InvoiceService::addableFor((string) ($job['carrier_name'] ?? '')) : [],
            'tripChoices' => $showTrips && can('trips.manage') ? $trips->choicesForJob($id) : [],
            'job' => $job,
            'showFinancials' => $this->jobs->canSeeFinancials(),
            'transitions' => $transitions,
            'timeline' => $workflow->timeline($job),
            'autoOpen' => $autoOpen,
        ]);
    }

    /**
     * v1.80.0 (client: "Storage Job ID" sheet, printed from the program, A4, large font): one full A4 page per job with the
     * company logo from Settings, the customer, job number, destination, pickup and delivery dates. ?print=1 opens the print window.
     */
    public function storageLabel(Request $request, int $id): Response
    {
        $job = $this->jobs->find($id);
        if ($job === null) {
            return ErrorPages::response(404);
        }
        $delivery = (string) ($job['delivery_date'] ?? '');
        $available = (string) ($job['first_available_date'] ?? '');

        return $this->view('jobs/storage_label', [
            'title' => 'Storage Job ID ' . $job['job_number'],
            'job' => $job,
            'logo' => \App\Services\CompanyProfile::logoUrl(),
            'company' => \App\Services\CompanyProfile::name(),
            // The delivery date once there is one; before that the 1st available date (marked so); TBA = a line to write on.
            'deliveryDate' => $delivery !== '' ? fmt_date($delivery) : ($available !== '' ? fmt_date($available) : ''),
            'deliveryNote' => $delivery === '' && $available !== '' ? '1st available' : '',
            'autoPrint' => $request->queryStr('print') === '1',
        ], 'layouts/print');
    }

    /**
     * v1.81.0 (client: "Print Slip", like the old program's Moving Order Slip): one A4 page for the moving team with the job,
     * pickup and destination, CF, lot / color / range, carrier or foreman, driver lines and (for people who may see money)
     * the total, the payments and the balance. ?print=1 opens the print window.
     */
    public function slip(Request $request, int $id): Response
    {
        $job = $this->jobs->find($id);
        if ($job === null) {
            return ErrorPages::response(404);
        }
        $status = (string) $job['status'];
        // A booked job is "Future" until its pickup day is over, then "Storage" (the Jobs in Storage rule, whatever the section basis).
        $pickup = substr((string) ($job['pickup_date'] ?? ''), 0, 10);
        $statusLabel = $status === 'booked' ? ($pickup !== '' && $pickup >= \App\Core\Clock::today() ? 'Future' : 'Storage')
            : (string) (\App\Core\Config::get('statuses.statuses.' . $status . '.label') ?? ucfirst(str_replace('_', ' ', $status)));
        $money = null;
        if ($this->jobs->canSeeFinancials()) {
            // v1.83.1: the same money rule as the job (JobService::deriveMoney): Balance = Grand total - Deposit - Paid - Discount - Paid at delivery,
            // so on the slip Total - Payments - Discount = Balance. Payments = deposit + paid + paid at delivery; a discount gets its own line.
            $c = static fn (mixed $v): int => (int) round((float) ($v ?? 0) * 100);
            $f = static fn (int $cents): string => number_format($cents / 100, 2, '.', '');
            $total = ($job['grand_total'] ?? null) !== null ? $c($job['grand_total'])
                : (($job['bh_total'] ?? null) !== null ? $c($job['bh_total']) + $c($job['deposit'] ?? 0) : null); // no grand total: Total to BH + deposit
            $money = [
                'total' => $total !== null ? $f($total) : null,
                'payments' => $f($c($job['deposit'] ?? 0) + $c($job['paid'] ?? 0) + $c($job['paid_at_delivery'] ?? 0)),
                'discount' => $f($c($job['discount'] ?? 0)),
                'balance' => $f($c($job['balance'] ?? 0)),
            ];
        }
        $user = auth_user();

        return $this->view('jobs/slip', [
            'title' => 'Order Slip ' . $job['job_number'],
            'job' => $job,
            'statusLabel' => $statusLabel,
            'money' => $money,
            'logo' => \App\Services\CompanyProfile::logoUrl(),
            'company' => \App\Services\CompanyProfile::name(),
            'printedBy' => (string) ($user['name'] ?? ''),
            'printedAt' => fmt_datetime(gmdate('Y-m-d H:i:s')),
            'autoPrint' => $request->queryStr('print') === '1',
        ], 'layouts/print');
    }

    public function create(Request $request): Response
    {
        return $this->view('jobs/form', [
            'title' => 'New Job',
            'job' => null,
            'action' => '/jobs',
            'cancelTo' => '/jobs',
            'submitLabel' => 'Create job',
            'editFinancials' => $this->jobs->canEditFinancials(),
        ] + $this->assignmentChoices(null));
    }

    public function store(Request $request): Response
    {
        $data = $this->validate(
            $request,
            JobRules::FORM_REQUIRED + JobRules::rules(null, $this->jobs->canEditFinancials(), false, false, $this->jobs->canAssign()),
            '/jobs/create',
            JobRules::labels(),
            [],
            $this->jobs->canEditFinancials() ? [\App\Services\JobService::class, 'withoutCalculated'] : null
        );
        if ($data instanceof Response) {
            return $data;
        }
        if (($taken = (new JobRepository())->findByNumberAnyState((string) $data['job_number'])) !== null) {
            return $this->redirectWithErrors($request, ['job_number' => [$this->duplicateMessage((string) $data['job_number'], $taken)]], '/jobs/create');
        }
        $note = null;
        if ($this->jobs->canAssign()) {
            $assignment = (new TripService())->resolveAssignment($data['foreman_id'] ?? null, $data['trip_id'] ?? null);
            if ($assignment['errors'] !== []) {
                return $this->redirectWithErrors($request, $assignment['errors'], '/jobs/create');
            }
            $data['foreman_id'] = $assignment['foreman_id'];
            $data['trip_id'] = $assignment['trip_id'];
            $note = $assignment['note'];
        }

        try {
            $id = $this->jobs->create($data);
        } catch (PDOException $e) {
            if ($this->isDuplicateJobNumber($e)) {
                return $this->redirectWithErrors($request, ['job_number' => [$this->duplicateMessage((string) $data['job_number'], null)]], '/jobs/create');
            }
            throw $e;
        }

        $this->flash('success', 'Job ' . $data['job_number'] . ' was created.' . ($note !== null ? ' ' . $note : ''));
        return $this->redirect('/jobs/' . $id);
    }

    public function edit(Request $request, int $id): Response
    {
        $job = $this->jobs->find($id);
        if ($job === null) {
            return ErrorPages::response(404);
        }

        return $this->view('jobs/form', [
            'title' => 'Edit Job ' . $job['job_number'],
            'job' => $job,
            'action' => '/jobs/' . $id,
            'cancelTo' => '/jobs/' . $id,
            'submitLabel' => 'Save changes',
            'editFinancials' => $this->jobs->canEditFinancials(),
        ] + $this->assignmentChoices($job));
    }

    public function update(Request $request, int $id): Response
    {
        $job = $this->jobs->find($id);
        if ($job === null) {
            return ErrorPages::response(404);
        }

        $editUrl = '/jobs/' . $id . '/edit';
        $data = $this->validate(
            $request,
            JobRules::FORM_REQUIRED + JobRules::rules($id, $this->jobs->canEditFinancials(), in_array($job['status'], ['staged', 'in_transit'], true), false, $this->jobs->canAssign()) + JobRules::dateRules((string) $job['status']),
            $editUrl,
            JobRules::labels(),
            [],
            $this->jobs->canEditFinancials() ? [\App\Services\JobService::class, 'withoutCalculated'] : null
        );
        if ($data instanceof Response) {
            return $data;
        }
        if (($taken = (new JobRepository())->findByNumberAnyState((string) $data['job_number'], $id)) !== null) {
            return $this->redirectWithErrors($request, ['job_number' => [$this->duplicateMessage((string) $data['job_number'], $taken)]], $editUrl);
        }
        // v1.52.0 (client): once a job is on an invoice its carrier cannot change (void the invoice first).
        $newCarrier = trim((string) ($data['carrier_name'] ?? ''));
        if (array_key_exists('carrier_name', $data) && \App\Services\InvoiceService::onePerJob() && mb_strtolower($newCarrier) !== mb_strtolower(trim((string) ($job['carrier_name'] ?? '')))) {
            $on = \App\Services\InvoiceService::openInvoicesOf((string) $job['job_number']);
            if ($on !== []) {
                return $this->redirectWithErrors($request, ['carrier_name' => ['This job is on ' . implode(', ', $on) . ', so its carrier cannot be changed. Void that invoice first.']], $editUrl);
            }
        }
        // A carrier picked or typed on a Stage / In Transit job: a new name is added to the list, so it is offered next time.
        if (in_array($job['status'], ['staged', 'in_transit'], true) && $newCarrier !== '') {
            $unchanged = mb_strtolower($newCarrier) === mb_strtolower((string) ($job['carrier_name'] ?? ''));
            if (\App\Services\CarrierList::required() && !$unchanged) {
                $listed = \App\Services\CarrierList::resolve($newCarrier);
                if ($listed === null) {
                    return $this->redirectWithErrors($request, ['carrier_name' => ['Enter a carrier name of up to ' . \App\Services\CarrierList::MAX_LENGTH . ' characters, without < or >.']], $editUrl);
                }
                $data['carrier_name'] = $listed; // the list's own spelling
            } elseif (($listed = \App\Services\CarrierList::find($newCarrier)) !== null) {
                $data['carrier_name'] = $listed;
            }
        }
        $note = null;
        if ($this->jobs->canAssign()) {
            $assignment = (new TripService())->resolveAssignment($data['foreman_id'] ?? null, $data['trip_id'] ?? null, $job);
            if ($assignment['errors'] !== []) {
                return $this->redirectWithErrors($request, $assignment['errors'], $editUrl);
            }
            $data['foreman_id'] = $assignment['foreman_id'];
            $data['trip_id'] = $assignment['trip_id'];
            $note = $assignment['note'];
        }
        if (($problems = JobRules::dateProblems($data)) !== []) {
            return $this->redirectWithErrors($request, $problems, $editUrl);
        }

        try {
            $result = $this->jobs->update($id, $data, $request->str('loaded_at'));
        } catch (PDOException $e) {
            if ($this->isDuplicateJobNumber($e)) {
                return $this->redirectWithErrors($request, ['job_number' => [$this->duplicateMessage((string) $data['job_number'], null)]], $editUrl);
            }
            throw $e;
        }

        if ($result['conflict']) {
            Session::flash('alert', [
                'type' => 'warning',
                'message' => 'Someone else changed this job while you were editing. Your entries are shown below; '
                    . 'review them and save again to overwrite.',
            ]);
            return $this->redirectWithErrors($request, [], $editUrl);
        }
        if (!$result['ok']) {
            return ErrorPages::response(404);
        }

        $this->flash('success', $result['changed'] === [] ? 'No changes were made.' : 'Job ' . $data['job_number'] . ' was updated.' . ($note !== null ? ' ' . $note : ''));
        return $this->redirect('/jobs/' . $id);
    }

    /** One endpoint for every status change; JobWorkflowService decides what is allowed. */
    public function changeStatus(Request $request, int $id): Response
    {
        $to = $request->str('to');
        $back = '/jobs/' . $id;
        $result = (new JobWorkflowService())->change($id, $to, $request->allPost());

        if ($result['ok']) {
            $label = (string) \App\Core\Config::get('statuses.statuses.' . $result['to'] . '.label', $result['to']);
            $on = $result['loaded_date'] ? ' Loaded date: ' . fmt_date($result['loaded_date']) . '.' : ($result['delivery_date'] ? ' Delivery date: ' . fmt_date($result['delivery_date']) . '.' : '');
            $this->flash('success', 'Job ' . $result['job_number'] . ' is now ' . $label . '.' . $on);
            return $this->redirect($back);
        }

        switch ($result['code']) {
            case 'not_found':
                return ErrorPages::response(404);
            case 'forbidden':
                return ErrorPages::response(403);
            case 'validation':
                Session::flash('open_modal', $to);
                return $this->redirectWithErrors($request, $result['errors'], $back);
            case 'conflict':
                $this->flash('warning', 'This job was just changed by someone else. Check its current status and try again.');
                return $this->redirect($back);
            default:
                $this->flash('danger', 'That status change is not allowed for this job.');
                return $this->redirect($back);
        }
    }

    /** Record a storage fee payment: the customer paid part of (or all of) the fee that is due. */
    /** v1.62.0: a customer payment on the job; it is added to Paid and the Balance due goes down. */
    public function addPayment(Request $request, int $id): Response
    {
        $result = \App\Services\JobPaymentService::record($id, $request->str('amount'), $request->str('paid_on'), $request->str('note'));
        if (($result['error'] ?? '') === 'not_found') {
            return ErrorPages::response(404);
        }
        if ($result['ok']) {
            $this->flash('success', 'Payment of ' . fmt_money($result['amount']) . ' recorded for job ' . $result['job_number'] . '. Balance due now: ' . fmt_money($result['balance']) . '.');
        } else {
            $this->flash('danger', (string) $result['error']);
        }
        return $this->redirect('/jobs/' . $id . '#payments');
    }

    /** Take back a customer payment recorded by mistake: it comes off Paid and the Balance due goes up again. */
    public function removePayment(Request $request, int $id, int $payment): Response
    {
        $result = \App\Services\JobPaymentService::remove($id, $payment);
        if (!$result['ok']) {
            return ErrorPages::response(404);
        }
        $this->flash('success', 'Payment of ' . fmt_money($result['amount']) . ' was removed from job ' . $result['job_number'] . '. Balance due now: ' . fmt_money($result['balance']) . '.');
        return $this->redirect('/jobs/' . $id . '#payments');
    }

    public function addStoragePayment(Request $request, int $id): Response
    {
        $result = \App\Services\StoragePaymentService::record($id, $request->str('amount'), $request->str('paid_on'), $request->str('note'));
        if (($result['error'] ?? '') === 'not_found') {
            return ErrorPages::response(404);
        }
        if ($result['ok']) {
            $this->flash('success', 'Storage payment of ' . fmt_money($result['amount']) . ' recorded for job ' . $result['job_number'] . '. Still due: ' . fmt_money($result['due']) . '.');
        } else {
            $this->flash('danger', (string) $result['error']);
        }
        return $this->redirect('/jobs/' . $id . '#storage');
    }

    /** Take back a storage payment that was recorded by mistake. */
    public function removeStoragePayment(Request $request, int $id, int $payment): Response
    {
        $result = \App\Services\StoragePaymentService::remove($id, $payment);
        if (!$result['ok']) {
            return ErrorPages::response(404);
        }
        $this->flash('success', 'Storage payment of ' . fmt_money($result['amount']) . ' was removed from job ' . $result['job_number'] . '.');
        return $this->redirect('/jobs/' . $id . '#storage');
    }

    public function destroy(Request $request, int $id): Response
    {
        $job = $this->jobs->find($id);
        if ($job === null || !$this->jobs->delete($id)) {
            return ErrorPages::response(404);
        }

        $this->flash('success', 'Job ' . $job['job_number'] . ' was moved to the trash. It can be restored from the Trash page.');
        return $this->redirect('/jobs');
    }

    public function trash(Request $request): Response
    {
        return $this->view('jobs/trash', [
            'title' => 'Trash',
            'jobs' => $this->jobs->trashed(),
        ]);
    }

    public function restore(Request $request, int $id): Response
    {
        $job = $this->jobs->findTrashed($id);
        if ($job === null || !$this->jobs->restore($id)) {
            return ErrorPages::response(404);
        }

        $this->flash('success', 'Job ' . $job['job_number'] . ' was restored.');
        return $this->redirect('/jobs/' . $id);
    }

    private function isDuplicateJobNumber(PDOException $e): bool
    {
        return (string) $e->getCode() === '23000' && str_contains($e->getMessage(), 'job_number');
    }

    /**
     * A Job Number belongs to exactly one job, ever. Says which job has it, and what to do instead: a deleted job is restored,
     * and another day for the same job is an entry on its trip, never a second job.
     *
     * @param array{id:int,job_number:string,deleted:bool}|null $taken
     */
    private function duplicateMessage(string $number, ?array $taken): string
    {
        if ($taken !== null && $taken['deleted']) {
            return 'Job # ' . $taken['job_number'] . ' already exists: it belongs to a deleted job in the Trash. Restore that job from the Trash page, or use a different Job #.';
        }
        return 'Job # ' . ($taken['job_number'] ?? $number) . ' already exists. A Job # can only be used for one job, so a second job with the same number cannot be created. To record another day for the same job, add an entry to its trip instead.';
    }

    /**
     * What the job form needs to offer the Foreman and Trip choices (only for people who may manage trips).
     *
     * @param array<string,mixed>|null $job
     * @return array{canAssign:bool,foremen:array<int,array<string,mixed>>,trips:array<int,array<string,mixed>>}
     */
    private function assignmentChoices(?array $job): array
    {
        if (!$this->jobs->canAssign()) {
            return ['canAssign' => false, 'foremen' => [], 'trips' => [], 'brokers' => \App\Services\CompanyService::brokerChoices()];
        }
        $trips = new TripService();
        return [
            'canAssign' => true,
            'brokers' => \App\Services\CompanyService::brokerChoices(),
            'foremen' => $trips->foremanOptions(isset($job['foreman_id']) ? (int) $job['foreman_id'] : null),
            'trips' => $trips->tripOptions(isset($job['trip_id']) ? (int) $job['trip_id'] : null),
        ];
    }
}
