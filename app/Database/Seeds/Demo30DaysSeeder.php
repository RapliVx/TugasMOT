<?php

namespace App\Database\Seeds;

use App\Libraries\AttendanceRules;
use App\Models\AttendanceModel;
use App\Models\SettingModel;
use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * Seeds a rich 30-day demo dataset (tasks, attendance, announcements, holidays)
 * for every active member. Repeatable: previously seeded demo rows recorded in
 * settings are removed before re-seeding, while original seed data stays intact.
 *
 * Run with: php spark db:seed Demo30DaysSeeder
 */
class Demo30DaysSeeder extends Seeder
{
    private const MARKER_KEY     = 'demo_seed_30days';
    private const TASK_IDS_KEY   = 'demo_seed_task_ids';
    private const ATT_IDS_KEY    = 'demo_seed_attendance_ids';
    private const ANN_IDS_KEY    = 'demo_seed_announcement_ids';
    private const HOL_IDS_KEY    = 'demo_seed_holiday_ids';

    private const TASK_TITLES = [
        'Rekap Laporan Harian Divisi',
        'Pemeriksaan Arsip Surat Masuk',
        'Pembaruan Daftar Hadir Rapat',
        'Penyusunan Notulen Rapat Koordinasi',
        'Pengecekan Inventaris Ruang Kerja',
        'Penginputan Data Kegiatan Mingguan',
        'Pembersihan Berkas Digital Lama',
        'Penyiapan Materi Presentasi Tim',
        'Distribusi Dokumen ke Unit Terkait',
        'Pemeriksaan Kelengkapan Lampiran',
        'Pencatatan Peminjaman Peralatan',
        'Rekap Data Kunjungan Tamu',
        'Penyusunan Jadwal Kegiatan Bulanan',
        'Pengecekan Ketersediaan ATK',
        'Pengarsipan Bukti Pengeluaran',
        'Pembaruan Papan Informasi',
        'Penyusunan Daftar Tindak Lanjut',
        'Pemeriksaan Kebersihan Ruang Rapat',
        'Penyiapan Berkas Rapat Evaluasi',
        'Pengiriman Laporan ke Koordinator',
        'Penyusunan Laporan Kegiatan Pekanan',
        'Pemeriksaan Data Kehadiran Anggota',
        'Penyiapan Perlengkapan Kegiatan',
        'Pencatatan Serah Terima Dokumen',
        'Pembaruan Catatan Peminjaman Ruang',
        'Pemeriksaan Ulang Rekap Biaya',
        'Penyusunan Ringkasan Kegiatan Bulanan',
        'Pengumpulan Bukti Dukung Laporan',
        'Pemeriksaan Berkas Pendaftaran',
        'Penyiapkan Daftar Hadir Rapat Evaluasi',
    ];

    private const TASK_DESCRIPTIONS = [
        'Mengumpulkan data dari tiap unit, memeriksa kesesuaian format, lalu menyusun ringkasan untuk diserahkan kepada koordinator.',
        'Memeriksa kelengkapan dokumen, memberi nomor urut, dan memastikan arsip tersimpan pada folder yang benar.',
        'Mencatat kehadiran peserta, merangkum pokok pembahasan, dan menuliskan daftar tindak lanjut yang disepakati.',
        'Mendata barang, mengecek kondisi fisik, dan memperbarui catatan stok agar sesuai dengan hasil pemeriksaan lapangan.',
        'Menyusun ulang materi presentasi, merapikan tata letak, dan memastikan angka pada slide sudah sesuai data terbaru.',
        'Memilah berkas lama, menghapus duplikat, dan memberi nama ulang agar mudah dicari oleh anggota tim lain.',
        'Menyiapkan daftar kebutuhan kegiatan, memeriksa ketersediaan barang, dan mencatat kekurangan untuk diajukan.',
        'Menyusun jadwal kegiatan, memeriksa benturan waktu, dan membagikannya kepada seluruh anggota terkait.',
        'Menginput hasil kegiatan ke lembar rekapitulasi dan memeriksa kembali jumlah total sebelum diserahkan.',
        'Memeriksa kembali lampiran laporan, memastikan setiap berkas terbaca dan sesuai dengan judul yang diminta.',
        'Menyiapkan berkas rapat, mencetak daftar hadir, dan memastikan ruang rapat siap digunakan tepat waktu.',
        'Mengirimkan ringkasan hasil kegiatan kepada koordinator serta mengarsipkan salinannya untuk dokumentasi.',
        'Membantah beberapa data tidak selaras pada rekap sebelumnya, lalu menyusun versi yang sudah diperbaiki.',
        'Memeriksa kembali kelengkapan administrasi, menandai bagian yang belum lengkap, dan menyiapkan catatan tindak lanjut.',
    ];

