<?php

namespace App\Controllers;

use App\Libraries\PklAccess;
use App\Models\VisitModel;
use CodeIgniter\HTTP\ResponseInterface;

class VisitPrintController extends BaseController
{
    public function index(int $id): ResponseInterface
    {
        $actor = PklAccess::actor();
        if ($actor === null) {
            return $this->response->setStatusCode(401)->setBody('Sesi tidak valid.');
        }

        $visit = (new VisitModel())->findDetailed($id);
        if ($visit === null) {
            return $this->response->setStatusCode(404)->setBody('Kunjungan tidak ditemukan.');
        }
        if (! PklAccess::canAccessVisit($visit)) {
            return $this->response->setStatusCode(403)->setBody('Anda tidak berwenang mengakses berita acara kunjungan ini.');
        }

        $e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $studentRows = '';
        foreach ($visit['students'] as $index => $student) {
            $studentRows .= '<tr>'
                . '<td class="col-no">' . ($index + 1) . '</td>'
                . '<td>' . $e($student['name']) . '</td>'
                . '<td>@' . $e($student['username']) . '</td>'
                . '</tr>';
        }
        if ($studentRows === '') {
            $studentRows = '<tr><td colspan="3">Belum ada siswa tercatat.</td></tr>';
        }

        $teacherSigBlock = $this->signatureBlock(
            'Penerbit (Guru Pembimbing)',
            $visit['teacher_signature'],
            (string) $visit['teacher_name'],
            $e
        );
        $supervisorSigBlock = $this->signatureBlock(
            'Pengesah (Pembimbing PKL)',
            $visit['supervisor_signature'],
            (string) $visit['supervisor_name'],
            $e
        );

        $locationText = $visit['location'] ? $e($visit['location']) : '-';
        $followUpHtml = $visit['follow_up']
            ? '<section class="block"><h2>Tindak Lanjut & Rekomendasi</h2><p>' . nl2br($e($visit['follow_up'])) . '</p></section>'
            : '';
        $feedbackHtml = $visit['supervisor_feedback']
            ? '<section class="block"><h2>Tanggapan Pembimbing PKL</h2><p>' . nl2br($e($visit['supervisor_feedback'])) . '</p></section>'
            : '';
        $attachmentHtml = ! empty($visit['attachment_name'])
            ? '<p class="meta-line"><strong>Lampiran Bukti:</strong> ' . $e($visit['attachment_name']) . '</p>'
            : '';

        $agendaHtml = ! empty($visit['agenda'])
            ? '<section class="block"><h2>Agenda / Tujuan Kunjungan</h2><p>' . nl2br($e($visit['agenda'])) . '</p></section>'
            : '';
        $summaryHtml = ! empty($visit['summary'])
            ? '<p>' . nl2br($e($visit['summary'])) . '</p>'
            : '<p><em>Hasil kunjungan belum ditulis.</em></p>';

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Berita Acara Kunjungan PKL #' . (int) $visit['id'] . '</title>'
            . '<link rel="stylesheet" href="/assets/css/visit-print.css">'
            . '</head><body>'
            . '<div class="toolbar"><button type="button" id="print-button">Cetak / Simpan PDF</button></div>'
            . '<header class="doc-header">'
            . '<h1>Berita Acara Kunjungan PKL</h1>'
            . '<p class="doc-sub">Dokumen #' . (int) $visit['id'] . ' | Versi ' . (int) $visit['version'] . ' | Status: ' . $e($visit['status_label']) . '</p>'
            . '</header>'
            . '<section class="meta-grid">'
            . '<p class="meta-line"><strong>Tanggal Kunjungan:</strong> ' . $e($visit['visit_date']) . '</p>'
            . '<p class="meta-line"><strong>Lokasi / Instansi:</strong> ' . $locationText . '</p>'
            . '<p class="meta-line"><strong>Diterbitkan oleh (Guru Pembimbing):</strong> ' . $e($visit['teacher_name']) . '</p>'
            . '<p class="meta-line"><strong>Mengetahui / Pengesah (Pembimbing PKL):</strong> ' . $e($visit['supervisor_name']) . '</p>'
            . $attachmentHtml
            . '</section>'
            . '<section class="block"><h2>Daftar Siswa yang Dimonitor</h2>'
            . '<table><thead><tr><th class="col-no">No</th><th>Nama Siswa</th><th>Username</th></tr></thead>'
            . '<tbody>' . $studentRows . '</tbody></table></section>'
            . $agendaHtml
            . '<section class="block"><h2>Hasil Kunjungan (Guru Pembimbing)</h2>' . $summaryHtml . '</section>'
            . $followUpHtml
            . $feedbackHtml
            . '<section class="signatures">'
            . $teacherSigBlock
            . $supervisorSigBlock
            . '</section>'
            . '<p class="footnote">Pengesahan ganda ini terikat pada versi dokumen #' . (int) $visit['version'] . '. Gambar tanda tangan bukan tanda tangan elektronik tersertifikasi.</p>'
            . '<script src="/assets/js/print.js"></script>'
            . '</body></html>';

        return $this->response->setContentType('text/html')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setBody($html);
    }

    private function signatureBlock(string $roleTitle, ?array $signature, string $fallbackName, callable $e): string
    {
        if ($signature !== null) {
            return '<div class="sig-box">'
                . '<p class="sig-role">' . $e($roleTitle) . '</p>'
                . '<img class="signature" src="' . $e($signature['url']) . '" alt="Tanda tangan ' . $e($roleTitle) . '">'
                . '<p class="sig-name">' . $e($signature['signer_name']) . '</p>'
                . '<p class="sig-time">Ditandatangani ' . $e($signature['signed_at']) . ' WIB</p>'
                . '</div>';
        }

        return '<div class="sig-box sig-box--empty">'
            . '<p class="sig-role">' . $e($roleTitle) . '</p>'
            . '<div class="sig-placeholder">Belum ditandatangani</div>'
            . '<p class="sig-name">' . $e($fallbackName) . '</p>'
            . '<p class="sig-time">&nbsp;</p>'
            . '</div>';
    }
}
