<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\UserService;

/**
 * Admin kullanici yonetimi.
 *
 * Tum metotlar admin rolu ile korunur; SQL ve validation UserService'tedir.
 * Hard delete yoktur — kullanici pasife alinarak devre disi birakilir.
 */
class AdminUserController
{
    /** @var UserService */
    private $users;

    public function __construct()
    {
        $this->users = new UserService();
    }

    public function index(Request $request): void
    {
        RoleMiddleware::admin();

        $filters = [
            'role' => (string) $request->input('role', ''),
            'status' => (string) $request->input('status', ''),
            'q' => (string) $request->input('q', ''),
        ];

        View::render('admin.users.index', [
            'title' => t('Kullanıcılar'),
            'back' => '/dashboard',
            'users' => $this->users->search($filters),
            'filters' => $filters,
            'counts' => $this->users->counts(),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function create(Request $request): void
    {
        RoleMiddleware::admin();

        View::render('admin.users.create', [
            'title' => t('Yeni Kullanıcı'),
            'back' => '/admin/users',
            'csrf' => Csrf::token(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function store(Request $request): void
    {
        RoleMiddleware::admin();
        Csrf::requireValid($request);

        $input = $request->all();

        if ($this->users->create($input) === null) {
            Flash::withInput($this->users->errors(), $input);
            redirect(url('/admin/users/create'));
        }

        Flash::success(t('Kullanıcı oluşturuldu.'));
        redirect(url('/admin/users'));
    }

    public function edit(Request $request, array $params): void
    {
        RoleMiddleware::admin();

        $user = $this->users->findWithProfile((int) ($params['id'] ?? 0));

        if (!$user) {
            $this->notFound();
        }

        View::render('admin.users.edit', [
            'title' => t('Kullanıcıyı Düzenle'),
            'back' => '/admin/users',
            'csrf' => Csrf::token(),
            'user' => $user,
            'isSelf' => (int) $user['id'] === Auth::id(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function update(Request $request, array $params): void
    {
        RoleMiddleware::admin();
        Csrf::requireValid($request);

        $userId = (int) ($params['id'] ?? 0);

        if (!$this->users->find($userId)) {
            $this->notFound();
        }

        $input = $request->all();

        if (!$this->users->update($userId, $input, (int) Auth::id())) {
            Flash::withInput($this->users->errors(), $input);
            redirect(url('/admin/users/' . $userId . '/edit'));
        }

        Flash::success(t('Kullanıcı güncellendi.'));
        redirect(url('/admin/users'));
    }

    private function notFound(): void
    {
        http_response_code(404);
        View::render('errors.404', [], 'app');
        exit;
    }
}
