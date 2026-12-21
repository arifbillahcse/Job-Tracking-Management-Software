<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\ExportController;
use App\Controllers\ForemanController;
use App\Controllers\ImportController;
use App\Controllers\JobController;
use App\Controllers\JobCalendarController;
use App\Controllers\CarrierController;
use App\Controllers\CompanyController;
use App\Controllers\DriverController;
use App\Controllers\InvoiceController;
use App\Controllers\JobStatementController;
use App\Controllers\JobListController;
use App\Controllers\RoleController;
use App\Controllers\SettingsController;
use App\Controllers\TripController;
use App\Controllers\UserController;
use App\Core\Router;
use App\Middleware\GuestMiddleware;

/**
 * Every route must declare who may reach it: ->public(), ->authOnly() or ->can('permission.key').
 * The router refuses to run a route without one (deny by default).
 */
return static function (Router $router): void {
    $router->get('/', [DashboardController::class, 'home'])->public()->name('home');

    $router->group(['middleware' => [GuestMiddleware::class]], static function (Router $r): void {
        $r->get('/login', [AuthController::class, 'showLogin'])->public()->name('login');
        $r->post('/login', [AuthController::class, 'login'])->public()->name('login.attempt');
    });

    $router->post('/logout', [AuthController::class, 'logout'])->authOnly()->name('logout');

    $router->get('/dashboard', [DashboardController::class, 'index'])->can('dashboard.view')->name('dashboard');

    // /jobs/create and /jobs/trash are literal paths; {id:int} only ever matches digits, so there is no clash.
    $router->get('/jobs', [JobListController::class, 'all'])->can('jobs.view')->name('jobs');
    $router->get('/jobs/calendar', [JobCalendarController::class, 'index'])->can('jobs.view')->name('jobs.calendar');
    $router->get('/jobs/statement', [JobStatementController::class, 'index'])->can('jobs.view_financials')->name('jobs.statement');
    // Notice Board (v1.73.0): the Notices page (notices.manage) and "Got it" on an urgent banner (anyone who sees the dashboard).
    $router->get('/notices', [\App\Controllers\NoticeController::class, 'index'])->can('notices.manage')->name('notices');
    $router->get('/notices/create', [\App\Controllers\NoticeController::class, 'create'])->can('notices.manage')->name('notices.create');
    $router->post('/notices', [\App\Controllers\NoticeController::class, 'store'])->can('notices.manage')->name('notices.store');
    $router->get('/notices/{id:int}/edit', [\App\Controllers\NoticeController::class, 'edit'])->can('notices.manage')->name('notices.edit');
    $router->post('/notices/{id:int}', [\App\Controllers\NoticeController::class, 'update'])->can('notices.manage')->name('notices.update');
    $router->post('/notices/{id:int}/archive', [\App\Controllers\NoticeController::class, 'archive'])->can('notices.manage')->name('notices.archive');
    $router->post('/notices/{id:int}/restore', [\App\Controllers\NoticeController::class, 'restore'])->can('notices.manage')->name('notices.restore');
    $router->post('/notices/{id:int}/dismiss', [\App\Controllers\NoticeController::class, 'dismiss'])->can('dashboard.view')->name('notices.dismiss');
    // Carriers (v1.30.0): the carrier companies and the list the Carrier box offers.
    $router->get('/customers', [\App\Controllers\CustomerController::class, 'show'])->can('jobs.view')->name('customers');
    $router->get('/carriers', [CarrierController::class, 'index'])->can('carriers.manage')->name('carriers');
    $router->get('/carriers/create', [CarrierController::class, 'create'])->can('carriers.manage')->name('carriers.create');
    $router->post('/carriers', [CarrierController::class, 'store'])->can('carriers.manage')->name('carriers.store');
    $router->get('/carriers/{id:int}/edit', [CarrierController::class, 'edit'])->can('carriers.manage')->name('carriers.edit');
    $router->post('/carriers/{id:int}', [CarrierController::class, 'update'])->can('carriers.manage')->name('carriers.update');
    $router->post('/carriers/{id:int}/delete', [CarrierController::class, 'destroy'])->can('carriers.manage')->name('carriers.delete');

    // Companies (v1.18.0) are one list with the carriers since v1.43.0: the old addresses open the Carriers / Companies page.
    $router->get('/companies', [CompanyController::class, 'index'])->can('carriers.manage')->name('companies');
    $router->get('/companies/create', [CompanyController::class, 'create'])->can('carriers.manage')->name('companies.create');
    $router->get('/companies/{id:int}/edit', [CompanyController::class, 'edit'])->can('carriers.manage')->name('companies.edit');
    // Drivers (v1.19.0): /drivers/create is a literal path; {id:int} only matches digits.
    $router->get('/drivers', [DriverController::class, 'index'])->can('drivers.manage')->name('drivers');
    $router->get('/drivers/create', [DriverController::class, 'create'])->can('drivers.manage')->name('drivers.create');
    $router->post('/drivers', [DriverController::class, 'store'])->can('drivers.manage')->name('drivers.store');
    $router->get('/drivers/{id:int}/edit', [DriverController::class, 'edit'])->can('drivers.manage')->name('drivers.edit');
    $router->post('/drivers/{id:int}', [DriverController::class, 'update'])->can('drivers.manage')->name('drivers.update');
    $router->post('/drivers/{id:int}/delete', [DriverController::class, 'destroy'])->can('drivers.manage')->name('drivers.delete');
    // Saved invoices (v1.16.0).
    $router->get('/invoices', [InvoiceController::class, 'index'])->can('invoices.view')->name('invoices');
    $router->post('/invoices', [InvoiceController::class, 'store'])->can('invoices.manage')->name('invoices.store');
    $router->get('/invoices/driver', [InvoiceController::class, 'driverList'])->can('invoices.view')->name('invoices.driver');
    $router->get('/invoices/company', [InvoiceController::class, 'companyList'])->can('invoices.view')->name('invoices.company');
    $router->get('/invoices/add-job', [InvoiceController::class, 'addJob'])->can('invoices.manage')->name('invoices.add_job');
    $router->get('/invoices/job-lookup', [InvoiceController::class, 'jobLookup'])->can('invoices.manage')->name('invoices.job_lookup');
    $router->get('/invoices/new', [InvoiceController::class, 'create'])->can('invoices.manage')->name('invoices.new');
    $router->post('/invoices/new', [InvoiceController::class, 'storeTyped'])->can('invoices.manage')->name('invoices.new.store');
    $router->get('/invoices/export', [InvoiceController::class, 'export'])->can('invoices.view')->name('invoices.export');
    $router->get('/invoices/{id:int}', [InvoiceController::class, 'show'])->can('invoices.view')->name('invoices.show');
    $router->post('/invoices/{id:int}', [InvoiceController::class, 'update'])->can('invoices.manage')->name('invoices.update');
    $router->get('/invoices/{id:int}/edit', [InvoiceController::class, 'edit'])->can('invoices.manage')->name('invoices.edit');
    $router->post('/invoices/{id:int}/lines', [InvoiceController::class, 'saveLines'])->can('invoices.manage')->name('invoices.lines');
    $router->post('/invoices/{id:int}/company-invoices', [InvoiceController::class, 'companies'])->can('invoices.manage')->name('invoices.companies');
    $router->post('/invoices/{id:int}/payments', [InvoiceController::class, 'addPayment'])->can('invoices.manage')->name('invoices.payments.add');
    $router->post('/invoices/{id:int}/payments/{payment:int}/delete', [InvoiceController::class, 'removePayment'])->can('invoices.manage')->name('invoices.payments.remove');
    $router->post('/invoices/{id:int}/paid', [InvoiceController::class, 'paid'])->can('invoices.manage')->name('invoices.paid');
    $router->post('/invoices/{id:int}/open', [InvoiceController::class, 'open'])->can('invoices.manage')->name('invoices.open');
    $router->post('/invoices/{id:int}/void', [InvoiceController::class, 'void'])->can('invoices.manage')->name('invoices.void');
    $router->get('/jobs/booked', [JobListController::class, 'booked'])->can('jobs.view')->name('jobs.booked');
    $router->get('/jobs/future', [JobListController::class, 'future'])->can('jobs.view')->name('jobs.future');
    $router->get('/jobs/ready', [JobListController::class, 'ready'])->can('jobs.view')->name('jobs.ready');
    $router->get('/jobs/more-than-30', [JobListController::class, 'later'])->can('jobs.view')->name('jobs.later');
    $router->get('/jobs/in-storage', [JobListController::class, 'storage'])->can('jobs.view')->name('jobs.storage');
    $router->get('/jobs/stage', [JobListController::class, 'stage'])->can('jobs.view')->name('jobs.stage');
    $router->get('/jobs/in-transit', [JobListController::class, 'transit'])->can('jobs.view')->name('jobs.transit');
    $router->get('/jobs/delivered', [JobListController::class, 'delivered'])->can('jobs.view')->name('jobs.delivered');
    $router->get('/jobs/create', [JobController::class, 'create'])->can('jobs.create')->name('jobs.create');
    $router->post('/jobs', [JobController::class, 'store'])->can('jobs.create')->name('jobs.store');
    $router->get('/jobs/trash', [JobController::class, 'trash'])->can('jobs.delete')->name('jobs.trash');
    // Import and export. /jobs/import and /jobs/export/... are literal paths; {id:int} only matches digits.
    $router->get('/jobs/import', [ImportController::class, 'index'])->can('jobs.import')->name('import');
    $router->post('/jobs/import', [ImportController::class, 'upload'])->can('jobs.import')->name('import.upload');
    $router->get('/jobs/import/template/{format}', [ImportController::class, 'template'])->can('jobs.import')->name('import.template');
    $router->get('/jobs/import/{id:int}', [ImportController::class, 'show'])->can('jobs.import')->name('import.show');
    $router->post('/jobs/import/{id:int}/commit', [ImportController::class, 'commit'])->can('jobs.import')->name('import.commit');
    $router->post('/jobs/import/{id:int}/cancel', [ImportController::class, 'cancel'])->can('jobs.import')->name('import.cancel');
    $router->get('/jobs/import/{id:int}/problems', [ImportController::class, 'errors'])->can('jobs.import')->name('import.problems');
    $router->get('/jobs/export/{bucket}', [ExportController::class, 'export'])->can('jobs.export')->name('export');

    $router->get('/jobs/{id:int}', [JobController::class, 'show'])->can('jobs.view')->name('jobs.show');
    $router->get('/jobs/{id:int}/edit', [JobController::class, 'edit'])->can('jobs.edit')->name('jobs.edit');
    $router->get('/jobs/{id:int}/storage-label', [JobController::class, 'storageLabel'])->can('jobs.view')->name('jobs.storage_label'); // v1.80.0: A4 storage label
    $router->get('/jobs/{id:int}/slip', [JobController::class, 'slip'])->can('jobs.view')->name('jobs.slip'); // v1.81.0: moving order slip
    $router->post('/jobs/{id:int}', [JobController::class, 'update'])->can('jobs.edit')->name('jobs.update');
    // Coarse gate only: JobWorkflowService checks the permission of the specific transition (jobs.status or jobs.reopen).
    $router->post('/jobs/{id:int}/status', [JobController::class, 'changeStatus'])->can('jobs.view')->name('jobs.status');
    $router->post('/jobs/{id:int}/payments', [JobController::class, 'addPayment'])->can('jobs.edit_financials')->name('jobs.payments.add');
    $router->post('/jobs/{id:int}/payments/{payment:int}/delete', [JobController::class, 'removePayment'])->can('jobs.edit_financials')->name('jobs.payments.remove');
    $router->post('/jobs/{id:int}/storage-payments', [JobController::class, 'addStoragePayment'])->can('jobs.edit_financials')->name('jobs.storage.pay');
    $router->post('/jobs/{id:int}/storage-payments/{payment:int}/delete', [JobController::class, 'removeStoragePayment'])->can('jobs.edit_financials')->name('jobs.storage.unpay');
    $router->post('/jobs/{id:int}/delete', [JobController::class, 'destroy'])->can('jobs.delete')->name('jobs.delete');
    $router->post('/jobs/{id:int}/restore', [JobController::class, 'restore'])->can('jobs.delete')->name('jobs.restore');

    // Foreman trips and foremen (/trips/create is a literal path; {id:int} only matches digits).
    $router->get('/trips', [TripController::class, 'index'])->can('trips.view')->name('trips');
    $router->get('/trips/create', [TripController::class, 'create'])->can('trips.manage')->name('trips.create');
    $router->post('/trips', [TripController::class, 'store'])->can('trips.manage')->name('trips.store');
    $router->get('/trips/report', [TripController::class, 'report'])->can('trips.view')->name('trips.report');
    $router->get('/trips/report/export', [TripController::class, 'exportReport'])->can('trips.export')->name('trips.report.export');
    $router->get('/trips/export', [TripController::class, 'export'])->can('trips.export')->name('trips.export');
    $router->get('/trips/{id:int}', [TripController::class, 'show'])->can('trips.view')->name('trips.show');
    $router->get('/trips/{id:int}/edit', [TripController::class, 'edit'])->can('trips.manage')->name('trips.edit');
    $router->post('/trips/{id:int}', [TripController::class, 'update'])->can('trips.manage')->name('trips.update');
    $router->post('/trips/{id:int}/jobs', [TripController::class, 'addJobToTrip'])->can('trips.manage')->name('trips.jobs.add');
    $router->post('/trips/{id:int}/entries/{entry:int}/delete', [TripController::class, 'removeEntry'])->can('trips.manage')->name('trips.entries.remove');
    $router->post('/trips/{id:int}/jobs/{job:int}/remove', [TripController::class, 'removeJob'])->can('trips.manage')->name('trips.jobs.remove');
    $router->post('/trips/{id:int}/jobs/{job:int}/move', [TripController::class, 'moveJob'])->can('trips.manage')->name('trips.jobs.move');
    $router->post('/trips/{id:int}/delete', [TripController::class, 'destroy'])->can('trips.manage')->name('trips.delete');
    $router->post('/jobs/{id:int}/trip', [TripController::class, 'addJob'])->can('trips.manage')->name('jobs.addtrip');
    $router->get('/foremen', [ForemanController::class, 'index'])->can('foremen.manage')->name('foremen');
    $router->get('/foremen/create', [ForemanController::class, 'create'])->can('foremen.manage')->name('foremen.create');
    $router->post('/foremen', [ForemanController::class, 'store'])->can('foremen.manage')->name('foremen.store');
    $router->get('/foremen/{id:int}/edit', [ForemanController::class, 'edit'])->can('foremen.manage')->name('foremen.edit');
    $router->post('/foremen/{id:int}', [ForemanController::class, 'update'])->can('foremen.manage')->name('foremen.update');
    $router->post('/foremen/{id:int}/toggle', [ForemanController::class, 'toggle'])->can('foremen.manage')->name('foremen.toggle');

    // User administration. The services add finer rules (only manage users whose permissions you hold, never remove the last administrator).
    $router->get('/users', [UserController::class, 'index'])->can('users.manage')->name('users');
    $router->get('/users/create', [UserController::class, 'create'])->can('users.manage')->name('users.create');
    $router->post('/users', [UserController::class, 'store'])->can('users.manage')->name('users.store');
    $router->get('/users/{id:int}/edit', [UserController::class, 'edit'])->can('users.manage')->name('users.edit');
    $router->post('/users/{id:int}', [UserController::class, 'update'])->can('users.manage')->name('users.update');
    $router->post('/users/{id:int}/activate', [UserController::class, 'activate'])->can('users.manage')->name('users.activate');
    $router->post('/users/{id:int}/deactivate', [UserController::class, 'deactivate'])->can('users.manage')->name('users.deactivate');
    $router->post('/users/{id:int}/reset-password', [UserController::class, 'resetPassword'])->can('users.manage')->name('users.reset');
    $router->post('/users/{id:int}/unlock', [UserController::class, 'unlock'])->can('users.manage')->name('users.unlock');
    $router->post('/users/{id:int}/delete', [UserController::class, 'destroy'])->can('users.manage')->name('users.delete');

    // Roles and the permission matrix (/roles/matrix is a literal path; {id:int} only matches digits).
    $router->get('/roles', [RoleController::class, 'index'])->can('roles.manage')->name('roles');
    $router->get('/roles/create', [RoleController::class, 'create'])->can('roles.manage')->name('roles.create');
    $router->post('/roles', [RoleController::class, 'store'])->can('roles.manage')->name('roles.store');
    $router->get('/roles/matrix', [RoleController::class, 'matrix'])->can('roles.manage')->name('roles.matrix');
    $router->post('/roles/matrix', [RoleController::class, 'saveMatrix'])->can('roles.manage')->name('roles.matrix.save');
    $router->get('/roles/{id:int}/edit', [RoleController::class, 'edit'])->can('roles.manage')->name('roles.edit');
    $router->post('/roles/{id:int}', [RoleController::class, 'update'])->can('roles.manage')->name('roles.update');
    $router->post('/roles/{id:int}/delete', [RoleController::class, 'destroy'])->can('roles.manage')->name('roles.delete');

    $router->get('/account', [AccountController::class, 'show'])->authOnly()->name('account');
    $router->post('/account/profile', [AccountController::class, 'updateProfile'])->authOnly()->name('account.profile');
    $router->post('/account/password', [AccountController::class, 'updatePassword'])->authOnly()->name('account.password');
    $router->post('/account/devices', [AccountController::class, 'forgetDevices'])->authOnly()->name('account.devices');

    // Phase 7: read-only audit trail and application settings.
    $router->get('/audit', [AuditController::class, 'index'])->can('audit.view')->name('audit');
    $router->get('/audit/{id:int}', [AuditController::class, 'show'])->can('audit.view')->name('audit.show');
    $router->get('/settings', [SettingsController::class, 'edit'])->can('settings.manage')->name('settings');
    $router->post('/settings', [SettingsController::class, 'update'])->can('settings.manage')->name('settings.update');
    $router->post('/settings/logo', [SettingsController::class, 'logoUpload'])->can('settings.manage')->name('settings.logo');
    $router->post('/settings/logo/remove', [SettingsController::class, 'logoRemove'])->can('settings.manage')->name('settings.logo.remove');
    $router->get('/whats-new', [SettingsController::class, 'whatsNew'])->can('settings.manage')->name('whats_new');
    $router->get('/company-logo', [SettingsController::class, 'logo'])->authOnly()->name('company.logo');
    // The storage fee rules alone, for people who may change the rate but not the other settings.
    $router->get('/settings/storage-fee', [SettingsController::class, 'storageEdit'])->can('settings.storage_fee')->name('settings.storage');
    $router->post('/settings/storage-fee', [SettingsController::class, 'storageUpdate'])->can('settings.storage_fee')->name('settings.storage.update');
};
