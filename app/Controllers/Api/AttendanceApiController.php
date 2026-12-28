<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceExport;
use App\Libraries\AttendanceRules;
use App\Libraries\QueryFilters;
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
            $page = QueryFilters::page($this->request->getGet('page'), true);
            $db = Database::connect();
            if ($this->admin) {
                $isUnboundedSignable = $this->request->getGet('status') === 'signable'
                    && trim((string) $this->request->getGet('date_from')) === ''
                    && trim((string) $this->request->getGet('date_to')) === ''
                    && trim((string) $this->request->getGet('attendance_date')) === '';
                $filters = AttendanceExport::filters($this->request->getGet(), true, $isUnboundedSignable, true);
                $search = QueryFilters::search($this->request->getGet('search'), 100) ?? '';
                $members = \App\Libraries\PklAccess::scope($db->table('users u'), 'u.id')->select('u.id, u.name, u.is_active')->where('u.role', 'student')
                    ->groupStart()->where('u.is_active', 1)->orWhere('EXISTS (SELECT 1 FROM attendances a WHERE a.user_id = u.id)', null, false)->groupEnd()
                    ->orderBy('u.id')->get()->getResultArray();
                $perPage = $filters['status'] === 'signable' ? 50 : 20;
                $offset = ($page - 1) * $perPage;
                $needle = $search !== '' ? mb_strtolower($search) : '';
                $attendanceModel = new AttendanceModel();

                if ($filters['status'] === 'signable') {
                    $candidates = [];
                    foreach (AttendanceExport::records($filters) as $row) {
                        if ($needle !== '' && ! str_contains(mb_strtolower((string) $row['member_name']), $needle) && ! str_contains(mb_strtolower((string) $row['username']), $needle)) {
                            continue;
                        }
                        if (! $row['missing']) {
                            $entry = $this->serializeEntry($row, false);
                            $entry['member_name'] = $row['member_name'];
                            $entry['is_active'] = $row['is_active'];
                            $entry['missing'] = false;
                            $candidates[] = $entry;
                        }
                    }
                    $signableRows = array_values(array_filter(
                        $attendanceModel->withSignatures($candidates),
                        static fn (array $entry): bool => AttendanceRules::canSign($entry) && empty($entry['signature_valid'])
                    ));
                    $total = count($signableRows);
                    $roster = array_slice($signableRows, $offset, $perPage);
                } else {
                    $total = 0;
                    $roster = [];
                    foreach (AttendanceExport::records($filters) as $row) {
                        if ($needle !== '' && ! str_contains(mb_strtolower((string) $row['member_name']), $needle) && ! str_contains(mb_strtolower((string) $row['username']), $needle)) {
                            continue;
                        }
                        if ($total >= $offset && count($roster) < $perPage) {
                            if ($row['missing']) {
                                $roster[] = ['id' => null, 'user_id' => $row['user_id'], 'member_name' => $row['member_name'], 'is_active' => $row['is_active'], 'attendance_date' => $row['attendance_date'], 'status_label' => 'Belum Absen', 'missing' => true];
                            } else {
                                $entry = $this->serializeEntry($row, false);
                                $entry['member_name'] = $row['member_name'];
                                $entry['is_active'] = $row['is_active'];
                                $entry['missing'] = false;
                                $roster[] = $entry;
                            }
                        }
                        $total++;
                    }
                    $roster = $attendanceModel->withSignatures($roster);
                }

                if ($filters['type'] === 'present') {
                    $pendingLeaveCount = 0;
                } else {
                    $pendingLeaveBuilder = \App\Libraries\PklAccess::scope($db->table('attendances a'), 'a.user_id')
                        ->where('a.type', 'leave')
                        ->where('a.status', 'pending')
                        ->where('a.attendance_date >=', $filters['date_from'])
                        ->where('a.attendance_date <=', $filters['date_to']);
                    if ($filters['user_id'] !== null) {
                        $pendingLeaveBuilder->where('a.user_id', $filters['user_id']);
                    }
                    if ($needle !== '') {
                        $pendingLeaveBuilder->join('users u', 'u.id = a.user_id')
                            ->groupStart()
                            ->like('u.name', $search)
                            ->orLike('u.username', $search)
                            ->groupEnd();
                    }
                    $pendingLeaveCount = (int) $pendingLeaveBuilder->countAllResults();
                }

                $selectedMemberName = null;
                if ($filters['user_id'] !== null) {
                    foreach ($members as $member) {
                        if ((int) $member['id'] === $filters['user_id']) {
                            $selectedMemberName = (string) $member['name'];
                            break;
                        }
                    }
                }
                $advancedCount = ($filters['user_id'] !== null ? 1 : 0) + ($filters['type'] !== 'all' ? 1 : 0) + (($filters['date_from'] !== $now->format('Y-m-d') || $filters['date_to'] !== $now->format('Y-m-d')) ? 1 : 0) + ($search !== '' ? 1 : 0);
                return ['roster' => $roster, 'members' => $members, 'filters' => $filters, 'selectedMemberName' => $selectedMemberName,
                    'search' => $search, 'advancedCount' => $advancedCount, 'pending_leave_count' => $pendingLeaveCount,
                    'attendance_date' => $filters['date_from'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'],
                    'server_date' => $now->format('Y-m-d'), 'server_now' => $now->format('Y-m-d H:i:s'), 'page' => $page, 'total' => $total, 'per_page' => $perPage];
            }
            $month = QueryFilters::month($this->request->getGet('month'), $now->format('Y-m'), true);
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
            \App\Libraries\PklAccess::assertStudent($target, $this->admin);
            $entry = (new AttendanceModel())->createEntry($target, $actor, $data, $this->admin);
            return ['attendance' => $this->serializeEntry($entry), 'message' => 'Absensi berhasil dicatat.'];
        }, 201);
    }

    public function update(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $existing = (new AttendanceModel())->getEntry($id);
            if ($existing === null) throw new RuntimeException('Absensi tidak ditemukan.', 404);
            \App\Libraries\PklAccess::assertStudent((int) $existing['user_id'], true);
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
            \App\Libraries\PklAccess::assertStudent((int) $entry['user_id']);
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

    private function serializeEntry(array $row, bool $withSignature = true): array
    {
        $row = $withSignature ? (new AttendanceModel())->withSignature($row) : $row;
        $row = array_intersect_key($row, array_flip(['id', 'user_id', 'attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note', 'created_by', 'reviewed_by', 'reviewed_at', 'version', 'created_at', 'updated_at', 'member_name', 'signature_id', 'signed_by_name', 'signed_at', 'signature_valid', 'signature_url']));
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
            if (! in_array($exception->getCode(), [403, 404, 409, 422, 500], true)) {
                throw $exception;
            }
            return $this->jsonError($exception->getMessage(), $exception->getCode());
        }
    }
}