    private const LEAVE_REASONS = [
        'Ke dokter untuk pemeriksaan rutin',
        'Mengurus keperluan keluarga',
        'Menghadiri acara keluarga di luar kota',
        'Sakit dan perlu istirahat di rumah',
        'Mengikuti kegiatan sekolah di luar',
        'Mengurus administrasi kependudukan',
        'Menghadiri pernikahan kerabat',
    ];

    private const REJECTION_NOTES = [
        'Izin ditolak karena tidak ada surat keterangan pendukung.',
        'Izin ditolak karena kegiatan penting pada hari tersebut.',
        'Izin ditolak karena pengajuan melewati batas waktu yang ditentukan.',
    ];

    private const APPROVAL_NOTES = [
        'Kehadiran dikonfirmasi melalui checklist oleh pengurus.',
        'Kehadiran terverifikasi sesuai catatan masuk.',
        'Konfirmasi kehadiran disetujui pengurus.',
    ];

    private const LEAVE_APPROVAL_NOTES = [
        'Izin disetujui sesuai pengajuan anggota.',
        'Izin disetujui dengan alasan yang dapat diterima.',
    ];

    public function run(): void
    {
        $settings = new SettingModel();
        $now = AttendanceRules::now();
        $today = $now->format('Y-m-d');
        $start = (new DateTimeImmutable($today))->modify('-29 days')->format('Y-m-d');

        $db = $this->db;

        // Remove prior demo rows recorded from an earlier run so the seeder is repeatable.
        $this->cleanupPreviousDemoRows($settings);

        $admin = $db->table('users')->where('role', 'supervisor')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        $members = $admin === null ? [] : $db->table('users')->where('role', 'student')->where('supervisor_id', (int) $admin['id'])->where('is_active', 1)->orderBy('id')->get()->getResultArray();
        if ($admin === null || count($members) < 1) {
            throw new RuntimeException('Seeder demo membutuhkan minimal satu pengurus aktif dan satu anggota aktif.');
        }
        $adminId = (int) $admin['id'];
        $memberIds = array_map(static fn (array $m): int => (int) $m['id'], $members);

        $uploadDir = WRITEPATH . 'uploads/tasks';
        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
        $samplePng = $this->createSamplePng($uploadDir);
        $samplePdf = $this->createSamplePdf($uploadDir);

        $createdTaskIds = [];
        $createdAttendanceIds = [];
        $createdAnnouncementIds = [];
        $createdHolidayIds = [];
        $taskCreated = 0;
        $attendanceCreated = 0;

        $db->transBegin();
        try {
            $taskIndex = 0;
            $attendanceModel = new AttendanceModel();

            for ($offset = 0; $offset < 30; $offset++) {
                $date = (new DateTimeImmutable($start))->modify("+{$offset} days");
                $ymd = $date->format('Y-m-d');
                $weekday = (int) $date->format('N');
                $isWeekend = $weekday >= 6;
                $isToday = $ymd === $today;
                $isYesterday = $offset === 28;

                // Tasks: spread across all members. Weekend days get fewer tasks.
                $tasksToday = $isToday ? 3 : ($isWeekend ? 2 : 4);
                for ($n = 0; $n < $tasksToday; $n++) {
                    $userId = $memberIds[($offset * 3 + $n) % count($memberIds)];
                    $titleBase = self::TASK_TITLES[($taskIndex + $n * 3) % count(self::TASK_TITLES)];
                    $title = $titleBase . ' - ' . $date->format('d/m');
                    $description = self::TASK_DESCRIPTIONS[($taskIndex + $n) % count(self::TASK_DESCRIPTIONS)];

                    $completedHour = 8 + (($taskIndex * 3 + $n * 2) % 8);
                    $completedMinute = ($taskIndex * 7 + $n * 11) % 60;
                    if ($isToday) {
                        $elapsedMinutes = max(0, ((int) $now->format('H') * 60 + (int) $now->format('i')) - 45);
                        $completedMinute = max(0, min(59, $elapsedMinutes % 60));
                        $completedHour = intdiv($elapsedMinutes, 60);
                    }
                    $completedAt = sprintf('%s %02d:%02d:00', $ymd, $completedHour, $completedMinute);
                    $createdAt = date('Y-m-d H:i:s', strtotime($completedAt . ' +25 minutes'));
                    if ($isToday && $createdAt > $now->format('Y-m-d H:i:s')) {
                        $createdAt = $now->format('Y-m-d H:i:s');
                    }

                    if ($isToday) {
                        $status = 'pending';
                    } elseif ($isYesterday) {
                        $status = ($n % 2 === 0) ? 'pending' : 'approved';
                    } else {
                        $status = (($taskIndex + $n) % 5 === 0) ? 'revision' : 'approved';
                        // Some older tasks stay pending for queue realism.
                        if (($taskIndex + $n) % 37 === 0) {
                            $status = 'pending';
                        }
                    }

                    $adminNote = null;
                    $verifiedBy = null;
                    $verifiedAt = null;
                    if ($status === 'approved') {
                        $adminNote = 'Laporan sudah diperiksa dan sesuai dengan hasil pekerjaan.';
                        $verifiedBy = $adminId;
                        $verifiedAt = $this->verifiedAt($completedAt, $now);
                    } elseif ($status === 'revision') {
                        $adminNote = 'Mohon lengkapi rincian hasil pekerjaan dan lampirkan bukti pendukung.';
                        $verifiedBy = $adminId;
                        $verifiedAt = $this->verifiedAt($completedAt, $now);
                    }

                    $attachment = null;
                    if (($taskIndex % 5 === 0) && $samplePng !== null) {
                        $attachment = ['path' => $this->copyAttachment($uploadDir, $samplePng, 'png'), 'name' => 'bukti-' . $date->format('Ymd') . '-' . $n . '.png', 'mime' => 'image/png'];
                    } elseif (($taskIndex % 7 === 3) && $samplePdf !== null) {
                        $attachment = ['path' => $this->copyAttachment($uploadDir, $samplePdf, 'pdf'), 'name' => 'lampiran-' . $date->format('Ymd') . '-' . $n . '.pdf', 'mime' => 'application/pdf'];
                    }

                    $db->table('tasks')->insert([
                        'user_id'         => $userId,
                        'title'           => $title,
                        'description'     => $description,
                        'attachment_path' => $attachment['path'] ?? null,
                        'attachment_name' => $attachment['name'] ?? null,
                        'attachment_mime' => $attachment['mime'] ?? null,
                        'completed_at'    => $completedAt,
                        'status'          => $status,
                        'admin_note'      => $adminNote,
                        'verified_by'     => $verifiedBy,
                        'verified_at'     => $verifiedAt,
                        'created_at'      => $createdAt,
                        'updated_at'      => $verifiedAt ?? $createdAt,
                    ]);
                    $taskId = (int) $db->insertID();
                    $createdTaskIds[] = $taskId;

                    $db->table('task_logs')->insert([
                        'task_id'    => $taskId,
                        'actor_id'   => $userId,
                        'action'     => 'created',
                        'old_status' => null,
                        'new_status' => 'pending',
                        'note'       => 'Tugas disetor oleh anggota.',
                        'ip_address' => '127.0.0.1',
                        'created_at' => $createdAt,
                    ]);

                    // Some tasks include an intermediate member revision log.
                    $lastLogAt = $createdAt;
                    if ($status !== 'pending' && $taskIndex % 11 === 2) {
                        $updatedAt = date('Y-m-d H:i:s', strtotime($completedAt . ' +90 minutes'));
                        if ($updatedAt < ($verifiedAt ?? $now->format('Y-m-d H:i:s'))) {
                            $db->table('task_logs')->insert([
                                'task_id'    => $taskId,
                                'actor_id'   => $userId,
                                'action'     => 'updated',
                                'old_status' => 'pending',
                                'new_status' => 'pending',
                                'note'       => 'Rincian tugas diperbarui oleh anggota.',
                                'ip_address' => '127.0.0.1',
                                'created_at' => $updatedAt,
                            ]);
                            $lastLogAt = $updatedAt;
                        }
                    }

                    if ($status !== 'pending') {
                        $db->table('task_logs')->insert([
                            'task_id'    => $taskId,
                            'actor_id'   => $adminId,
                            'action'     => $status,
                            'old_status' => 'pending',
                            'new_status' => $status,
                            'note'       => $adminNote,
                            'ip_address' => '127.0.0.1',
                            'created_at' => $verifiedAt ?? $lastLogAt,
                        ]);
                    }
                    $taskCreated++;
                    $taskIndex++;
                }

                // Attendance: weekdays only, one record per member per day.
                if ($isWeekend) {
                    continue;
                }
                foreach ($memberIds as $memberIndex => $memberId) {
                    $exists = $db->table('attendances')->where('user_id', $memberId)->where('attendance_date', $ymd)->countAllResults() > 0;
                    if ($exists) {
                        continue;
                    }

                    $pattern = ($offset * 7 + $memberIndex * 5) % 23;
                    $type = 'present';
                    $status = 'approved';
                    $reason = null;
                    $adminNote = self::APPROVAL_NOTES[($offset + $memberIndex) % count(self::APPROVAL_NOTES)];
                    $checkIn = sprintf('%s 07:%02d:00', $ymd, 30 + (($offset + $memberIndex * 5) % 30));

                    if ($isToday) {
                        // Today stays pending so the administrator can confirm it.
                        $status = 'pending';
                        $adminNote = null;
                        if ($memberIndex === 1) {
                            $type = 'leave';
                            $reason = self::LEAVE_REASONS[0];
                            $checkIn = null;
                        } elseif ($memberIndex === 3) {
                            $type = 'leave';
                            $reason = self::LEAVE_REASONS[4];
                            $checkIn = null;
                        }
                    } elseif ($pattern === 3 || $pattern === 13) {
                        $type = 'leave';
                        $status = 'approved';
                        $reason = self::LEAVE_REASONS[($offset + $memberIndex) % count(self::LEAVE_REASONS)];
                        $checkIn = null;
                        $adminNote = self::LEAVE_APPROVAL_NOTES[($offset + $memberIndex) % count(self::LEAVE_APPROVAL_NOTES)];
                    } elseif ($pattern === 7) {
                        $type = 'leave';
                        $status = 'rejected';
                        $reason = self::LEAVE_REASONS[($offset + $memberIndex + 2) % count(self::LEAVE_REASONS)];
                        $checkIn = null;
                        $adminNote = self::REJECTION_NOTES[($offset + $memberIndex) % count(self::REJECTION_NOTES)];
                    } elseif ($pattern === 11) {
                        $type = 'leave';
                        $status = 'pending';
                        $reason = self::LEAVE_REASONS[($offset + $memberIndex + 1) % count(self::LEAVE_REASONS)];
                        $checkIn = null;
                        $adminNote = null;
                    } elseif ($pattern === 17 && $offset > 2) {
                        // Occasional missing day (no record) for realism.
                        continue;
                    }

                    $normalized = AttendanceRules::normalize([
                        'attendance_date' => $ymd,
                        'type'            => $type,
                        'status'          => $status,
                        'check_in_at'     => $checkIn ?? '',
                        'reason'          => $reason ?? '',
                        'admin_note'      => $adminNote ?? '',
                    ], true, false, $now);

                    $entry = $attendanceModel->createEntry($memberId, $adminId, $normalized, true);
                    $createdAttendanceIds[] = (int) $entry['id'];
                    $attendanceCreated++;
                }
            }

            // Holidays within the period.
            $holidays = [
                ['2026-12-24', 'Cuti Bersama Hari Raya Natal'],
                ['2026-12-25', 'Hari Raya Natal'],
            ];
            foreach ($holidays as [$holidayDate, $holidayName]) {
                if ($db->table('holidays')->where('holiday_date', $holidayDate)->countAllResults() > 0) {
                    continue;
                }
                $db->table('holidays')->insert([
                    'holiday_date' => $holidayDate,
                    'name'         => $holidayName,
                    'created_by'   => $adminId,
                    'created_at'   => $now->format('Y-m-d H:i:s'),
                    'updated_at'   => $now->format('Y-m-d H:i:s'),
                ]);
                $createdHolidayIds[] = (int) $db->insertID();
            }

            $announcements = [
                ['Verifikasi Laporan Akhir Bulan', 'Seluruh anggota dimohon menyelesaikan laporan kegiatan bulan ini paling lambat akhir pekan. Pengurus akan melakukan verifikasi setiap hari kerja.', 6],
                ['Perubahan Jadwal Absensi', 'Mulai pekan depan, absensi harian tetap dibuka mulai pukul 07.30 WIB. Pastikan pengajuan izin disertai alasan yang jelas.', 12],
                ['Rapat Evaluasi Mingguan', 'Rapat evaluasi diadakan setiap Jumat pukul 09.00 WIB di ruang rapat utama. Kehadiran seluruh anggota sangat diharapkan.', 20],
                ['Pengingat Kelengkapan Lampiran', 'Setiap laporan tugas yang disetor sebaiknya dilengkapi lampiran bukti berupa foto atau PDF agar proses verifikasi lebih cepat.', 9],
                ['Libur Hari Raya Natal', 'Kantor akan libur pada tanggal 24 dan 25 Desember 2026. Aktivitas absensi kembali berjalan seperti biasa pada hari kerja berikutnya.', 4],
                ['Penilaian Kinerja Bulanan', 'Pengurus akan melakukan rekap penilaian kinerja anggota berdasarkan ketepatan laporan dan kehadiran selama satu bulan terakhir.', 15],
            ];
            foreach ($announcements as [$title, $body, $daysAgo]) {
                $exists = $db->table('announcements')->where('title', $title)->countAllResults() > 0;
                if ($exists) {
                    continue;
                }
                $created = (new DateTimeImmutable($today))->modify("-{$daysAgo} days")->format('Y-m-d 08:00:00');
                $db->table('announcements')->insert([
                    'title'      => $title,
                    'body'       => $body,
                    'is_active'  => 1,
                    'created_by' => $adminId,
                    'created_at' => $created,
                    'updated_at' => $created,
                ]);
                $createdAnnouncementIds[] = (int) $db->insertID();
            }

            $settings->setValue(self::MARKER_KEY, $today);
            $settings->setValue(self::TASK_IDS_KEY, json_encode($createdTaskIds));
            $settings->setValue(self::ATT_IDS_KEY, json_encode($createdAttendanceIds));
            $settings->setValue(self::ANN_IDS_KEY, json_encode($createdAnnouncementIds));
            $settings->setValue(self::HOL_IDS_KEY, json_encode($createdHolidayIds));

            if ($db->transStatus() === false) {
                throw new RuntimeException('Transaksi seeder demo gagal.');
            }
            $db->transCommit();
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }

        echo "Seeder demo 30 hari selesai: {$taskCreated} tugas, {$attendanceCreated} absensi, " . count($createdAnnouncementIds) . " pengumuman, dan " . count($createdHolidayIds) . " hari libur ditambahkan.\n";
    }

