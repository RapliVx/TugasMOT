<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $existingAdmin = $this->db->table('users')
            ->where('email', 'admin@tugasmot.local')
            ->get()
            ->getRowArray();

        if ($existingAdmin !== null) {
            $memberIds = $this->seedMembers(date('Y-m-d H:i:s'), (int) $existingAdmin['id']);
            $this->seedTeacher($memberIds);
            return;
        }

        $now       = date('Y-m-d H:i:s');
        $today1    = date('Y-m-d 09:15:00');
        $today2    = date('Y-m-d 11:30:00');
        $yesterday = date('Y-m-d 15:40:00', strtotime('-1 day'));
        $twoDays   = date('Y-m-d 10:20:00', strtotime('-2 days'));

        $usersTable = $this->db->table('users');

        $usersTable->insert([
            'name'          => 'Pengurus Utama',
            'username'      => 'admin',
            'email'         => 'admin@tugasmot.local',
            'password_hash' => password_hash('admin123', PASSWORD_ARGON2ID),
            'role'          => 'supervisor',
            'is_coordinator' => 1,
            'is_active'     => 1,
            'created_at'    => $twoDays,
            'updated_at'    => $twoDays,
        ]);
        $adminId = (int) $this->db->insertID();

        $memberIds = $this->seedMembers($twoDays, $adminId);
        $this->seedTeacher($memberIds);
        $user1Id = $memberIds[0];
        $user2Id = $memberIds[1];

        $uploadDir = WRITEPATH . 'uploads/tasks';
        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $pngFileName = $this->createSamplePng($uploadDir);
        $pdfFileName = $this->createSamplePdf($uploadDir);

        $tasksData = [
            [
                'user_id'         => $user1Id,
                'title'           => 'Rekapitulasi Absensi Mingguan',
                'description'     => 'Mengumpulkan daftar hadir rapat koordinasi dan mengecek ketidaksesuaian jam masuk seluruh divisi.',
                'attachment_path' => $pngFileName,
                'attachment_name' => 'bukti-rekap-absensi.png',
                'attachment_mime' => 'image/png',
                'completed_at'    => $today1,
                'status'          => 'pending',
                'admin_note'      => null,
                'verified_by'     => null,
                'verified_at'     => null,
                'created_at'      => $today1,
                'updated_at'      => $today1,
            ],
            [
                'user_id'         => $user1Id,
                'title'           => 'Pembaruan Inventaris Gudang Alat',
                'description'     => 'Mencatat ulang jumlah proyektor, kabel HDMI, dan perangkat audio setelah kegiatan seminar selesai.',
                'attachment_path' => null,
                'attachment_name' => null,
                'attachment_mime' => null,
                'completed_at'    => $yesterday,
                'status'          => 'approved',
                'admin_note'      => 'Data inventaris lengkap dan sesuai dengan catatan peminjaman.',
                'verified_by'     => $adminId,
                'verified_at'     => $now,
                'created_at'      => $yesterday,
                'updated_at'      => $now,
            ],
            [
                'user_id'         => $user1Id,
                'title'           => 'Notulensi Rapat Anggaran Triwulan',
                'description'     => 'Menyusun ringkasan keputusan anggaran operasional serta daftar tindak lanjut tiap koordinator.',
                'attachment_path' => null,
                'attachment_name' => null,
                'attachment_mime' => null,
                'completed_at'    => $twoDays,
                'status'          => 'revision',
                'admin_note'      => 'Mohon lampirkan salinan nota pembelian konsumsi rapat yang ditandatangani.',
                'verified_by'     => $adminId,
                'verified_at'     => $yesterday,
                'created_at'      => $twoDays,
                'updated_at'      => $yesterday,
            ],
            [
                'user_id'         => $user2Id,
                'title'           => 'Arsip Surat Tugas Lapangan',
                'description'     => 'Memindai surat tugas kunjungan mitra dan menyusun nomor register untuk arsip bulan berjalan.',
                'attachment_path' => $pdfFileName,
                'attachment_name' => 'arsip-surat-tugas.pdf',
                'attachment_mime' => 'application/pdf',
                'completed_at'    => $today2,
                'status'          => 'pending',
                'admin_note'      => null,
                'verified_by'     => null,
                'verified_at'     => null,
                'created_at'      => $today2,
                'updated_at'      => $today2,
            ],
            [
                'user_id'         => $user2Id,
                'title'           => 'Pengecekan Kebersihan Ruang Kerja',
                'description'     => 'Memastikan ruang arsip, meja rapat, dan perangkat printer dalam kondisi siap pakai untuk pekan depan.',
                'attachment_path' => null,
                'attachment_name' => null,
                'attachment_mime' => null,
                'completed_at'    => $yesterday,
                'status'          => 'approved',
                'admin_note'      => 'Kondisi ruangan sudah dicek dan sesuai daftar periksa.',
                'verified_by'     => $adminId,
                'verified_at'     => $now,
                'created_at'      => $yesterday,
                'updated_at'      => $now,
            ],
            [
                'user_id'         => $user2Id,
                'title'           => 'Laporan Distribusi Perlengkapan',
                'description'     => 'Mendistribusikan perlengkapan kerja ke lima posko lapangan serta mencatat nama penerima.',
                'attachment_path' => null,
                'attachment_name' => null,
                'attachment_mime' => null,
                'completed_at'    => $twoDays,
                'status'          => 'revision',
                'admin_note'      => 'Lengkapi rincian jumlah barang yang diterima pada posko ketiga.',
                'verified_by'     => $adminId,
                'verified_at'     => $yesterday,
                'created_at'      => $twoDays,
                'updated_at'      => $yesterday,
            ],
        ];

        $tasksTable = $this->db->table('tasks');
        $logsTable  = $this->db->table('task_logs');

        foreach ($tasksData as $task) {
            $tasksTable->insert($task);
            $taskId = (int) $this->db->insertID();

            $logsTable->insert([
                'task_id'    => $taskId,
                'actor_id'   => $task['user_id'],
                'action'     => 'created',
                'old_status' => null,
                'new_status' => 'pending',
                'note'       => 'Tugas disetor oleh anggota.',
                'ip_address' => '127.0.0.1',
                'created_at' => $task['created_at'],
            ]);

            if ($task['status'] !== 'pending') {
                $logsTable->insert([
                    'task_id'    => $taskId,
                    'actor_id'   => $adminId,
                    'action'     => $task['status'],
                    'old_status' => 'pending',
                    'new_status' => $task['status'],
                    'note'       => $task['admin_note'],
                    'ip_address' => '127.0.0.1',
                    'created_at' => $task['verified_at'] ?? $now,
                ]);
            }
        }
    }

    /**
     * Ensure every canonical demo member exists without changing existing accounts.
     *
     * @return list<int>
     */
    private function seedMembers(string $createdAt, int $supervisorId): array
    {
        $memberSeeds = [
            ['Rusdi', 'rusdi', 'rusdi@tugasmot.local'],
            ['Fuad', 'fuad', 'fuad@tugasmot.local'],
            ['Bima', 'bima', 'bima@tugasmot.local'],
            ['Rifqy', 'rifqy', 'rifqy@tugasmot.local'],
            ['Noval', 'noval', 'noval@tugasmot.local'],
        ];
        $usersTable = $this->db->table('users');
        $memberIds = [];

        foreach ($memberSeeds as [$name, $username, $email]) {
            $existing = $usersTable->groupStart()
                ->where('username', $username)
                ->orWhere('email', $email)
                ->groupEnd()
                ->get()
                ->getRowArray();
            if ($existing !== null) {
                if (in_array($existing['role'] ?? '', ['student', 'user'], true)) {
                    $memberIds[] = (int) $existing['id'];
                }
                continue;
            }

            $usersTable->insert([
                'name'          => $name,
                'username'      => $username,
                'email'         => $email,
                'password_hash' => password_hash('user123', PASSWORD_ARGON2ID),
                'role'          => 'student',
                'supervisor_id' => $supervisorId,
                'is_active'     => 1,
                'created_at'    => $createdAt,
                'updated_at'    => $createdAt,
            ]);
            $memberIds[] = (int) $this->db->insertID();
        }

        return $memberIds;
    }

    /** @param list<int> $memberIds */
    private function seedTeacher(array $memberIds): void
    {
        $teacher = $this->db->table('users')->groupStart()
            ->where('username', 'guru')
            ->orWhere('email', 'guru@tugasmot.local')
            ->groupEnd()->get()->getRowArray();

        if ($teacher === null) {
            $now = date('Y-m-d H:i:s');
            $this->db->table('users')->insert([
                'name' => 'Guru Pembimbing Demo',
                'username' => 'guru',
                'email' => 'guru@tugasmot.local',
                'password_hash' => password_hash('guru123', PASSWORD_ARGON2ID),
                'role' => 'teacher',
                'is_coordinator' => 0,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $teacher = ['id' => (int) $this->db->insertID(), 'role' => 'teacher', 'is_active' => 1];
        }

        // Do not repurpose existing accounts or replace an existing assignment.
        if ($teacher['role'] !== 'teacher' || (int) $teacher['is_active'] !== 1 || $memberIds === []) {
            return;
        }
        $this->db->table('users')->whereIn('id', $memberIds)
            ->whereIn('role', ['student', 'user'])->where('teacher_id', null)
            ->set('teacher_id', (int) $teacher['id'])
            ->set('auth_version', 'auth_version + 1', false)
            ->set('updated_at', date('Y-m-d H:i:s'))->update();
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

        $bg     = imagecolorallocate($img, 239, 244, 247);
        $header = imagecolorallocate($img, 0, 104, 122);
        $accent = imagecolorallocate($img, 133, 83, 35);
        $card   = imagecolorallocate($img, 255, 255, 255);
        $ink    = imagecolorallocate($img, 23, 28, 30);

        imagefill($img, 0, 0, $bg);
        imagefilledrectangle($img, 0, 0, 480, 52, $header);
        imagefilledrectangle($img, 24, 72, 456, 252, $card);
        imagefilledrectangle($img, 24, 72, 456, 78, $accent);

        imagestring($img, 5, 24, 18, 'TugasMOT - Bukti Lampiran Contoh', $card);
        imagestring($img, 4, 42, 104, 'Rekapitulasi Absensi Mingguan', $ink);
        imagestring($img, 3, 42, 138, 'Status lampiran: Gambar PNG tervalidasi', $ink);
        imagestring($img, 3, 42, 166, 'Penyimpanan privat: writable/uploads/tasks/', $ink);

        imagepng($img, $fullPath);
        imagedestroy($img);

        return is_file($fullPath) ? $fileName : null;
    }

    private function createSamplePdf(string $uploadDir): ?string
    {
        $fileName = bin2hex(random_bytes(16)) . '.pdf';
        $fullPath = $uploadDir . '/' . $fileName;

        $stream = "BT /F1 14 Tf 50 740 Td (TugasMOT - Contoh Lampiran PDF) Tj 0 -24 Td (Arsip Surat Tugas Lapangan) Tj ET";
        $len    = strlen($stream);

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf     = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }

        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1, $total = count($objects); $i <= $total; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF\n";

        return file_put_contents($fullPath, $pdf) !== false ? $fileName : null;
    }
}
