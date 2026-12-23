<?php

namespace App\Controllers\Api;

use App\Libraries\UserRules;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Throwable;

class AdminUserApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        $search = trim((string) $this->request->getGet('search'));
        $roleRaw = trim((string) $this->request->getGet('role'));
        $role = in_array($roleRaw, ['admin', 'user'], true) ? $roleRaw : null;
        $activeRaw = trim((string) $this->request->getGet('active'));
        $active = $activeRaw === '1' ? 1 : ($activeRaw === '0' ? 0 : null);

        $rows = (new UserModel())->listForAdmin($search, $role, $active);
        $users = array_map(fn (array $row): array => $this->serializeUser($row), $rows);

        $counts = ['all' => count($users), 'admin' => 0, 'user' => 0, 'inactive' => 0];
        foreach ($users as $user) {
            $counts[$user['role']] = ($counts[$user['role']] ?? 0) + 1;
            if (! $user['is_active']) {
                $counts['inactive']++;
            }
        }

        return $this->jsonOk([
            'users'  => $users,
            'counts' => $counts,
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
            'role'      => $this->inputValue('role', 'user'),
            'is_active' => $this->inputValue('is_active', '1'),
            'password'  => $this->inputValue('password', ''),
        ];

        $result = UserRules::validate($payload, true);
        $errors = $result['errors'];
        $data = $result['data'];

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
            'message' => 'Akun anggota berhasil ditambahkan.',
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
        ];

        $result = UserRules::validate($payload, false);
        $errors = $result['errors'];
        $data = $result['data'];

        if (! isset($errors['username']) && $model->usernameTaken($data['username'], $id)) {
            $errors['username'] = 'Username sudah digunakan akun lain.';
        }
        if (! isset($errors['email']) && $model->emailTaken($data['email'], $id)) {
            $errors['email'] = 'Email sudah digunakan akun lain.';
        }

        $wasActive = (int) $existing['is_active'] === 1;
        $becomesInactive = $wasActive && $data['is_active'] === 0;
        $roleDowngrade = $existing['role'] === 'admin' && ($data['role'] !== 'admin' || $data['is_active'] === 0);

        if ($roleDowngrade && $model->countActiveAdmins($id) === 0) {
            $errors['role'] = 'Harus tersisa minimal satu pengurus aktif.';
        }
        if ($id === $actorId && ($data['role'] !== 'admin' || $data['is_active'] === 0)) {
            $errors['role'] = 'Anda tidak dapat menonaktifkan atau menurunkan peran akun sendiri.';
        }

        if ($errors !== []) {
            return $this->jsonError('Periksa kembali isian formulir.', 422, ['errors' => $errors]);
        }

        $update = [
            'name'       => $data['name'],
            'username'   => $data['username'],
            'email'      => $data['email'],
            'role'       => $data['role'],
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
            if ($data['password'] !== null || $becomesInactive) {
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

        $row = $model->findWithStats($id);
        $message = $data['password'] !== null
            ? 'Akun dan kata sandi berhasil diperbarui. Sesi akun tersebut telah diakhiri.'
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
        if ($existing['role'] === 'admin' && $model->countActiveAdmins($id) === 0) {
            return $this->jsonError('Harus tersisa minimal satu pengurus aktif.', 422);
        }

        $db = Database::connect();
        $taskCount = (int) $db->table('tasks')->where('user_id', $id)->countAllResults();
        $attendanceCount = (int) $db->table('attendances')->where('user_id', $id)->countAllResults();
        if ($taskCount > 0 || $attendanceCount > 0) {
            return $this->jsonError('Akun yang memiliki riwayat tugas atau absensi tidak dapat dihapus. Nonaktifkan akun ini sebagai gantinya.', 409);
        }

        $model->delete($id);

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
            'role_label'       => $row['role'] === 'admin' ? 'Pengurus' : 'Anggota',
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
