<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\ErrorPages;
use App\Core\Request;
use App\Core\Response;
use App\Services\NoticeService;

/**
 * The Notice Board (v1.73.0): the Notices page for people with notices.manage, and "Got it" on an urgent banner for everyone.
 * The notices themselves are shown on the dashboard (views/dashboard/index.php) and the banner on every page (layouts/main.php).
 */
final class NoticeController extends Controller
{
    public function index(Request $request): Response
    {
        $view = $request->queryStr('show');
        $view = isset(NoticeService::VIEWS[$view]) ? $view : 'live';
        return $this->view('notices/index', [
            'title' => 'Notices',
            'show' => $view,
            'notices' => NoticeService::list($view),
            'counts' => NoticeService::counts(),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->view('notices/form', ['title' => 'New Notice', 'notice' => null, 'action' => '/notices']);
    }

    public function store(Request $request): Response
    {
        $result = NoticeService::save(null, $this->input($request));
        if (!$result['ok']) {
            return $this->redirectWithErrors($request, $result['errors'], '/notices/create');
        }
        $this->flash('success', 'The notice was posted on the Notice Board.');
        return $this->redirect('/notices');
    }

    public function edit(Request $request, int $id): Response
    {
        $notice = NoticeService::find($id);
        if ($notice === null) {
            return ErrorPages::response(404);
        }
        return $this->view('notices/form', ['title' => 'Edit Notice', 'notice' => $notice, 'action' => '/notices/' . $id]);
    }

    public function update(Request $request, int $id): Response
    {
        $result = NoticeService::save($id, $this->input($request));
        if (($result['errors']['notice'][0] ?? '') === 'not_found') {
            return ErrorPages::response(404);
        }
        if (!$result['ok']) {
            return $this->redirectWithErrors($request, $result['errors'], '/notices/' . $id . '/edit');
        }
        $this->flash('success', 'The notice was updated.');
        return $this->redirect('/notices');
    }

    public function archive(Request $request, int $id): Response
    {
        if (NoticeService::find($id) === null) {
            return ErrorPages::response(404);
        }
        NoticeService::archive($id);
        $this->flash('success', 'The notice was archived. It is kept under Archived and can be restored.');
        return $this->redirect('/notices');
    }

    public function restore(Request $request, int $id): Response
    {
        if (NoticeService::find($id) === null) {
            return ErrorPages::response(404);
        }
        NoticeService::restore($id);
        $this->flash('success', 'The notice was restored.');
        return $this->redirect('/notices');
    }

    /** "Got it" on an urgent banner: hidden for this person only; back to the page they were on. */
    public function dismiss(Request $request, int $id): Response
    {
        if (!NoticeService::dismiss($id, (int) Auth::id())) {
            return ErrorPages::response(404);
        }
        $back = $request->str('back');
        return $this->redirect(preg_match('~^/(?!/)[A-Za-z0-9/_\-.?=&%+]*$~', $back) === 1 ? $back : '/dashboard');
    }

    /** @return array<string,mixed> */
    private function input(Request $request): array
    {
        return [
            'title' => $request->str('title'),
            'message' => $request->str('message'),
            'priority' => $request->str('priority'),
            'show_until' => $request->str('show_until'),
            'pinned' => $request->str('pinned') === '1',
        ];
    }
}