    private function cleanupPreviousDemoRows(SettingModel $settings): void
    {
        $db = $this->db;

        $taskIds = $this->decodeIds($settings->getValue(self::TASK_IDS_KEY, ''));
        $attendanceIds = $this->decodeIds($settings->getValue(self::ATT_IDS_KEY, ''));
        $announcementIds = $this->decodeIds($settings->getValue(self::ANN_IDS_KEY, ''));
        $holidayIds = $this->decodeIds($settings->getValue(self::HOL_IDS_KEY, ''));

        if ($taskIds !== []) {
            $paths = $db->table('tasks')->select('attachment_path')->whereIn('id', $taskIds)->get()->getResultArray();
            $db->table('task_logs')->whereIn('task_id', $taskIds)->delete();
            $db->table('tasks')->whereIn('id', $taskIds)->delete();
            foreach ($paths as $row) {
                if (! empty($row['attachment_path'])) {
                    remove_task_attachment((string) $row['attachment_path']);
                }
            }
        }
        if ($attendanceIds !== []) {
            $db->table('attendance_logs')->whereIn('attendance_id', $attendanceIds)->delete();
            $db->table('attendances')->whereIn('id', $attendanceIds)->delete();
        }
        if ($announcementIds !== []) {
            $db->table('announcements')->whereIn('id', $announcementIds)->delete();
        }
        if ($holidayIds !== []) {
            $db->table('holidays')->whereIn('id', $holidayIds)->delete();
        }
    }

