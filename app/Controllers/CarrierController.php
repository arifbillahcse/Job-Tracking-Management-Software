<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\ErrorPages;
use App\Core\Request;
use App\Core\Response;
use App\Services\CarrierService;

/**
 * Carriers (carriers.manage): the carrier companies with their phone, address, DOT and MC number; also the list the Carrier box offers. See CarrierService.
 */
final class CarrierController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim($request->queryStr('q'));
        return $this->view('carriers/index', [
            'title' => 'Carriers / Companies',
            'q' => $q,
            'carriers' => CarrierService::search($q),
            'unlinked' => $q === '' ? CarrierService::unlinked() : [],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->view('carriers/form', ['title' => 'New Carrier / Company', 'carrier' => null, 'action' => '/carriers', 'prefill' => \App\Services\CompanyService::clean($request->queryStr('name')), 'jobCount' => 0]);
    }

    public function store(Request $request): Response
    {
        $result = CarrierService::save(null, $this->input($request), false);
        if (!$result['ok']) {
            return $this->redirectWithErrors($request, array_map(static fn (string $m): array => [$m], $result['errors']), '/carriers/create');
        }
        $this->flash('success', 'Carrier ' . \App\Services\CompanyService::clean($request->str('name')) . ' was added.');
        return $this->redirect('/carriers');
    }

    public function edit(Request $request, int $id): Response
    {
        $carrier = CarrierService::find($id);
        if ($carrier === null) {
            return ErrorPages::response(404);
        }
        return $this->view('carriers/form', [
            'title' => 'Edit Carrier / Company', 'carrier' => $carrier, 'action' => '/carriers/' . $id, 'prefill' => '',
            'jobCount' => CarrierService::jobCount((string) $carrier['name']),
        ]);
    }

    public function update(Request $request, int $id): Response
    {
        $result = CarrierService::save($id, $this->input($request), $request->str('rename_jobs') === '1');
        if (($result['errors']['name'] ?? '') === 'not_found') {
            return ErrorPages::response(404);
        }
        if (!$result['ok']) {
            return $this->redirectWithErrors($request, array_map(static fn (string $m): array => [$m], $result['errors']), '/carriers/' . $id . '/edit');
        }
        $jobs = (int) ($result['jobs'] ?? 0);
        $this->flash('success', 'Carrier ' . \App\Services\CompanyService::clean($request->str('name')) . ' was updated.' . ($jobs > 0 ? ' The carrier was changed on ' . $jobs . ' job' . ($jobs === 1 ? '' : 's') . '.' : ''));
        return $this->redirect('/carriers');
    }

    public function destroy(Request $request, int $id): Response
    {
        $carrier = CarrierService::find($id);
        if ($carrier === null) {
            return ErrorPages::response(404);
        }
        CarrierService::delete($id);
        $this->flash('success', 'The carrier ' . $carrier['name'] . ' was removed from the list. Its jobs and invoices keep the carrier name.');
        return $this->redirect('/carriers');
    }

    /** @return array<string,mixed> */
    private function input(Request $request): array
    {
        $data = ['name' => $request->str('name')];
        foreach (array_keys(CarrierService::FIELDS) as $key) {
            $data[$key] = $request->str($key);
        }
        return $data;
    }
}
