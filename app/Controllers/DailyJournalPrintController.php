<?php

namespace App\Controllers;

use App\Libraries\AttendanceRules;
use App\Libraries\PklAccess;
use App\Models\AttendanceModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;

class DailyJournalPrintController extends BaseController
{
    public function index(): ResponseInterface
    {
        try {
            $date = trim((string) $this->request->getGet('date')) ?: AttendanceRules::now()->format('Y-m-d');
            $date = AttendanceRules::date($date);
            if ($date > AttendanceRules::now()->format('Y-m-d')) {
                throw new InvalidArgumentException('Tanggal jurnal tidak boleh di masa depan.');
            }
            $actor = PklAccess::actor();
            if ($actor === null) {
                return $this->response->setStatusCode(401)->setBody('Sesi tidak valid.');
            }
            $id = PklAccess::role($actor['role']) === 'student' ? (int) $actor['id'] : filter_var($this->request->getGet('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (! $id) {
                throw new InvalidArgumentException('Pilih siswa untuk mencetak catatan harian.');
            }
            PklAccess::assertStudent($id);
            $db = db_connect();
            $student = $db->table('users')->select('name, username')->where('id', $id)->get()->getRowArray();
            $attendance = $db->table('attendances')->where('user_id', $id)->where('attendance_date', $date)->get()->getRowArray();
            if ($attendance !== null) {
                $attendance = (new AttendanceModel())->withSignature($attendance);
            }
            $tasks = $db->table('tasks')->select('title, description, completed_at, status, admin_note')->where('user_id', $id)
                ->where('completed_at >=', $date . ' 00:00:00')->where('completed_at <=', $date . ' 23:59:59')
                ->orderBy('completed_at')->get()->getResultArray();
            $comments = $db->table('pkl_comments c')
                ->select('c.body, c.actor_role, c.created_at, u.name AS actor_name')
                ->join('users u', 'u.id = c.actor_id')
                ->where('c.user_id', $id)
                ->where('c.journal_date', $date)
                ->orderBy('c.id', 'ASC')
                ->get()->getResultArray();
            $e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $commentHtml = '';
            foreach ($comments as $comment) {
                $commentHtml .= '<article class="comment"><strong>' . $e($comment['actor_name']) . '</strong> (' . $e(PklAccess::label((string) $comment['actor_role'])) . ') - ' . $e($comment['created_at']) . ' WIB<p>' . nl2br($e($comment['body'])) . '</p></article>';
            }
            if ($commentHtml === '') {
                $commentHtml = '<p>Belum ada catatan bimbingan.</p>';
            }
            $taskRows = '';
            $labels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'revision' => 'Perlu revisi'];
            foreach ($tasks as $task) {
                $taskRows .= '<tr><td>' . $e($task['completed_at']) . '</td><td><strong>' . $e($task['title']) . '</strong><p>' . nl2br($e($task['description'])) . '</p></td><td>' . $e($labels[$task['status']] ?? $task['status']) . '<p>' . nl2br($e($task['admin_note'])) . '</p></td></tr>';
            }
            if ($taskRows === '') {
                $taskRows = '<tr><td colspan="3">Belum ada kegiatan pada tanggal ini.</td></tr>';
            }
            $attendanceText = 'Belum ada catatan absensi.';
            $signature = '<p>Belum ditandatangani pembimbing PKL.</p>';
            if ($attendance !== null) {
                $attendanceText = ($attendance['type'] === 'present' ? 'Masuk' : 'Izin') . ' | ' . ($attendance['status'] === 'approved' ? 'Dikonfirmasi / disetujui' : ($attendance['status'] === 'rejected' ? 'Izin ditolak' : 'Menunggu'));
                $attendanceText .= $attendance['check_in_at'] ? ' | Waktu masuk ' . $attendance['check_in_at'] . ' WIB' : '';
                if ($attendance['signature_valid']) {
                    $signature = '<img class="signature" src="' . $e($attendance['signature_url']) . '" alt="Tanda tangan pembimbing PKL"><p>' . $e($attendance['signed_by_name']) . '</p><p>Disahkan ' . $e($attendance['signed_at']) . ' WIB</p>';
                }
            }
            $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Catatan harian PKL</title><link rel="stylesheet" href="/assets/css/journal-print.css"></head><body>'
                . '<div class="toolbar"><button type="button" id="print-button">Cetak / Simpan PDF</button></div><h1>Catatan Harian PKL</h1>'
                . '<p>Siswa: ' . $e($student['name']) . ' (' . $e($student['username']) . ')</p><p>Tanggal: ' . $e($date) . '</p><h2>Absensi</h2><p>' . $e($attendanceText) . '</p>'
                . (! empty($attendance['reason']) ? '<p>' . nl2br($e($attendance['reason'])) . '</p>' : '')
                . '<h2>Kegiatan</h2><table><thead><tr><th>Waktu selesai (WIB)</th><th>Pekerjaan</th><th>Hasil pemeriksaan</th></tr></thead><tbody>' . $taskRows . '</tbody></table>'
                . '<section class="comments"><h2>Catatan Bimbingan</h2>' . $commentHtml . '</section>'
                . '<section class="endorsement"><h2>Pengesahan absensi oleh pembimbing PKL</h2>' . $signature . '<p class="note">Pengesahan kehadiran terpisah dari persetujuan jurnal kegiatan. Gambar tanda tangan ini bukan tanda tangan elektronik tersertifikasi.</p></section><script src="/assets/js/print.js"></script></body></html>';
            return $this->response->setContentType('text/html')->setHeader('Cache-Control', 'private, no-store, max-age=0')->setBody($html);
        } catch (InvalidArgumentException $exception) {
            return $this->response->setStatusCode(422)->setBody($exception->getMessage());
        } catch (RuntimeException $exception) {
            return $this->response->setStatusCode(in_array($exception->getCode(), [403, 404], true) ? $exception->getCode() : 500)->setBody('Catatan tidak tersedia untuk akun ini.');
        }
    }
}
