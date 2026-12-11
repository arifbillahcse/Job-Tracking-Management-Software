<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\ErrorPages;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\CompanyLogo;
use App\Services\SettingsService;
use DateTimeZone;

/**
 * Application settings (settings.manage). Values are validated by SettingsService; every change is audited.
 */
final class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return $this->view('settings/edit', [
            'title' => 'Settings',
            'values' => SettingsService::editable(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'pageSizes' => SettingsService::PAGE_SIZES,
        ]);
    }

    public function update(Request $request): Response
    {
        $result = SettingsService::validate($request->allPost());
        if ($result['errors'] !== []) {
            return $this->redirectWithErrors($request, array_map(static fn (string $m): array => [$m], $result['errors']), '/settings');
        }

        $changes = SettingsService::update($result['values']);
        if ($changes['new'] === []) {
            $this->flash('info', 'Nothing changed.');
        } else {
            $this->flash('success', 'Settings saved. ' . ((isset($changes['new']['ready_threshold_days']) || isset($changes['new']['section_basis'])) ? 'Jobs have been re-sorted into their sections using the new rule.' : ''));
        }
        return $this->redirect('/settings');
    }

    /** v1.66.0 (temporary): the changelog for administrators, until the date in Settings. */
    public function whatsNew(Request $request): Response
    {
        if (!\App\Services\ChangelogService::enabled()) {
            return ErrorPages::response(404);
        }
        return $this->view('settings/whats_new', [
            'title' => "What's new",
            'versions' => \App\Services\ChangelogService::versions(),
            'until' => \App\Services\ChangelogService::until(),
        ]);
    }

    /** The logo picture, for signed-in users (statements and invoices show it). */
    public function logo(Request $request): Response
    {
        $file = CompanyLogo::path();
        if ($file === null) {
            return ErrorPages::response(404);
        }
        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => CompanyLogo::mime($file),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function logoUpload(Request $request): Response
    {
        $result = CompanyLogo::store($request->file('logo'));
        $result['ok'] ? $this->flash('success', 'Logo saved. It now prints on statements and invoices.') : $this->flash('danger', $result['error'] ?? 'The logo could not be saved.');
        return $this->redirect('/settings');
    }

    public function logoRemove(Request $request): Response
    {
        if (CompanyLogo::remove()) {
            AuditService::record('logo_removed', 'settings', null, [], []);
            $this->flash('success', 'Logo removed.');
        } else {
            $this->flash('info', 'There was no uploaded logo.');
        }
        return $this->redirect('/settings');
    }

    public function storageEdit(Request $request): Response
    {
        return $this->view('settings/storage', ['title' => 'Storage fee', 'values' => SettingsService::editable()]);
    }

    /** Only the storage fee keys are read; anything else in the request is ignored. */
    public function storageUpdate(Request $request): Response
    {
        $result = SettingsService::validate($request->allPost() + SettingsService::editable());
        $errors = array_intersect_key($result['errors'], array_flip(SettingsService::STORAGE_KEYS));
        if ($errors !== []) {
            return $this->redirectWithErrors($request, array_map(static fn (string $m): array => [$m], $errors), '/settings/storage-fee');
        }

        $changes = SettingsService::update(array_intersect_key($result['values'], array_flip(SettingsService::STORAGE_KEYS)));
        $this->flash($changes['new'] === [] ? 'info' : 'success', $changes['new'] === [] ? 'Nothing changed.' : 'Storage fee settings saved. Open jobs have been re-calculated.');
        return $this->redirect('/settings/storage-fee');
    }
}