    /**
     * @return list<int>
     */
    private function decodeIds(string $json): array
    {
        if ($json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $decoded), static fn (int $id): bool => $id > 0));
    }

    private function verifiedAt(string $completedAt, DateTimeImmutable $now): string
    {
        $verified = date('Y-m-d H:i:s', strtotime($completedAt . ' +4 hours'));

        return $verified > $now->format('Y-m-d H:i:s') ? $now->format('Y-m-d H:i:s') : $verified;
    }

    /**
     * Each task gets its own physical file so deleting or replacing one task's
     * attachment never breaks another task's attachment.
     */
    private function copyAttachment(string $uploadDir, string $sourceName, string $extension): string
    {
        $target = bin2hex(random_bytes(16)) . '.' . $extension;
        if (! copy($uploadDir . '/' . $sourceName, $uploadDir . '/' . $target)) {
            throw new RuntimeException('Gagal menyalin lampiran demo.');
        }

        return $target;
    }

    private function createSamplePng(string $uploadDir): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $fileName = bin2hex(random_bytes(16)) . '.png';
        $fullPath = $uploadDir . '/' . $fileName;
        $img = imagecreatetruecolor(480, 280);
        if ($img === false) {
            return null;
        }
        $bg = imagecolorallocate($img, 239, 244, 247);
        $header = imagecolorallocate($img, 0, 104, 122);
        $card = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 23, 28, 30);
        imagefill($img, 0, 0, $bg);
        imagefilledrectangle($img, 0, 0, 480, 52, $header);
        imagefilledrectangle($img, 24, 72, 456, 252, $card);
        imagestring($img, 5, 24, 18, 'TugasMOT - Bukti Lampiran Demo', $card);
        imagestring($img, 4, 42, 110, 'Lampiran bukti laporan kegiatan harian', $ink);
        imagestring($img, 3, 42, 146, 'Penyimpanan privat: writable/uploads/tasks/', $ink);
        imagepng($img, $fullPath);
        imagedestroy($img);

        return is_file($fullPath) ? $fileName : null;
    }

    private function createSamplePdf(string $uploadDir): ?string
    {
        $fileName = bin2hex(random_bytes(16)) . '.pdf';
        $fullPath = $uploadDir . '/' . $fileName;
        $stream = "BT /F1 14 Tf 50 740 Td (TugasMOT - Lampiran Demo PDF) Tj 0 -24 Td (Dokumen pendukung laporan kegiatan) Tj ET";
        $len = strlen($stream);
        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1, $total = count($objects); $i <= $total; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return file_put_contents($fullPath, $pdf) !== false ? $fileName : null;
    }
}
