<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use App\Models\AttendanceModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;

class AttendanceApiController extends BaseApiController
{
    protected bool $admin = false;

    public function index(): ResponseInterface
    {
        return $this->respond(function (): array {
            $now = AttendanceRules::now();
            $page = $this->positive($this->request->getGet('page') ?? '1');
            $db = Database::connect();
            if ($this->admin) {
                $date = AttendanceRules::date(AttendanceRules::text($this->request->getGet('attendance_date') ?? $now->format('Y-m-d')));
                $status = AttendanceRules::text($this->request->getGet('status') ?? 'all');
                $type = AttendanceRules::text($this->request->getGet('type') ?? 'all');
                $rawMember = AttendanceRules::text($this->request->getGet('user_id') ?? '');
                $member = $rawMember === '' ? null : $this->positive($rawMember);
                if (! in_array($status, ['all', 'pending', 'approved', 'rejected', 'missing'], true) || ! in_array($type, ['all', 'present', 'leave'], true)) {
                    throw new InvalidArgumentException('Filter absensi tidak valid.');
                }
                $builder = $db->table('users u')->select('u.id AS member_id, u.name AS member_name, u.is_active, a.*')
                    ->join('attendances a', 'a.user_id = u.id AND a.attendance_date = ' . $db->escape($date), 'left')
                    ->where('u.role', 'user')->groupStart()->where('u.is_active', 1)->orWhere('a.id IS NOT NULL', null, false)->groupEnd();
                $members = $db->table('users u')->select('u.id, u.name, u.is_active')->where('u.role', 'user')
                    ->groupStart()->where('u.is_active', 1)->orWhere('EXISTS (SELECT 1 FROM attendances a WHERE a.user_id = u.id)', null, false)->groupEnd()
                    ->orderBy('u.id')->get()->getResultArray();
                if ($member !== null) {
                    $builder->where('u.id', $member);
                }
                if ($status === 'missing') {
                    $builder->where('a.id', null);
                } elseif ($status !== 'all') {
                    $builder->where('a.status', $status);
                }
                if ($type !== 'all') {
                    $builder->where('a.type', $type);
                }
                $total = (clone $builder)->countAllResults();
                $rows = $builder->orderBy('u.name')->orderBy('u.id')->limit(20, ($page - 1) * 20)->get()->getResultArray();
                return ['roster' => array_map(fn ($row) => $row['id'] === null ? [
                    'id' => null, 'user_id' => (int) $row['member_id'], 'member_name' => $row['member_name'], 'is_active' => (int) $row['is_active'], 'status_label' => 'Belum Absen',
                ] : $this->serializeEntry($row) + ['is_active' => (int) $row['is_active']], $rows),
                    'members' => $members, 'attendance_date' => $date, 'server_date' => $now->format('Y-m-d'), 'server_now' => $now->format('Y-m-d H:i:s'),
                    'page' => $page, 'total' => $total, 'per_page' => 20];
            }
            $month = AttendanceRules::text($this->request->getGet('month') ?? $now->format('Y-m'));
            if (! preg_match('/^\d{4}-\d{2}$/D', $month)) {
                throw new InvalidArgumentException('Bulan tidak valid.');
            }
            AttendanceRules::date($month . '-01');
            $userId = (int) session()->get('user_id');
            $builder = $db->table('attendances')->where('user_id', $userId)->where('attendance_date >=', $month . '-01')->where('attendance_date <=', $month . '-31');
            $total = (clone $builder)->countAllResults();
            $rows = $builder->orderBy('attendance_date', 'DESC')->limit(20, ($page - 1) * 20)->get()->getResultArray();
            $today = $db->table('attendances')->where('user_id', $userId)->where('attendance_date', $now->format('Y-m-d'))->get()->getRowArray();
            return ['today' => $today ? $this->serializeEntry($today) : null, 'entries' => array_map($this->serializeEntry(...), $rows),
                'month' => $month, 'server_date' => $now->format('Y-m-d'), 'server_now' => $now->format('Y-m-d H:i:s'),
                'page' => $page, 'total' => $total, 'per_page' => 20];
        });
    }

    public function store(): ResponseInterface
    {
        return $this->respond(function (): array {
            $data = AttendanceRules::normalize($this->payload(), $this->admin, false);
            $actor = (int) session()->get('user_id');
            $target = $this->admin ? $this->positive($this->inputValue('user_id', '')) : $actor;
            $entry = (new AttendanceModel())->createEntry($target, $actor, $data, $this->admin);
            return ['attendance' => $this->serializeEntry($entry), 'message' => 'Absensi berhasil dicatat.'];
        }, 201);
    }

    public function update(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $data = AttendanceRules::normalize($this->payload(), true, true);
            $version = $this->positive($this->inputValue('version', ''));
            $entry = (new AttendanceModel())->updateEntry($id, (int) session()->get('user_id'), $version, $data);
            return ['attendance' => $this->serializeEntry($entry), 'message' => 'Perubahan absensi berhasil disimpan.'];
        });
    }

    public function history(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $model = new AttendanceModel();
            $entry = $model->getEntry($id);
            if ($entry === null || (! $this->admin && (int) $entry['user_id'] !== (int) session()->get('user_id'))) {
                throw new RuntimeException('Absensi tidak ditemukan.', 404);
            }
            return ['history' => $model->history($id)];
        });
    }

    private function payload(): array
    {
        $result = [];
        foreach (['attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note'] as $key) {
            $result[$key] = $this->inputValue($key, '');
        }
        return $result;
    }

    private function positive(mixed $value): int
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^[1-9]\d{0,8}$/D', (string) $value)) {
            throw new InvalidArgumentException('Nomor anggota, versi, atau halaman tidak valid.');
        }
        return (int) $value;
    }

    private function serializeEntry(array $row): array
    {
        $row = array_intersect_key($row, array_flip(['id', 'user_id', 'attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note', 'created_by', 'reviewed_by', 'reviewed_at', 'version', 'created_at', 'updated_at', 'member_name']));
        foreach (['id', 'user_id', 'version', 'created_by', 'reviewed_by'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (int) $row[$key];
            }
        }
        $row['status_label'] = AttendanceRules::statusLabel($row['type'], $row['status']);
        return $row;
    }

    private function respond(callable $action, int $success = 200): ResponseInterface
    {
        try {
            return $this->jsonOk($action(), $success);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            if (! in_array($exception->getCode(), [404, 409, 422, 500], true)) {
                throw $exception;
            }
            return $this->jsonError($exception->getMessage(), $exception->getCode());
        }
    }
}
