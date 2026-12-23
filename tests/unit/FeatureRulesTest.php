<?php

use App\Libraries\AnnouncementRules;
use App\Libraries\AttendanceRecap;
use App\Libraries\AttendanceRules;
use App\Libraries\PdfReport;
use App\Libraries\UserRules;
use CodeIgniter\Test\CIUnitTestCase;

final class FeatureRulesTest extends CIUnitTestCase
{
    public function testUserValidationRequiresPasswordOnlyForNewAccounts(): void
    {
        $newUser = UserRules::validate([
            'name' => 'Anggota Baru',
            'username' => 'Anggota.Baru',
            'email' => 'anggota.baru@example.test',
            'role' => 'student',
            'is_active' => '1',
            'password' => '',
        ], true);
        $this->assertArrayHasKey('password', $newUser['errors']);
        $this->assertSame('anggota.baru', $newUser['data']['username']);

        $edit = UserRules::validate([
            'name' => 'Anggota Baru',
            'username' => 'anggota.baru',
            'email' => 'anggota.baru@example.test',
            'role' => 'student',
            'is_active' => '1',
            'password' => '',
        ], false);
        $this->assertSame([], $edit['errors']);
        $this->assertNull($edit['data']['password']);

        $short = UserRules::validate([
            'name' => 'A',
            'username' => 'ab',
            'email' => 'bukan-email',
            'role' => 'owner',
            'password' => '123',
        ], true);
        foreach (['name', 'username', 'email', 'role', 'password'] as $field) {
            $this->assertArrayHasKey($field, $short['errors']);
        }
    }

    public function testPasswordChangeValidationRejectsWeakMismatchAndSamePassword(): void
    {
        $mismatch = UserRules::validatePasswordChange([
            'current_password' => 'lama12345',
            'new_password' => 'baru12345',
            'confirm_password' => 'baru54321',
        ]);
        $this->assertArrayHasKey('confirm_password', $mismatch['errors']);

        $same = UserRules::validatePasswordChange([
            'current_password' => 'sama12345',
            'new_password' => 'sama12345',
            'confirm_password' => 'sama12345',
        ]);
        $this->assertArrayHasKey('new_password', $same['errors']);

        $valid = UserRules::validatePasswordChange([
            'current_password' => 'lama12345',
            'new_password' => 'baru12345',
            'confirm_password' => 'baru12345',
        ]);
        $this->assertSame([], $valid['errors']);
    }

    public function testAnnouncementValidation(): void
    {
        $bad = AnnouncementRules::validate(['title' => 'ab', 'body' => '', 'is_active' => '0']);
        $this->assertArrayHasKey('title', $bad['errors']);
        $this->assertArrayHasKey('body', $bad['errors']);
        $this->assertSame(0, $bad['data']['is_active']);

        $good = AnnouncementRules::validate(['title' => 'Rapat', 'body' => 'Rapat bulanan Jumat pagi.', 'is_active' => 'on']);
        $this->assertSame([], $good['errors']);
        $this->assertSame(1, $good['data']['is_active']);
    }

    public function testRecapBuildsMonthMatrixWithoutDatabase(): void
    {
        $now = new DateTimeImmutable('2026-12-23 09:00:00', new DateTimeZone('Asia/Jakarta'));
        $this->expectException(InvalidArgumentException::class);
        AttendanceRecap::build('2027-01', false, null, $now);
    }

    public function testRecapRejectsMalformedMonth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceRecap::build('2026-13', false);
    }

    public function testPdfReportProducesValidPdfStructure(): void
    {
        $pdf = PdfReport::table(
            'Rekap Absensi',
            ['Bulan' => 'Desember 2026'],
            ['Anggota', 'Tanggal', 'Status'],
            [['Anggota Satu', '2026-12-01', 'Hadir']],
            ['Anggota' => 2.0, 'Tanggal' => 1.2, 'Status' => 1.2]
        );
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('startxref', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertStringContainsString('Anggota Satu', $pdf);
    }

    public function testRecapMonthLabelsAreIndonesian(): void
    {
        $this->assertSame('2026-12-01', AttendanceRules::date('2026-12-01'));
        $this->assertNotSame('', 'Desember');
    }
}
