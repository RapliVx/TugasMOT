<?php

namespace App\Controllers\Api;

use App\Libraries\QueryFilters;
use App\Libraries\UserRules;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Throwable;

class AdminUserApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        $search = QueryFilters::search($this->request->getGet('search')) ?? '';
        $role = QueryFilters::enum($this->request->getGet('role'), UserRules::ROLES);
        $active = QueryFilters::flag($this->request->getGet('active'));

        $rows = (new UserModel())->listForAdmin($search, $role, $active);
        $users = array_map(fn (array $row): array => $this->serializeUser($row), $rows);

        $counts = ['all' => count($users), 'teacher' => 0, 'supervisor' => 0, 'student' => 0, 'inactive' => 0];
        foreach ($users as $user) {
            $counts[$user['role']] = ($counts[$user['role']] ?? 0) + 1;
            if (! $user['is_active']) {
                $counts['inactive']++;
            }
        }

        return $this->jsonOk([
            'users'  => $users,
            'counts' => $counts,
            'teachers' => Database::connect()->table('users')->select('id,name')->where('role','teacher')->where('is_active',1)->orderBy('name')->get()->getResultArray(),
            'supervisors' => Database::connect()->table('users')->select('id,name')->where('role','supervisor')->where('is_active',1)->orderBy('name')->get()->getResultArray(),
            'filters'=> ['search' => $search, 'role' => $role ?? '', 'active' => $active === null ? '' : (string) $active],
        ]);
    }

    public function show(int $id): ResponseInterface
    {
        $row = (new UserModel())->findWithStats($id);
        if ($row === null) {
            return $this->jsonError('Akun tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        return $this->jsonOk(['user' => $this->serializeUser($row)]);
    }

    public function store(): ResponseInterface
    {
        $payload = [
            'name'      => $this->inputValue('name', ''),
            'username'  => $this->inputValue('username', ''),
            'email'     => $this->inputValue('email', ''),
            'role'      => $this->inputValue('role', 'student'),
            'is_active' => $this->inputValue('is_active', '1'),
            'password'  => $this->inputValue('password', ''),
            'teacher_id' => $this->inputValue('teacher_id', ''),
            'supervisor_id' => $this->inputValue('supervisor_id', ''),
            'is_coordinator' => $this->inputValue('is_coordinator', 0),
        ];

        $result = UserRules::validate($payload, true);
        $errors = $result['errors'];
        $data = $result['data'];
        foreach (['teacher_id' => 'teacher', 'supervisor_id' => 'supervisor'] as $field => $requiredRole) {
            if ($data[$field] !== null && Database::connect()->table('users')->where('id', $data[$field])->where('role', $requiredRole)->where('is_active', 1)->countAllResults() !== 1) {
                $errors[$field] = 'Pilih pembimbing aktif dengan peran yang sesuai.';
            }
        }

        $model = new UserModel();
        if (! isset($errors['username']) && $model->usernameTaken($data['username'])) {
            $errors['username'] = 'Username sudah digunakan akun lain.';
        }
        if (! isset($errors['email']) && $model->emailTaken($data['email'])) {
            $errors['email'] = 'Email sudah digunakan akun lain.';
        }
        if ($errors !== []) {
            return $this->jsonError('Periksa kembali isian formulir.', 422, ['errors' => $errors]);
        }

        $now = date('Y-m-d H:i:s');
        $db = Database::connect();
        $db->transBegin();
        try {
            $db->table('users')->insert([
                'name'          => $data['name'],
                'username'      => $data['username'],
                'email'         => $data['email'],
                'password_hash' => UserRules::hashPassword((string) $data['password']),
                'role'          => $data['role'],
                'teacher_id' => $data['teacher_id'], 'supervisor_id' => $data['supervisor_id'], 'is_coordinator' => $data['is_coordinator'],
                'is_active'     => $data['is_active'],
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $id = (int) $db->insertID();
            if ($id <= 0 || $db->transStatus() === false) {
                throw new \RuntimeException('insert failed');
            }
            $db->transCommit();
        } catch (Throwable) {
            $db->transRollback();
            return $this->jsonError('Gagal menambahkan akun. Periksa kembali data lalu coba lagi.', 500);
        }

        $row = $model->findWithStats($id);

        return $this->jsonOk([
            'message' => 'Akun berhasil ditambahkan.',
            'user'    => $row ? $this->serializeUser($row) : null,
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model = new UserModel();
        $existing = $model->find($id);
        if (! is_array($existing)) {
            return $this->jsonError('Akun tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        $actorId = (int) session()->get('user_id');
        $payload = [
            'name'      => $this->inputValue('name', $existing['name']),
            'username'  => $this->inputValue('username', $existing['username'] ?? ''),
            'email'     => $this->inputValue('email', $existing['email']),
            'role'      => $this->inputValue('role', $existing['role']),
            'is_active' => $this->inputValue('is_active', (string) $existing['is_active']),
            'password'  => $this->inputValue('password', ''),
            'teacher_id' => $this->inputValue('teacher_id', $existing['teacher_id'] ?? ''),
            'supervisor_id' => $this->inputValue('supervisor_id', $existing['supervisor_id'] ?? ''),
            'is_coordinator' => $this->inputValue('is_coordinator', $existing['is_coordinator'] ?? 0),
        ];

        $result = UserRules::validate($payload, false);
        $errors = $result['errors'];
        $data = $result['data'];
        $isActivating = $data['is_active'] === 1 && (int) $existing['is_active'] === 0;
        foreach (['teacher_id' => 'teacher', 'supervisor_id' => 'supervisor'] as $field => $requiredRole) {
            $changed = $data[$field] !== (isset($existing[$field]) ? (int) $existing[$field] : null);
            if ($data[$field] !== null && ($changed || $isActivating) && Database::connect()->table('users')->where('id', $data[$field])->where('role', $requiredRole)->where('is_active', 1)->countAllResults() !== 1) {
                $errors[$field] = 'Pilih pembimbing aktif dengan peran yang sesuai.';
            }
        }

        if (! isset($errors['username']) && $model->usernameTaken($data['username'], $id)) {
            $errors['username'] = 'Username sudah digunakan akun lain.';
        }
        if (! isset($errors['email']) && $model->emailTaken($data['email'], $id)) {
            $errors['email'] = 'Email sudah digunakan akun lain.';
        }

        $wasActive = (int) $existing['is_active'] === 1;
        $becomesInactive = $wasActive && $data['is_active'] === 0;
        $roleDowngrade = in_array($existing['role'], ['teacher', 'supervisor'], true) && ($data['role'] === 'student' || $data['is_active'] === 0);

        if ($roleDowngrade && $model->countActiveAdmins($id) === 0) {
            $errors['role'] = 'Harus tersisa minimal satu guru pembimbing atau pembimbing PKL aktif.';
        }
        if ($id === $actorId && ($data['role'] !== $existing['role'] || $data['is_active'] === 0)) {
            $errors['role'] = 'Anda tidak dapat menonaktifkan atau mengubah peran akun sendiri.';
        }

        if ($errors !== []) {
            return $this->jsonError('Periksa kembali isian formulir.', 422, ['errors' => $errors]);
        }

        $update = [
            'name'       => $data['name'],
            'username'   => $data['username'],
            'email'      => $data['email'],
            'role'       => $data['role'],
            'teacher_id' => $data['teacher_id'], 'supervisor_id' => $data['supervisor_id'], 'is_coordinator' => $data['is_coordinator'],
            'is_active'  => $data['is_active'],
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($data['password'] !== null) {
            $update['password_hash'] = UserRules::hashPassword((string) $data['password']);
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $db->table('users')->where('id', $id)->update($update);
            if ($data['password'] !== null || $becomesInactive || $data['role'] !== $existing['role'] || $data['teacher_id'] != ($existing['teacher_id'] ?? null) || $data['supervisor_id'] != ($existing['supervisor_id'] ?? null) || $data['is_coordinator'] !== (int) ($existing['is_coordinator'] ?? 0)) {
                $db->query('UPDATE `users` SET `auth_version` = `auth_version` + 1 WHERE `id` = ?', [$id]);
            }
            if ($db->transStatus() === false) {
                throw new \RuntimeException('update failed');
            }
            $db->transCommit();
        } catch (Throwable) {
            $db->transRollback();
            return $this->jsonError('Gagal memperbarui akun. Coba lagi.', 500);
        }

        if ($id === $actorId) {
            session()->set([
                'user_name'      => $data['name'],
                'user_username'  => $data['username'],
                'user_email'     => $data['email'],
                'role'           => $data['role'],
                'is_coordinator' => $data['is_coordinator'],
                'auth_version'   => $model->getAuthVersion($id),
            ]);
        }

        $row = $model->findWithStats($id);
        $message = $data['password'] !== null
            ? 'Akun dan kata sandi berhasil diperbarui. Sesi akun di perangkat lain telah diakhiri.'
            : 'Akun berhasil diperbarui.';

        return $this->jsonOk([
            'message' => $message,
            'user'    => $row ? $this->serializeUser($row) : null,
        ]);
    }

    public function delete(int $id): ResponseInterface
    {
        $model = new UserModel();
        $existing = $model->find($id);
        if (! is_array($existing)) {
            return $this->jsonError('Akun tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }
        $actorId = (int) session()->get('user_id');
        if ($id === $actorId) {
            return $this->jsonError('Anda tidak dapat menghapus akun sendiri.', 422);
        }
        if (in_array($existing['role'], ['teacher', 'supervisor'], true) && $model->countActiveAdmins($id) === 0) {
            return $this->jsonError('Harus tersisa minimal satu guru pembimbing atau pembimbing PKL aktif.', 422);
        }

        $db = Database::connect();
        $hasVisitHistory = $db->tableExists('pkl_visits') && (
            (int) $db->table('pkl_visits')->groupStart()->where('teacher_id', $id)->orWhere('supervisor_id', $id)->groupEnd()->countAllResults() > 0
            || (int) $db->table('pkl_visit_students')->where('student_id', $id)->countAllResults() > 0
            || (int) $db->table('pkl_visit_signatures')->where('signer_id', $id)->countAllResults() > 0
            || (int) $db->table('pkl_visit_logs')->where('actor_id', $id)->countAllResults() > 0
        );
        $hasHistory = $hasVisitHistory
            || (int) $db->table('tasks')->groupStart()->where('user_id', $id)->orWhere('verified_by', $id)->groupEnd()->countAllResults() > 0
            || (int) $db->table('task_logs')->groupStart()->where('actor_id', $id)->orWhere('task_owner_id', $id)->groupEnd()->countAllResults() > 0
            || (int) $db->table('attendances')->groupStart()->where('user_id', $id)->orWhere('created_by', $id)->orWhere('reviewed_by', $id)->groupEnd()->countAllResults() > 0
            || (int) $db->table('attendance_logs')->where('actor_id', $id)->countAllResults() > 0
            || (int) $db->table('attendance_signatures')->where('signer_id', $id)->countAllResults() > 0
            || (int) $db->table('pkl_comments')->groupStart()->where('user_id', $id)->orWhere('actor_id', $id)->groupEnd()->countAllResults() > 0
            || (int) $db->table('holidays')->where('created_by', $id)->countAllResults() > 0
            || (int) $db->table('announcements')->where('created_by', $id)->countAllResults() > 0;
        if ($hasHistory) {
            return $this->jsonError('Akun yang memiliki riwayat aktivitas, catatan, atau pengesahan tidak dapat dihapus. Nonaktifkan akun ini sebagai gantinya.', 409);
        }

        if ($db->table('users')->groupStart()->where('teacher_id', $id)->orWhere('supervisor_id', $id)->groupEnd()->countAllResults() > 0) {
            return $this->jsonError('Alihkan penugasan siswa sebelum menghapus pembimbing.', 409);
        }
        try {
            $model->delete($id);
        } catch (Throwable) {
            return $this->jsonError('Akun masih terhubung dengan data lain dan tidak dapat dihapus. Nonaktifkan akun sebagai gantinya.', 409);
        }

        return $this->jsonOk(['message' => 'Akun berhasil dihapus.']);
    }

    private function serializeUser(array $row): array
    {
        return [
            'id'               => (int) $row['id'],
            'name'             => (string) $row['name'],
            'username'         => (string) ($row['username'] ?? ''),
            'email'            => (string) $row['email'],
            'role'             => (string) $row['role'],
            'role_label'       => \App\Libraries\PklAccess::label($row['role']),
            'teacher_id' => isset($row['teacher_id']) ? (int) $row['teacher_id'] : null,
            'supervisor_id' => isset($row['supervisor_id']) ? (int) $row['supervisor_id'] : null,
            'is_coordinator' => (int) ($row['is_coordinator'] ?? 0) === 1,
            'is_active'        => (int) $row['is_active'] === 1,
            'last_login_at'    => $row['last_login_at'] ?? null,
            'last_login_label' => format_id_datetime($row['last_login_at'] ?? null),
            'created_at'       => $row['created_at'] ?? null,
            'created_at_label' => format_id_datetime($row['created_at'] ?? null),
            'task_count'       => (int) ($row['task_count'] ?? 0),
            'attendance_count' => (int) ($row['attendance_count'] ?? 0),
        ];
    }
}
