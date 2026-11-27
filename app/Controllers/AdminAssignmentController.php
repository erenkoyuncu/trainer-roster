<?php

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\AssignmentService;
use App\Services\UserService;

/**
 * Trainer -> member atama yonetimi (yalniz admin).
 */
class AdminAssignmentController
{
    /** @var AssignmentService */
    private $assignments;

    /** @var UserService */
    private $users;

    public function __construct()
    {
        $this->assignments = new AssignmentService();
        $this->users = new UserService();
    }

    public function index(Request $request): void
    {
        RoleMiddleware::admin();

        View::render('admin.assignments.index', [
            'title' => t('Eğitmen Atamaları'),
            'back' => '/dashboard',
            'csrf' => Csrf::token(),
            'assignments' => $this->assignments->all(),
            'trainers' => $this->users->listByRole('trainer'),
            'members' => $this->users->listByRole('member'),
            'today' => business_today(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function store(Request $request): void
    {
        RoleMiddleware::admin();
        Csrf::requireValid($request);

        $input = $request->all();

        if (!$this->assignments->assign($input)) {
            Flash::withInput($this->assignments->errors(), $input);
            redirect(url('/admin/assignments'));
        }

        Flash::success(
            $this->assignments->updatedExisting()
                ? t('Bu eğitmen–üye ilişkisi zaten vardı; mevcut atama güncellendi.')
                : t('Atama oluşturuldu.')
        );

        redirect(url('/admin/assignments'));
    }

    public function updateStatus(Request $request, array $params): void
    {
        RoleMiddleware::admin();
        Csrf::requireValid($request);

        $assignmentId = (int) ($params['id'] ?? 0);
        $status = (string) $request->input('status', '');

        if (!$this->assignments->setStatus($assignmentId, $status)) {
            $errors = $this->assignments->errors();
            Flash::error(reset($errors) ?: t('Atama durumu güncellenemedi.'));
        } else {
            Flash::success($status === 'active' ? t('Atama aktifleştirildi.') : t('Atama pasife alındı.'));
        }

        redirect(url('/admin/assignments'));
    }
}
