<?php

use App\Libraries\AttendanceRules;
use App\Models\AttendanceModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/** Run only against the disposable MariaDB described in README. */
final class AttendanceIntegrationTest extends CIUnitTestCase
{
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
        $this->db = Database::connect();
        $this->assertSame('attendance_test', $this->db->database);
        $this->db->query('DELETE FROM attendance_signatures');
        $this->db->query('DELETE FROM attendance_logs');
        $this->db->query('DELETE FROM attendances');
        $this->db->table('users')->where('id', 3)->update(['is_active' => 1]);
        $this->model = new AttendanceModel();
    }

    private function entry(array $changes = []): array
    {
        return AttendanceRules::normalize(array_replace([
            'attendance_date' => '2026-12-20', 'type' => 'present', 'status' => 'pending',
            'check_in_at' => '2026-12-20T08:00', 'admin_note' => 'Dicatat pengurus',
        ], $changes), true, false);
    }

    public function testCreateAndUpdateWriteAuditAndRejectStaleVersion(): void
    {
        $row = $this->model->createEntry(2, 1, $this->entry(), true);
        $this->assertSame('pending', $row['status']);
        $this->assertCount(1, $this->model->history((int) $row['id']));
        $data = $this->entry(['status' => 'approved']);
        $updated = $this->model->updateEntry((int) $row['id'], 1, 1, $data);
        $this->assertSame(2, (int) $updated['version']);
        $this->assertSame(1, (int) $updated['reviewed_by']);
        $this->assertCount(2, $this->model->history((int) $row['id']));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(409);
        $this->model->updateEntry((int) $row['id'], 1, 1, $data);
    }

    public function testDuplicateDateCannotOverwriteOrCreateExtraAudit(): void
    {
        $this->model->createEntry(2, 1, $this->entry(), true);
        try {
            $this->model->createEntry(2, 1, $this->entry(), true);
            $this->fail('Duplicate attendance accepted');
        } catch (RuntimeException $exception) {
            $this->assertSame(409, $exception->getCode());
        }
        $this->assertSame(1, $this->db->table('attendances')->countAllResults());
        $this->assertSame(1, $this->db->table('attendance_logs')->countAllResults());
    }

    public function testRevokingConfirmationClearsReviewerAndKeepsHistory(): void
    {
        $row = $this->model->createEntry(2, 1, $this->entry(['status' => 'approved']), true);
        $updated = $this->model->updateEntry((int) $row['id'], 1, 1, $this->entry());
        $this->assertNull($updated['reviewed_by']);
        $this->assertNull($updated['reviewed_at']);
        $history = $this->model->history((int) $row['id']);
        $this->assertSame('approved', $history[1]['before_data']['status']);
        $this->assertSame('pending', $history[1]['after_data']['status']);
    }

    public function testInactiveMemberCannotReceiveNewRecordButExistingCanBeEdited(): void
    {
        $row = $this->model->createEntry(3, 1, $this->entry(), true);
        $this->db->table('users')->where('id', 3)->update(['is_active' => 0]);
        $updated = $this->model->updateEntry((int) $row['id'], 1, 1, $this->entry(['status' => 'approved']));
        $this->assertSame('approved', $updated['status']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(422);
        $this->model->createEntry(3, 1, $this->entry(['attendance_date' => '2026-12-19', 'check_in_at' => '2026-12-19T08:00']), true);
    }

    public function testIndependentConcurrentCreatesKeepOneRecordAndAudit(): void
    {
        $this->assertSame(['200', '409'], $this->race('create'));
        $this->assertSame(1, $this->db->table('attendances')->countAllResults());
        $this->assertSame(1, $this->db->table('attendance_logs')->countAllResults());
    }

    public function testIndependentConcurrentUpdatesRejectOneStaleWriter(): void
    {
        $row = $this->model->createEntry(2, 1, $this->entry(), true);
        $this->assertSame(['200', '409'], $this->race('update', (int) $row['id']));
        $this->assertSame(2, (int) $this->model->getEntry((int) $row['id'])['version']);
        $this->assertSame(2, $this->db->table('attendance_logs')->countAllResults());
    }

    private function race(string $operation, int $id = 0): array
    {
        $workers = [];
        for ($i = 0; $i < 2; $i++) {
            $process = proc_open([PHP_BINARY, __DIR__ . '/concurrency-worker.php', $operation, (string) $id], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ROOTPATH);
            $this->assertIsResource($process);
            $workers[] = [$process, $pipes];
        }
        $results = [];
        foreach ($workers as [$process, $pipes]) {
            $results[] = trim(stream_get_contents($pipes[1]));
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), $errors);
        }
        sort($results);
        return $results;
    }

    public function testFailedAuditRollsBackAttendance(): void
    {
        $this->db->query("CREATE TRIGGER attendance_test_audit_failure BEFORE INSERT ON attendance_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test audit failure'");
        try {
            try {
                $this->model->createEntry(2, 1, $this->entry(), true);
                $this->fail('Write succeeded despite audit failure');
            } catch (RuntimeException $exception) {
                $this->assertSame(500, $exception->getCode());
            }
            $this->assertSame(0, $this->db->table('attendances')->countAllResults());
        } finally {
            $this->db->query('DROP TRIGGER attendance_test_audit_failure');
        }
    }
}
