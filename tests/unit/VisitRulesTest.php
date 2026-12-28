<?php

use App\Libraries\VisitRules;
use CodeIgniter\Test\CIUnitTestCase;

final class VisitRulesTest extends CIUnitTestCase
{
    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('Asia/Jakarta'));
    }

    public function testNormalizeValidVisitWithCommaAndJsonStudentIds(): void
    {
        $data = VisitRules::normalize([
            'visit_date' => '2026-12-28',
            'supervisor_id' => '5',
            'student_ids' => '3, 2, 3',
            'location' => '  PT Nusantara  ',
            'summary' => '  Monitoring perkembangan siswa minggu ketiga.  ',
            'follow_up' => '  Lanjutkan modul backend.  ',
        ], $this->now());

        $this->assertSame('2026-12-28', $data['visit_date']);
        $this->assertSame(5, $data['supervisor_id']);
        $this->assertSame([2, 3], $data['student_ids']);
        $this->assertSame('PT Nusantara', $data['location']);
        $this->assertSame('Monitoring perkembangan siswa minggu ketiga.', $data['summary']);
        $this->assertSame('Lanjutkan modul backend.', $data['follow_up']);

        $json = VisitRules::normalize([
            'visit_date' => '2026-12-27',
            'supervisor_id' => 5,
            'student_ids' => '[9,4,9]',
            'summary' => 'Pemeriksaan logbook dan absensi harian siswa.',
        ], $this->now());
        $this->assertSame([4, 9], $json['student_ids']);
        $this->assertNull($json['location']);
        $this->assertNull($json['follow_up']);
    }

    public function testInvalidVisitInputsAreRejected(): void
    {
        $base = [
            'visit_date' => '2026-12-28',
            'supervisor_id' => '5',
            'student_ids' => '2',
            'summary' => 'Laporan monitoring siswa PKL di lokasi.',
        ];
        $cases = [
            array_replace($base, ['visit_date' => '2026-12-29']),
            array_replace($base, ['visit_date' => '2026-02-30']),
            array_replace($base, ['supervisor_id' => '0']),
            array_replace($base, ['supervisor_id' => 'abc']),
            array_replace($base, ['student_ids' => '']),
            array_replace($base, ['student_ids' => '0,2']),
            array_replace($base, ['student_ids' => '{invalid']),
            array_replace($base, ['location' => str_repeat('a', 151)]),
            array_replace($base, ['summary' => 'Terlalu']),
            array_replace($base, ['summary' => str_repeat('a', 3001)]),
            array_replace($base, ['follow_up' => str_repeat('a', 2001)]),
        ];
        foreach ($cases as $index => $input) {
            try {
                VisitRules::normalize($input, $this->now());
                $this->fail('Invalid visit case accepted: ' . $index);
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function testFeedbackValidation(): void
    {
        $this->assertNull(VisitRules::normalizeFeedback('   ', false));
        $this->assertSame('Oke siap', VisitRules::normalizeFeedback('  Oke siap  ', true));

        $this->expectException(InvalidArgumentException::class);
        VisitRules::normalizeFeedback('   ', true);
    }

    public function testRoleActionMatrix(): void
    {
        $draft = ['teacher_id' => 10, 'supervisor_id' => 20, 'status' => 'draft', 'teacher_signature_valid' => false, 'supervisor_signature_valid' => false];
        $pending = ['teacher_id' => 10, 'supervisor_id' => 20, 'status' => 'pending_supervisor', 'teacher_signature_valid' => true, 'supervisor_signature_valid' => false];
        $revision = ['teacher_id' => 10, 'supervisor_id' => 20, 'status' => 'revision', 'teacher_signature_valid' => false, 'supervisor_signature_valid' => false];
        $completed = ['teacher_id' => 10, 'supervisor_id' => 20, 'status' => 'completed', 'teacher_signature_valid' => true, 'supervisor_signature_valid' => true];

        $this->assertTrue(VisitRules::canTeacherEdit($draft, 10));
        $this->assertTrue(VisitRules::canTeacherDelete($draft, 10));
        $this->assertTrue(VisitRules::canTeacherSign($draft, 10));
        $this->assertFalse(VisitRules::canSupervisorSign($draft, 20));
        $this->assertFalse(VisitRules::canTeacherSign($draft, 99));

        $this->assertTrue(VisitRules::canTeacherEdit($pending, 10));
        $this->assertFalse(VisitRules::canTeacherDelete($pending, 10));
        $this->assertFalse(VisitRules::canTeacherSign($pending, 10));
        $this->assertTrue(VisitRules::canSupervisorSign($pending, 20));
        $this->assertTrue(VisitRules::canSupervisorRequestRevision($pending, 20));
        $this->assertFalse(VisitRules::canSupervisorSign($pending, 99));

        $this->assertTrue(VisitRules::canTeacherEdit($revision, 10));
        $this->assertTrue(VisitRules::canTeacherSign($revision, 10));
        $this->assertFalse(VisitRules::canTeacherDelete($revision, 10));

        $this->assertFalse(VisitRules::canTeacherEdit($completed, 10));
        $this->assertFalse(VisitRules::canTeacherDelete($completed, 10));
        $this->assertFalse(VisitRules::canTeacherSign($completed, 10));
        $this->assertFalse(VisitRules::canSupervisorSign($completed, 20));
        $this->assertFalse(VisitRules::canSupervisorRequestRevision($completed, 20));
    }
}
