<?php

use App\Libraries\AttendanceRules;
use App\Libraries\AttendanceSignature;
use App\Libraries\PklAccess;
use App\Models\AttendanceModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/** Opt-in only: never connects these fixtures to the main application database. */
final class PklWorkflowTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const SUPERVISOR = 901;
    private const OTHER_SUPERVISOR = 902;
    private const TEACHER = 903;
    private const STUDENT = 904;
    private const OTHER_STUDENT = 905;
    private const OTHER_TEACHER = 906;

    protected $db;
    private AttendanceModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATTENDANCE_TEST_DB') !== '1') {
            $this->markTestSkipped('Requires disposable attendance_test MariaDB.');
        }
        require_once __DIR__ . '/AttendanceFixture.php';
        AttendanceFixture::prepare();
        $this->db = Database::connect('tests');
        $this->assertSame('attendance_test', $this->db->database);
        $this->assertSame('tugasmot-attendance-test-db', $this->db->hostname);
        $this->assertTrue($this->db->tableExists('attendance_signatures'));
        $this->db->transBegin();
        foreach ([
            self::SUPERVISOR => 'supervisor', self::OTHER_SUPERVISOR => 'supervisor',
            self::TEACHER => 'teacher', self::OTHER_TEACHER => 'teacher',
            self::STUDENT => 'student', self::OTHER_STUDENT => 'student',
        ] as $id => $role) {
            $this->db->table('users')->insert([
                'id' => $id, 'name' => 'PKL Uji ' . $id, 'username' => 'pkltest' . $id,
                'email' => 'pkltest' . $id . '@example.test',
                'password_hash' => password_hash('pkl-test-only', PASSWORD_DEFAULT),
                'role' => $role, 'is_active' => 1, 'auth_version' => 0,
                // Coordinator privileges must never bypass the student's assignment.
                'is_coordinator' => $id === self::SUPERVISOR ? 1 : 0,
                'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
            ]);
        }
        $this->db->table('users')->where('id', self::STUDENT)->update([
            'supervisor_id' => self::SUPERVISOR, 'teacher_id' => self::TEACHER,
        ]);
        $this->db->table('users')->where('id', self::OTHER_STUDENT)->update([
            'supervisor_id' => self::OTHER_SUPERVISOR, 'teacher_id' => self::OTHER_TEACHER,
        ]);
        $this->model = new AttendanceModel();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->transRollback();
            $this->db->resetTransStatus();
        }
        parent::tearDown();
    }

    private function asUser(int $id, string $role): self
    {
        $hash = csrf_hash();
        $session = [csrf_token() => $hash, 'user_id' => $id, 'role' => $role,
            'user_name' => 'PKL Uji ' . $id, 'is_logged_in' => true, 'auth_version' => 0];
        session()->set($session);
        return $this->withHeaders([csrf_header() => $hash])->withSession($session);
    }

    private function createEntry(int $student = self::STUDENT, array $changes = []): array
    {
        $data = AttendanceRules::normalize(array_replace([
            'attendance_date' => '2026-12-20', 'type' => 'present', 'status' => 'pending',
            'check_in_at' => '2026-12-20T08:00', 'admin_note' => 'Catatan pengujian PKL',
        ], $changes), true, false);
        $actor = $student === self::STUDENT ? self::SUPERVISOR : self::OTHER_SUPERVISOR;
        return $this->model->createEntry($student, $actor, $data, true);
    }

    private function drawing(): string
    {
        $image = imagecreatetruecolor(640, 240);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $ink = imagecolorallocate($image, 20, 35, 45);
        imagesetthickness($image, 4);
        imageline($image, 30, 150, 160, 40, $ink);
        imageline($image, 160, 40, 290, 165, $ink);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        return 'data:image/png;base64,' . base64_encode($png);
    }

    public function testAssignedSupervisorSignsAttendanceAndAuditAtomically(): void
    {
        $entry = $this->createEntry();
        $signed = $this->model->signEntry((int) $entry['id'], self::SUPERVISOR, 1, AttendanceSignature::png($this->drawing()));
        $this->assertSame('approved', $signed['status']);
        $this->assertSame(2, (int) $signed['version']);
        $this->assertTrue($signed['signature_valid']);
        $this->assertSame('PKL Uji ' . self::SUPERVISOR, $signed['signed_by_name']);
        $this->assertNotEmpty($signed['signed_at']);
        $this->assertSame('/files/attendance-signature/' . $signed['signature_id'], $signed['signature_url']);
        $this->assertArrayNotHasKey('signature_png', $signed);
        $history = $this->model->history((int) $entry['id']);
        $this->assertCount(2, $history);
        $this->assertSame('signed', $history[1]['action']);
        $this->assertSame((int) $signed['signature_id'], (int) $history[1]['after_data']['signature_id']);
        $this->assertSame('pending', $history[1]['before_data']['status']);
    }

    public function testReSigningOrStaleVersionDoesNotCreateExtraSignature(): void
    {
        $entry = $this->createEntry();
        $this->model->signEntry((int) $entry['id'], self::SUPERVISOR, 1, AttendanceSignature::png($this->drawing()));
        foreach ([1, 2] as $version) {
            try {
                $this->model->signEntry((int) $entry['id'], self::SUPERVISOR, $version, AttendanceSignature::png($this->drawing()));
                $this->fail('Duplicate signature was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame(409, $exception->getCode());
            }
        }
        $this->assertSame(1, $this->db->table('attendance_signatures')->where('attendance_id', $entry['id'])->countAllResults());
        $this->assertCount(2, $this->model->history((int) $entry['id']));
    }

    public function testTeacherStudentAndUnassignedSupervisorCannotSign(): void
    {
        $entry = $this->createEntry();
        foreach ([self::TEACHER, self::STUDENT, self::OTHER_SUPERVISOR] as $actor) {
            try {
                $this->model->signEntry((int) $entry['id'], $actor, 1, AttendanceSignature::png($this->drawing()));
                $this->fail('Unauthorized signer was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame(403, $exception->getCode());
            }
        }
        $this->assertFalse($this->model->getEntry((int) $entry['id'])['signature_valid']);
        $this->assertCount(1, $this->model->history((int) $entry['id']));
    }

    public function testCorrectionInvalidatesImageButPreservesOldSignatureAndAudit(): void
    {
        $entry = $this->createEntry();
        $signed = $this->model->signEntry((int) $entry['id'], self::SUPERVISOR, 1, AttendanceSignature::png($this->drawing()));
        $corrected = $this->model->updateEntry((int) $entry['id'], self::SUPERVISOR, 2, AttendanceRules::normalize([
            'attendance_date' => '2026-12-20', 'type' => 'present', 'status' => 'approved',
            'check_in_at' => '2026-12-20T08:05', 'admin_note' => 'Koreksi jam masuk',
        ], true, false));
        $this->assertFalse($corrected['signature_valid']);
        $this->assertNull($corrected['signature_url']);
        $this->assertSame(1, $this->db->table('attendance_signatures')->where('attendance_id', $entry['id'])->countAllResults());
        $this->asUser(self::STUDENT, 'student')->get('files/attendance-signature/' . $signed['signature_id'])->assertStatus(404);
        $resigned = $this->model->signEntry((int) $entry['id'], self::SUPERVISOR, 3, AttendanceSignature::png($this->drawing()));
        $this->assertTrue($resigned['signature_valid']);
        $this->assertNotSame($signed['signature_id'], $resigned['signature_id']);
        $this->assertCount(4, $this->model->history((int) $entry['id']));
    }

    public function testCurrentImageIsPrivateToStudentAndAssignedStaff(): void
    {
        $entry = $this->createEntry();
        $signed = $this->model->signEntry((int) $entry['id'], self::SUPERVISOR, 1, AttendanceSignature::png($this->drawing()));
        $path = 'files/attendance-signature/' . $signed['signature_id'];
        foreach ([[self::STUDENT, 'student'], [self::TEACHER, 'teacher'], [self::SUPERVISOR, 'supervisor']] as [$id, $role]) {
            $this->asUser($id, $role)->get($path)->assertStatus(200);
        }
        foreach ([[self::OTHER_STUDENT, 'student'], [self::OTHER_TEACHER, 'teacher'], [self::OTHER_SUPERVISOR, 'supervisor']] as [$id, $role]) {
            $this->asUser($id, $role)->get($path)->assertStatus(404);
        }
    }

    public function testCoordinatorCannotBypassStudentScopeAndTeacherIsReadOnly(): void
    {
        $this->asUser(self::SUPERVISOR, 'supervisor');
        $this->assertTrue(PklAccess::isCoordinator());
        $this->assertTrue(PklAccess::canViewStudent(self::STUDENT));
        $this->assertFalse(PklAccess::canViewStudent(self::OTHER_STUDENT));
        $this->asUser(self::TEACHER, 'teacher');
        $this->assertTrue(PklAccess::canViewStudent(self::STUDENT));
        $this->assertFalse(PklAccess::canViewStudent(self::OTHER_STUDENT));
        $this->assertTrue(PklAccess::isCoordinator());
        $this->asUser(self::TEACHER, 'teacher')->get('api/admin/users')->assertStatus(200);
        $this->asUser(self::TEACHER, 'teacher')->get('api/admin/holidays')->assertStatus(200);
        $this->asUser(self::TEACHER, 'teacher')->post('api/admin/announcements', [
            'title' => 'Pengumuman Guru', 'body' => 'Uji akses setara guru pembimbing.', 'is_active' => '1',
        ])->assertStatus(201);
        $this->asUser(self::STUDENT, 'student')->get('api/admin/users')->assertStatus(403);
        $this->asUser(self::STUDENT, 'student')->get('api/admin/holidays')->assertStatus(403);
        $this->asUser(self::STUDENT, 'student')->post('api/admin/announcements', [
            'title' => 'Dilarang', 'body' => 'Siswa tidak boleh membuat pengumuman.', 'is_active' => '1',
        ])->assertStatus(403);
        $this->asUser(self::OTHER_SUPERVISOR, 'supervisor')->get('api/admin/users')->assertStatus(200);
        $this->asUser(self::OTHER_SUPERVISOR, 'supervisor')->get('api/admin/holidays')->assertStatus(200);
        $this->asUser(self::TEACHER, 'teacher');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(403);
        PklAccess::assertStudent(self::STUDENT, true);
    }

    public function testAuditFeedIsScopedByAssignmentAndAdminAuditRemainsStaffOnly(): void
    {
        $this->createEntry(self::STUDENT, ['attendance_date' => '2026-12-18', 'check_in_at' => '2026-12-18T08:00']);
        $this->createEntry(self::OTHER_STUDENT, ['attendance_date' => '2026-12-19', 'check_in_at' => '2026-12-19T08:00']);

        $student = $this->asUser(self::STUDENT, 'student')->get('api/audit?type=attendance');
        $student->assertStatus(200);
        $studentJson = json_decode($student->getJSON(), true);
        $this->assertSame(1, $studentJson['total']);
        $this->assertSame('PKL Uji ' . self::STUDENT, $studentJson['entries'][0]['owner_name']);
        $this->asUser(self::STUDENT, 'student')->get('api/admin/audit')->assertStatus(403);

        foreach ([[self::SUPERVISOR, 'supervisor'], [self::TEACHER, 'teacher']] as [$id, $role]) {
            $feed = $this->asUser($id, $role)->get('api/audit?type=attendance');
            $feed->assertStatus(200);
            $feedJson = json_decode($feed->getJSON(), true);
            $this->assertSame(1, $feedJson['total']);
            $this->assertSame('PKL Uji ' . self::STUDENT, $feedJson['entries'][0]['owner_name']);
            $this->asUser($id, $role)->get('api/admin/audit?type=attendance')->assertStatus(200);
        }

        $other = $this->asUser(self::OTHER_SUPERVISOR, 'supervisor')->get('api/audit?type=attendance');
        $other->assertStatus(200);
        $otherJson = json_decode($other->getJSON(), true);
        $this->assertSame(1, $otherJson['total']);
        $this->assertSame('PKL Uji ' . self::OTHER_STUDENT, $otherJson['entries'][0]['owner_name']);
    }

    public function testDatabaseRoleConstraintAcceptsOnlyCanonicalRoles(): void
    {
        $this->assertSame('', PklAccess::role('admin'));
        $this->assertSame('', PklAccess::role('user'));
        foreach (['user', 'admin', 'owner'] as $legacy) {
            try {
                $this->db->table('users')->insert([
                    'name' => 'Peran Lama', 'username' => 'legacy-' . $legacy, 'email' => 'legacy-' . $legacy . '@example.test',
                    'password_hash' => 'x', 'role' => $legacy, 'is_active' => 1,
                ]);
                $this->fail('Legacy role was accepted: ' . $legacy);
            } catch (Throwable $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
        $this->db->table('users')->insert([
            'name' => 'Peran Default', 'username' => 'default-role', 'email' => 'default-role@example.test',
            'password_hash' => 'x', 'is_active' => 1,
        ]);
        $this->assertSame('student', $this->db->table('users')->where('username', 'default-role')->get()->getRowArray()['role']);
    }

    public function testDailyJournalIsScopedAndHasIndependentSignatureState(): void
    {
        $this->createEntry();
        $result = $this->asUser(self::TEACHER, 'teacher')->get('api/daily-journal?date=2026-12-20&user_id=' . self::STUDENT);
        $result->assertStatus(200);
        $json = json_decode($result->getJSON(), true);
        $this->assertSame('2026-12-20', $json['date']);
        $this->assertFalse($json['can_sign']);
        $this->assertTrue($json['can_comment']);
        $this->assertFalse($json['attendance']['signature_valid']);
        $this->assertIsArray($json['tasks']);
        $this->assertIsArray($json['comments']);
        $this->asUser(self::TEACHER, 'teacher')->get('api/daily-journal?date=2026-12-20&user_id=' . self::OTHER_STUDENT)->assertStatus(403);
        $this->asUser(self::STUDENT, 'student')->get('api/daily-journal?date=2026-12-20&user_id=' . self::OTHER_STUDENT)->assertStatus(403);
    }

    public function testPendingOrRejectedLeaveCannotBeSignedBeforeApproval(): void
    {
        foreach (['pending', 'rejected'] as $index => $status) {
            $entry = $this->createEntry(self::STUDENT, [
                'attendance_date' => '2026-12-' . (18 + $index), 'type' => 'leave',
                'status' => $status, 'check_in_at' => '', 'reason' => 'Pemeriksaan kesehatan',
            ]);
            try {
                $this->model->signEntry((int) $entry['id'], self::SUPERVISOR, 1, AttendanceSignature::png($this->drawing()));
                $this->fail('Unapproved leave was signed.');
            } catch (RuntimeException $exception) {
                $this->assertSame(422, $exception->getCode());
            }
            $this->assertFalse($this->model->getEntry((int) $entry['id'])['signature_valid']);
        }
        $approved = $this->createEntry(self::STUDENT, [
            'type' => 'leave', 'status' => 'approved', 'check_in_at' => '', 'reason' => 'Pemeriksaan kesehatan',
        ]);
        $signed = $this->model->signEntry((int) $approved['id'], self::SUPERVISOR, 1, AttendanceSignature::png($this->drawing()));
        $this->assertTrue($signed['signature_valid']);
        $this->assertSame('approved', $signed['status']);
    }

    public function testDailyCommentsAreRestrictedToAssignedStaff(): void
    {
        $payload = ['user_id' => self::STUDENT, 'date' => '2026-12-20', 'body' => 'Lengkapi rincian hasil pekerjaan.'];
        $result = $this->asUser(self::TEACHER, 'teacher')->post('api/daily-journal/comments', $payload);
        $this->assertContains($result->response()->getStatusCode(), [200, 201]);
        $this->asUser(self::STUDENT, 'student')->post('api/daily-journal/comments', $payload)->assertStatus(403);
        $this->asUser(self::OTHER_SUPERVISOR, 'supervisor')->post('api/daily-journal/comments', $payload)->assertStatus(403);
        $journal = $this->asUser(self::STUDENT, 'student')->get('api/daily-journal?date=2026-12-20');
        $journal->assertStatus(200);
        $comments = json_decode($journal->getJSON(), true)['comments'];
        $this->assertCount(1, $comments);
        $this->assertSame($payload['body'], $comments[0]['body']);
    }


    public function testSupervisorSignsPastDatedBatchWithOwnSnapshotAndAuditPerRecord(): void
    {
        $first = $this->createEntry(self::STUDENT, ['attendance_date' => '2025-01-06', 'check_in_at' => '2025-01-06T08:00']);
        $second = $this->createEntry(self::STUDENT, ['attendance_date' => '2025-01-07', 'check_in_at' => '2025-01-07T08:00']);
        $approved = $this->createEntry(self::STUDENT, ['attendance_date' => '2025-01-08', 'status' => 'approved', 'check_in_at' => '2025-01-08T08:00', 'admin_note' => 'Disetujui']);
        $response = $this->asUser(self::SUPERVISOR, 'supervisor')->post('api/admin/attendance/sign-batch', [
            'entries' => json_encode([
                ['id' => $first['id'], 'version' => 1],
                ['id' => $second['id'], 'version' => 1],
                ['id' => $approved['id'], 'version' => 1],
            ]),
            'signature' => $this->drawing(),
        ]);
        $response->assertStatus(200);
        $payload = json_decode((string) $response->getJSON(), true);
        $this->assertCount(3, $payload['signed']);
        $this->assertSame([], $payload['failed']);
        foreach ([$first, $second, $approved] as $entry) {
            $saved = $this->model->getEntry((int) $entry['id']);
            $this->assertTrue($saved['signature_valid']);
            $this->assertSame('approved', $saved['status']);
            $this->assertSame(2, (int) $saved['version']);
            $this->assertCount(2, $this->model->history((int) $entry['id']));
        }
        $this->assertSame(1, $this->db->table('attendance_signatures')->where('attendance_id', $approved['id'])->countAllResults());
    }

    public function testBatchSigningSkipsChangedItemsAndRejectsTeacherAndForeignStudent(): void
    {
        $fresh = $this->createEntry(self::STUDENT);
        $stale = $this->createEntry(self::STUDENT, ['attendance_date' => '2026-12-19', 'check_in_at' => '2026-12-19T08:00']);
        $foreign = $this->createEntry(self::OTHER_STUDENT);
        $response = $this->asUser(self::SUPERVISOR, 'supervisor')->post('api/admin/attendance/sign-batch', [
            'entries' => json_encode([
                ['id' => $fresh['id'], 'version' => 1],
                ['id' => $stale['id'], 'version' => 99],
            ]),
            'signature' => $this->drawing(),
        ]);
        $response->assertStatus(200);
        $payload = json_decode((string) $response->getJSON(), true);
        $this->assertCount(1, $payload['signed']);
        $this->assertSame((int) $fresh['id'], (int) $payload['signed'][0]['id']);
        $this->assertCount(1, $payload['failed']);
        $this->assertSame((int) $stale['id'], (int) $payload['failed'][0]['id']);
        $this->assertFalse((bool) $this->model->getEntry((int) $stale['id'])['signature_valid']);
        $this->asUser(self::TEACHER, 'teacher')->post('api/admin/attendance/sign-batch', [
            'entries' => json_encode([['id' => $stale['id'], 'version' => 1]]), 'signature' => $this->drawing(),
        ])->assertStatus(403);
        $this->asUser(self::SUPERVISOR, 'supervisor')->post('api/admin/attendance/sign-batch', [
            'entries' => json_encode([['id' => $foreign['id'], 'version' => 1]]), 'signature' => $this->drawing(),
        ])->assertStatus(403);
        $this->asUser(self::SUPERVISOR, 'supervisor')->post('api/admin/attendance/sign-batch', [
            'entries' => '[]', 'signature' => $this->drawing(),
        ])->assertStatus(422);
        $tooMany = array_fill(0, 51, ['id' => $stale['id'], 'version' => 1]);
        $this->asUser(self::SUPERVISOR, 'supervisor')->post('api/admin/attendance/sign-batch', [
            'entries' => json_encode($tooMany), 'signature' => $this->drawing(),
        ])->assertStatus(422);
        $this->asUser(self::SUPERVISOR, 'supervisor')->post('api/admin/attendance/sign-batch', [
            'entries' => json_encode([['id' => $stale['id'], 'version' => 1]]), 'signature' => 'data:image/png;base64,broken',
        ])->assertStatus(422);
    }

    public function testSigningEndpointRequiresFreshVersionAndRealDrawing(): void
    {
        $entry = $this->createEntry();
        $path = 'api/admin/attendance/' . $entry['id'] . '/sign';
        $this->asUser(self::SUPERVISOR, 'supervisor')->post($path, ['version' => 1, 'signature' => 'data:image/png;base64,broken'])->assertStatus(422);
        $this->asUser(self::TEACHER, 'teacher')->post($path, ['version' => 1, 'signature' => $this->drawing()])->assertStatus(403);
        $this->asUser(self::OTHER_SUPERVISOR, 'supervisor')->post($path, ['version' => 1, 'signature' => $this->drawing()])->assertStatus(403);
        $this->asUser(self::SUPERVISOR, 'supervisor')->post($path, ['version' => 1, 'signature' => $this->drawing()])->assertStatus(200);
        $this->asUser(self::SUPERVISOR, 'supervisor')->post($path, ['version' => 1, 'signature' => $this->drawing()])->assertStatus(409);
    }
}
