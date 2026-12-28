<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

final class VisitWorkflowTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const SUPERVISOR = 1;
    private const STUDENT_A = 2;
    private const STUDENT_B = 3;
    private const TEACHER = 40;
    private const OTHER_TEACHER = 41;
    private const OTHER_SUPERVISOR = 42;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATTENDANCE_TEST_DB') !== '1') {
            $this->markTestSkipped('Disposable MariaDB required.');
        }
        require_once __DIR__ . '/AttendanceFixture.php';
        AttendanceFixture::prepare();
        $db = Database::connect();
        $this->assertSame('attendance_test', $db->database);

        foreach (['pkl_visit_logs', 'pkl_visit_signatures', 'pkl_visit_students', 'pkl_visits'] as $table) {
            $db->table($table)->emptyTable();
        }
        foreach ([
            [self::TEACHER, 'guru_uji', 'Guru Uji', 'teacher'],
            [self::OTHER_TEACHER, 'guru_lain', 'Guru Lain', 'teacher'],
            [self::OTHER_SUPERVISOR, 'pembimbing_lain', 'Pembimbing Lain', 'supervisor'],
        ] as [$id, $username, $name, $role]) {
            $row = [
                'name' => $name, 'username' => $username, 'email' => $username . '@example.test',
                'role' => $role, 'is_active' => 1, 'is_coordinator' => 0, 'auth_version' => 0,
                'teacher_id' => null, 'supervisor_id' => null,
            ];
            if ($db->table('users')->where('id', $id)->countAllResults() === 0) {
                $db->table('users')->insert($row + [
                    'id' => $id,
                    'password_hash' => password_hash('attendance-test-only', PASSWORD_DEFAULT),
                    'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
                ]);
            } else {
                $db->table('users')->where('id', $id)->update($row);
            }
        }
        $db->table('users')->whereIn('id', [self::STUDENT_A, self::STUDENT_B])->update([
            'teacher_id' => self::TEACHER,
            'supervisor_id' => self::SUPERVISOR,
        ]);
    }

    private function asUser(int $id, string $role): self
    {
        $hash = csrf_hash();
        $this->withHeaders([csrf_header() => $hash]);
        return $this->withSession([
            csrf_token() => $hash,
            'user_id' => $id,
            'role' => $role,
            'auth_version' => 0,
            'is_logged_in' => true,
        ]);
    }

    private function pngDataUrl(): string
    {
        $image = imagecreatetruecolor(240, 100);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 20, 40, 60);
        imagefilledrectangle($image, 0, 0, 240, 100, $white);
        imageline($image, 20, 70, 180, 30, $ink);
        imageline($image, 30, 60, 200, 60, $ink);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        return 'data:image/png;base64,' . base64_encode((string) $bytes);
    }

    public function testFullDualSignatureRevisionAndAuditLifecycle(): void
    {
        // Students cannot access visits API or options.
        $this->asUser(self::STUDENT_A, 'student')->get('api/visits')->assertStatus(403);
        $this->asUser(self::SUPERVISOR, 'supervisor')->get('api/visits/options')->assertStatus(403);

        // Teacher options return paired supervisor and assigned students.
        $opts = $this->asUser(self::TEACHER, 'teacher')->get('api/visits/options');
        $opts->assertStatus(200);
        $supList = json_decode($opts->getJSON(), true)['supervisors'];
        $this->assertCount(1, $supList);
        $this->assertSame(self::SUPERVISOR, (int) $supList[0]['id']);
        $this->assertCount(2, $supList[0]['students']);

        // Stage 1: Teacher publishes scheduled visit with agenda (no result yet).
        $created = $this->asUser(self::TEACHER, 'teacher')->post('api/visits', [
            'visit_date' => '2026-12-29',
            'supervisor_id' => (string) self::SUPERVISOR,
            'student_ids' => self::STUDENT_A . ',' . self::STUDENT_B,
            'location' => 'PT Uji Nusantara',
            'agenda' => 'Monitoring awal pelaksanaan PKL dua siswa.',
        ]);
        $created->assertStatus(201);
        $visit = json_decode($created->getJSON(), true)['visit'];
        $visitId = (int) $visit['id'];
        $this->assertSame('scheduled', $visit['status']);
        $this->assertSame(1, $visit['version']);
        $this->assertNull($visit['summary']);
        $this->assertFalse($visit['teacher_signature_valid']);

        // Unrelated teacher/supervisor cannot view this visit.
        $this->asUser(self::OTHER_TEACHER, 'teacher')->get("api/visits/{$visitId}")->assertStatus(403);
        $this->asUser(self::OTHER_SUPERVISOR, 'supervisor')->get("api/visits/{$visitId}")->assertStatus(403);

        // Supervisor sees scheduled visit in list and notification, but cannot sign before result & teacher signature.
        $supSchedList = json_decode($this->asUser(self::SUPERVISOR, 'supervisor')->get('api/visits')->getJSON(), true);
        $this->assertSame(1, $supSchedList['total']);
        $this->assertSame('scheduled', $supSchedList['visits'][0]['status']);
        $schedNotif = json_decode($this->asUser(self::SUPERVISOR, 'supervisor')->get('api/notifications')->getJSON(), true);
        $this->assertContains('visit_scheduled', array_column($schedNotif['items'], 'kind'));
        $this->asUser(self::SUPERVISOR, 'supervisor')->post("api/visits/{$visitId}/sign", [
            'version' => '1',
            'signature' => $this->pngDataUrl(),
        ])->assertStatus(409);

        // Teacher cannot sign while result summary is still empty.
        $this->asUser(self::TEACHER, 'teacher')->post("api/visits/{$visitId}/sign", [
            'version' => '1',
            'signature' => $this->pngDataUrl(),
        ])->assertStatus(409);

        // Stage 3: Teacher writes result (transitions scheduled -> draft, version 2).
        $written = $this->asUser(self::TEACHER, 'teacher')->post("api/visits/{$visitId}", [
            'version' => '1',
            'mode' => 'result',
            'visit_date' => '2026-12-20',
            'supervisor_id' => (string) self::SUPERVISOR,
            'student_ids' => self::STUDENT_A . ',' . self::STUDENT_B,
            'location' => 'PT Uji Nusantara',
            'agenda' => 'Monitoring awal pelaksanaan PKL dua siswa.',
            'summary' => 'Kedua siswa hadir rutin dan menyelesaikan modul awal.',
            'follow_up' => 'Evaluasi mingguan bersama pembimbing.',
        ]);
        $written->assertStatus(200);
        $visit = json_decode($written->getJSON(), true)['visit'];
        $this->assertSame('draft', $visit['status']);
        $this->assertSame(2, $visit['version']);
        $this->assertFalse($visit['teacher_signature_valid']);

        // Unpublished result draft is hidden from supervisor until teacher signs.
        $supDraftList = json_decode($this->asUser(self::SUPERVISOR, 'supervisor')->get('api/visits')->getJSON(), true);
        $this->assertSame(0, $supDraftList['total']);
        $this->asUser(self::SUPERVISOR, 'supervisor')->get("api/visits/{$visitId}")->assertStatus(403);
        $this->asUser(self::SUPERVISOR, 'supervisor')->get("visits/{$visitId}/print")->assertStatus(403);

        // Stage 4a: Teacher signs draft -> pending_supervisor.
        $signedByTeacher = $this->asUser(self::TEACHER, 'teacher')->post("api/visits/{$visitId}/sign", [
            'version' => '2',
            'signature' => $this->pngDataUrl(),
        ]);
        $signedByTeacher->assertStatus(200);
        $visit = json_decode($signedByTeacher->getJSON(), true)['visit'];
        $this->assertSame('pending_supervisor', $visit['status']);
        $this->assertTrue($visit['teacher_signature_valid']);
        $oldTeacherSigId = (int) $visit['teacher_signature']['id'];

        // Notification & dashboard KPI surface pending visit for supervisor.
        $notif = $this->asUser(self::SUPERVISOR, 'supervisor')->get('api/notifications');
        $notif->assertStatus(200);
        $this->assertContains('visit_pending', array_column(json_decode($notif->getJSON(), true)['items'], 'kind'));
        $dash = $this->asUser(self::SUPERVISOR, 'supervisor')->get('api/admin/dashboard');
        $dash->assertStatus(200);
        $this->assertSame(1, (int) json_decode($dash->getJSON(), true)['kpi']['pending_visits']);

        // Supervisor requests revision without feedback -> 422.
        $this->asUser(self::SUPERVISOR, 'supervisor')->post("api/visits/{$visitId}/revision", [
            'version' => '2',
            'supervisor_feedback' => '   ',
        ])->assertStatus(422);

        // Supervisor requests revision with feedback -> version 3, old teacher signature invalidated.
        $revised = $this->asUser(self::SUPERVISOR, 'supervisor')->post("api/visits/{$visitId}/revision", [
            'version' => '2',
            'supervisor_feedback' => 'Mohon lengkapi detail progres modul.',
        ]);
        $revised->assertStatus(200);
        $visit = json_decode($revised->getJSON(), true)['visit'];
        $this->assertSame('revision', $visit['status']);
        $this->assertSame(3, $visit['version']);
        $this->assertFalse($visit['teacher_signature_valid']);
        $this->asUser(self::TEACHER, 'teacher')->get("files/visit-signature/{$oldTeacherSigId}")->assertStatus(404);

        // Teacher updates & signs again -> version 4, pending_supervisor.
        $resubmitted = $this->asUser(self::TEACHER, 'teacher')->post("api/visits/{$visitId}", [
            'version' => '3',
            'mode' => 'result',
            'visit_date' => '2026-12-20',
            'supervisor_id' => (string) self::SUPERVISOR,
            'student_ids' => self::STUDENT_A . ',' . self::STUDENT_B,
            'location' => 'PT Uji Nusantara',
            'agenda' => 'Monitoring awal pelaksanaan PKL dua siswa.',
            'summary' => 'Monitoring lengkap progres modul API dan dokumentasi.',
            'follow_up' => 'Lanjutkan pengujian akhir.',
            'signature' => $this->pngDataUrl(),
        ]);
        $resubmitted->assertStatus(200);
        $visit = json_decode($resubmitted->getJSON(), true)['visit'];
        $this->assertSame('pending_supervisor', $visit['status']);
        $this->assertSame(4, $visit['version']);
        $this->assertTrue($visit['teacher_signature_valid']);
        $this->assertNull($visit['supervisor_feedback']);

        // Supervisor signs -> completed, both signatures active and private.
        $completed = $this->asUser(self::SUPERVISOR, 'supervisor')->post("api/visits/{$visitId}/sign", [
            'version' => '4',
            'signature' => $this->pngDataUrl(),
            'supervisor_feedback' => 'Sesuai dengan kegiatan di lapangan.',
        ]);
        $completed->assertStatus(200);
        $visit = json_decode($completed->getJSON(), true)['visit'];
        $this->assertSame('completed', $visit['status']);
        $this->assertTrue($visit['teacher_signature_valid']);
        $this->assertTrue($visit['supervisor_signature_valid']);
        $this->assertSame('Sesuai dengan kegiatan di lapangan.', $visit['supervisor_feedback']);

        // Active signature PNG is accessible to teacher & supervisor, blocked for student & unrelated users.
        $sigUrl = ltrim((string) $visit['supervisor_signature']['url'], '/');
        $imgResp = $this->asUser(self::TEACHER, 'teacher')->get($sigUrl);
        $imgResp->assertStatus(200);
        $this->assertStringContainsString('no-store', $imgResp->response()->getHeaderLine('Cache-Control'));
        $this->asUser(self::STUDENT_A, 'student')->get($sigUrl)->assertStatus(404);
        $this->asUser(self::OTHER_TEACHER, 'teacher')->get($sigUrl)->assertStatus(404);

        // Completed visit is locked against further edits or deletion.
        $this->asUser(self::TEACHER, 'teacher')->post("api/visits/{$visitId}", [
            'version' => '4',
            'mode' => 'result',
            'visit_date' => '2026-12-20',
            'supervisor_id' => (string) self::SUPERVISOR,
            'student_ids' => (string) self::STUDENT_A,
            'agenda' => 'Monitoring awal pelaksanaan PKL dua siswa.',
            'summary' => 'Mencoba mengubah dokumen yang sudah sah.',
        ])->assertStatus(409);
        $this->asUser(self::TEACHER, 'teacher')->post("api/visits/{$visitId}/delete")->assertStatus(409);

        // Printable Berita Acara contains Agenda, Hasil Kunjungan, both signatures, and student names.
        $print = $this->asUser(self::TEACHER, 'teacher')->get("visits/{$visitId}/print");
        $print->assertStatus(200);
        $html = $print->response()->getBody();
        $this->assertStringContainsString('Berita Acara Kunjungan PKL', $html);
        $this->assertStringContainsString('Diterbitkan oleh (Guru Pembimbing):', $html);
        $this->assertStringContainsString('Mengetahui / Pengesah (Pembimbing PKL):', $html);
        $this->assertStringContainsString('Agenda / Tujuan Kunjungan', $html);
        $this->assertStringContainsString('Hasil Kunjungan (Guru Pembimbing)', $html);
        $this->assertStringContainsString('Siswa Uji Satu', $html);
        $this->assertStringContainsString($visit['teacher_signature']['url'], $html);
        $this->assertStringContainsString($visit['supervisor_signature']['url'], $html);
        $this->asUser(self::STUDENT_A, 'student')->get("visits/{$visitId}/print")->assertStatus(403);

        // Unified audit feed exposes visit entries for staff, hidden for student.
        $audit = $this->asUser(self::TEACHER, 'teacher')->get('api/admin/audit?type=visit');
        $audit->assertStatus(200);
        $auditJson = json_decode($audit->getJSON(), true);
        $this->assertGreaterThanOrEqual(6, $auditJson['total']);
        foreach ($auditJson['entries'] as $entry) {
            $this->assertSame('Guru Uji', $entry['owner_name']);
        }
        $studentAudit = $this->asUser(self::STUDENT_A, 'student')->get('api/audit?type=visit');
        $studentAudit->assertStatus(200);
        $this->assertSame(0, json_decode($studentAudit->getJSON(), true)['total']);
    }

    public function testScheduledVisitCanBeDeletedByIssuingTeacher(): void
    {
        $created = $this->asUser(self::TEACHER, 'teacher')->post('api/visits', [
            'visit_date' => '2026-12-29',
            'supervisor_id' => (string) self::SUPERVISOR,
            'student_ids' => (string) self::STUDENT_A,
            'agenda' => 'Jadwal kunjungan sementara yang akan dihapus.',
        ]);
        $created->assertStatus(201);
        $id = (int) json_decode($created->getJSON(), true)['visit']['id'];

        $this->asUser(self::OTHER_TEACHER, 'teacher')->post("api/visits/{$id}/delete")->assertStatus(403);
        $this->asUser(self::TEACHER, 'teacher')->post("api/visits/{$id}/delete")->assertStatus(200);
        $this->asUser(self::TEACHER, 'teacher')->get("api/visits/{$id}")->assertStatus(404);
    }
}
