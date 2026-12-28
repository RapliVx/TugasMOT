<?php

use App\Libraries\AttendanceExport;
use App\Libraries\AttendanceImport;
use App\Libraries\AttendanceRules;
use App\Libraries\CsvReport;
use App\Libraries\TaskExport;
use App\Models\AttendanceModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Database;

final class AttendanceTransferTest extends CIUnitTestCase
{
    use FeatureTestTrait;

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
        $db->table('attendance_signatures')->emptyTable();
        $db->table('attendance_logs')->emptyTable();
        $db->table('attendances')->emptyTable();
        $db->table('users')->where('id', 3)->update(['is_active' => 1]);
    }

    private function login(string $role = 'supervisor'): self
    {
        $hash = csrf_hash();
        $this->withHeaders([csrf_header() => $hash]);
        return $this->withSession([csrf_token() => $hash, 'user_id' => $role === 'supervisor' ? 1 : 2, 'role' => $role, 'auth_version' => 0, 'is_logged_in' => true]);
    }

    private function csv(array $rows, string $delimiter = ','): string
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, AttendanceImport::HEADERS, $delimiter, '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, $row, $delimiter, '"', '');
        }
        rewind($stream);
        $result = stream_get_contents($stream);
        fclose($stream);
        return $result;
    }

    private function example(string $username = 'test2', string $date = '2020-01-02'): array
    {
        return [$username, $date, 'leave', 'approved', '', "Ke dokter,\nkontrol rutin", 'Diimpor pengurus'];
    }

    public function testAttendanceExportBuildsEveryMemberDateAndFiltersRealRecords(): void
    {
        $result = AttendanceImport::inspect($this->csv([$this->example()]));
        (new AttendanceModel())->importEntries($result['entries'], 1);
        $query = ['date_from' => '2020-01-01', 'date_to' => '2020-01-02'];
        $rows = iterator_to_array(AttendanceExport::rows(AttendanceExport::filters($query)));
        $this->assertCount(4, $rows);
        $this->assertSame(['2020-01-01', '2020-01-01', '2020-01-02', '2020-01-02'], array_column($rows, 0));
        $this->assertCount(3, array_filter($rows, fn ($row) => $row[7] === 'Belum Absen'));
        $this->assertCount(0, iterator_to_array(AttendanceExport::rows(AttendanceExport::filters($query + ['status' => 'rejected']))));
        $this->assertCount(0, iterator_to_array(AttendanceExport::rows(AttendanceExport::filters($query + ['type' => 'present']))));
        $this->assertCount(3, iterator_to_array(AttendanceExport::rows(AttendanceExport::filters($query + ['status' => 'missing']))));
        $this->assertCount(1, iterator_to_array(AttendanceExport::rows(AttendanceExport::filters($query + ['status' => 'approved']))));
        Database::connect()->table('users')->where('id', 2)->update(['is_active' => 0]);
        try {
            $inactive = iterator_to_array(AttendanceExport::rows(AttendanceExport::filters($query)));
            $this->assertCount(3, $inactive);
            $this->assertSame('Tidak', $inactive[2][5]);
        } finally {
            Database::connect()->table('users')->where('id', 2)->update(['is_active' => 1]);
        }
    }

    public function testCsvImportValidationAndBatchAudit(): void
    {
        $result = AttendanceImport::inspect($this->csv([$this->example(), ['test3', '2020-01-02', 'present', 'pending', '2020-01-02 08:30:00', '', '']], ';'));
        $this->assertTrue($result['valid']);
        $this->assertSame(2, $result['rows'][0]['line']);
        $this->assertSame(4, $result['rows'][1]['line'], 'Physical line numbers account for multiline quoted fields.');
        $this->assertSame(0, Database::connect()->table('attendances')->countAllResults(), 'Preview never writes.');
        $this->assertSame(['imported' => 2, 'updated' => 0], (new AttendanceModel())->importEntries($result['entries'], 1));
        $rows = Database::connect()->table('attendances')->orderBy('user_id')->get()->getResultArray();
        $this->assertCount(2, $rows);
        $this->assertSame('1', (string) $rows[0]['reviewed_by']);
        $this->assertNull($rows[1]['reviewed_by']);
        $this->assertSame(2, Database::connect()->table('attendance_logs')->countAllResults());
        $duplicate = AttendanceImport::inspect($this->csv([$this->example()]));
        $this->assertTrue($duplicate['valid']);
        $this->assertTrue($duplicate['rows'][0]['existing']);
        $this->assertSame(['imported' => 0, 'updated' => 1], (new AttendanceModel())->importEntries($duplicate['entries'], 1));
        $updatedRows = Database::connect()->table('attendances')->orderBy('user_id')->get()->getResultArray();
        $this->assertSame(2, (int) $updatedRows[0]['version']);
        $this->assertSame(3, Database::connect()->table('attendance_logs')->countAllResults());
        $this->assertSame('updated', Database::connect()->table('attendance_logs')->orderBy('id', 'DESC')->get()->getRowArray()['action']);
        $rejectedWithoutNote = AttendanceImport::inspect($this->csv([['test2', '2020-01-06', 'leave', 'rejected', '', 'Sakit', '']]));
        $this->assertTrue($rejectedWithoutNote['valid']);
        $this->assertNull($rejectedWithoutNote['entries'][0]['data']['admin_note']);
    }

    public function testCsvRejectsDuplicateUnknownInactiveAndInvalidDomainRows(): void
    {
        Database::connect()->table('users')->where('id', 3)->update(['is_active' => 0]);
        $result = AttendanceImport::inspect($this->csv([
            $this->example(), $this->example(), $this->example('unknown'), $this->example('test3'),
            ['test2', '2020-02-30', 'leave', 'pending', '', 'Sakit', ''],
            ['test2', '2020-01-03', 'present', 'rejected', '2020-01-03 08:00:00', '', 'Ditolak'],
            ['test2', '2020-01-04', 'leave', 'pending', '', '', ''],
            ['test2', '2999-01-01', 'leave', 'pending', '', 'Mendatang', ''],
            ['test2', '2020-01-05', 'present', 'approved', '2020-01-06 08:00:00', '', ''],
            ['test2', '2020-01-06', 'leave', 'rejected', '', 'Sakit', str_repeat('a', 2001)],
        ]));
        $this->assertFalse($result['valid']);
        $this->assertCount(10, $result['rows']);
        foreach (array_slice($result['rows'], 1) as $row) {
            $this->assertNotEmpty($row['errors'], 'Expected error on line ' . $row['line']);
        }
        $this->assertSame(0, Database::connect()->table('attendances')->countAllResults());
    }

    public function testBatchRollsBackPreviousRowsWhenLaterRowConflicts(): void
    {
        $model = new AttendanceModel();
        $data = AttendanceRules::normalize(['attendance_date' => '2020-01-02', 'type' => 'leave', 'status' => 'pending', 'reason' => 'Sakit'], true, false);
        $model->createEntry(3, 1, $data, true);
        try {
            $model->importEntries([['user_id' => 2, 'data' => $data], ['user_id' => 3, 'data' => $data]], 1);
            $this->fail('Expected conflict.');
        } catch (RuntimeException $exception) {
            $this->assertSame(409, $exception->getCode());
        }
        $this->assertSame(1, Database::connect()->table('attendances')->countAllResults());
        $this->assertSame(1, Database::connect()->table('attendance_logs')->countAllResults());
    }

    public function testExportPreviewAndDownloadParityAndAuthorization(): void
    {
        $result = AttendanceImport::inspect($this->csv([['test2', '2020-01-02', 'leave', 'pending', '', "=SUM(1,2)\ncatatan", '+note']]));
        (new AttendanceModel())->importEntries($result['entries'], 1);
        $query = '?attendance_date=2020-01-02';
        $preview = $this->login()->get('api/admin/attendance/export-preview' . $query);
        $preview->assertStatus(200);
        $json = json_decode($preview->getJSON(), true);
        $this->assertSame(2, $json['total']);
        $csv = $this->login()->get('admin/attendance/export' . $query);
        $csv->assertStatus(200);
        $this->assertStringContainsString('no-store', $csv->response()->getHeaderLine('Cache-Control'));
        $body = $csv->response()->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, substr($body, 3));
        rewind($stream);
        $this->assertSame(AttendanceExport::HEADERS, fgetcsv($stream, null, ',', '"', ''));
        $template = $this->login()->get('admin/attendance/import-template');
        $template->assertStatus(200);
        $templateBody = $template->response()->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $templateBody);
        $templateStream = fopen('php://temp', 'w+');
        fwrite($templateStream, substr($templateBody, 3));
        rewind($templateStream);
        $this->assertSame(AttendanceExport::HEADERS, fgetcsv($templateStream, null, ',', '"', ''));
        $this->assertFalse(fgetcsv($templateStream, null, ',', '"', ''), 'Template is header-only');
        fclose($templateStream);
        foreach ($json['preview'] as $row) {
            $this->assertSame(array_map(CsvReport::cell(...), $row), fgetcsv($stream, null, ',', '"', ''));
        }
        fclose($stream);
        foreach (['admin/attendance/export', 'admin/attendance/import-template', 'api/admin/attendance/export-preview', 'api/admin/monitor/export-preview'] as $path) {
            $this->login('student')->get($path)->assertStatus(403);
        }
        $this->login('student')->post('api/admin/attendance/import-preview', [])->assertStatus(403);
        $this->login('student')->post('api/admin/attendance/import', [])->assertStatus(403);
        $this->login()->post('api/admin/attendance/import-preview', [])->assertStatus(422);
    }

    public function testStrictExportFilters(): void
    {
        foreach (['status[]=approved', 'status=bogus', 'user_id=0', 'type=late', 'date_from=2020-02-30', 'date_from=2020-01-02&date_to=2020-01-01', 'date_to=2999-01-01'] as $query) {
            $this->login()->get('api/admin/attendance/export-preview?' . $query)->assertStatus(422);
            $this->login()->get('admin/attendance/export?' . $query)->assertStatus(422);
        }
        try {
            AttendanceExport::filters(['date_from' => '2020-01-01', 'date_to' => '2022-01-01']);
            $this->fail('Daily mode must enforce the 366-day limit.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('366', $exception->getMessage());
        }
        $full = AttendanceExport::filters(['date_from' => '2020-01-01', 'date_to' => '2022-01-01'], true, true);
        $this->assertSame(['2020-01-01', '2022-01-01'], [$full['date_from'], $full['date_to']]);
        foreach (['status[]=approved', 'status=bogus', 'user_id=-1', 'date_from=2020-02-30', 'date_from=2020-01-02&date_to=2020-01-01'] as $query) {
            $this->login()->get('api/admin/monitor/export-preview?' . $query)->assertStatus(422);
            $this->login()->get('admin/monitor/export?' . $query)->assertStatus(422);
        }
        $this->assertSame('all', TaskExport::filters([])['status']);
    }

    public function testFullRangeAttendanceExportUsesStoredBoundsAndHonorsExplicitFilters(): void
    {
        $result = AttendanceImport::inspect($this->csv([$this->example()]));
        (new AttendanceModel())->importEntries($result['entries'], 1);

        $preview = $this->login()->get('api/admin/attendance/export-preview');
        $preview->assertStatus(200);
        $json = json_decode($preview->getJSON(), true);
        $this->assertSame('2020-01-02', $json['filters']['date_from']);
        $this->assertSame('2020-01-02', $json['filters']['date_to']);
        $this->assertSame(2, $json['total']);

        $download = $this->login()->get('admin/attendance/export');
        $download->assertStatus(200);
        $body = $download->response()->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, substr($body, 3));
        rewind($stream);
        $this->assertSame(AttendanceExport::HEADERS, fgetcsv($stream, null, ',', '"', ''));
        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);
        $this->assertCount(2, $rows);
        $this->assertSame(['2020-01-02', '2020-01-02'], array_column($rows, 0));

        $long = $this->login()->get('api/admin/attendance/export-preview?date_from=2020-01-01&date_to=2021-06-01');
        $long->assertStatus(200);
        $longJson = json_decode($long->getJSON(), true);
        $this->assertSame('2020-01-01', $longJson['filters']['date_from']);
        $this->assertSame('2021-06-01', $longJson['filters']['date_to']);
        $this->assertGreaterThan(700, $longJson['total']);

        $single = $this->login()->get('api/admin/attendance/export-preview?attendance_date=2020-01-02');
        $single->assertStatus(200);
        $singleJson = json_decode($single->getJSON(), true);
        $this->assertSame(['2020-01-02', '2020-01-02'], [$singleJson['filters']['date_from'], $singleJson['filters']['date_to']]);
        $this->assertSame(2, $singleJson['total']);

        $toOnly = $this->login()->get('api/admin/attendance/export-preview?date_to=2020-01-01');
        $toOnly->assertStatus(200);
        $toJson = json_decode($toOnly->getJSON(), true);
        $this->assertSame(['2020-01-01', '2020-01-01'], [$toJson['filters']['date_from'], $toJson['filters']['date_to']]);
        $this->assertSame(2, $toJson['total']);

        $fromOnly = AttendanceExport::filters(['date_from' => '2020-01-01'], true, true);
        $this->assertSame('2020-01-01', $fromOnly['date_from']);
        $this->assertSame(AttendanceRules::now()->format('Y-m-d'), $fromOnly['date_to']);
    }

    public function testFullRangeExportFallsBackToTodayWhenNoAttendanceExists(): void
    {
        $today = AttendanceRules::now()->format('Y-m-d');
        $filters = AttendanceExport::filters([], true, true);
        $this->assertSame([$today, $today], [$filters['date_from'], $filters['date_to']]);
    }

    public function testExportedAttendanceReportUpdatesExistingRecords(): void
    {
        $db = Database::connect();
        $data = AttendanceRules::normalize(['attendance_date' => '2020-01-03', 'type' => 'present', 'status' => 'approved', 'check_in_at' => '2020-01-03 08:15:00', 'admin_note' => 'Catatan laporan'], true, false);
        $created = (new AttendanceModel())->createEntry(2, 1, $data, true);
        $export = CsvReport::download(response(), 'laporan.csv', AttendanceExport::HEADERS, AttendanceExport::rows(AttendanceExport::filters(['date_from' => '2020-01-03', 'date_to' => '2020-01-03'])))->getBody();
        $result = AttendanceImport::inspect($export);
        $this->assertTrue($result['valid']);
        $this->assertCount(1, $result['rows'], 'Belum Absen placeholders are skipped when reading a report');
        $this->assertTrue($result['rows'][0]['existing']);
        $this->assertSame('test2', $result['rows'][0]['username']);
        $this->assertSame('present', $result['rows'][0]['type']);
        $this->assertSame('approved', $result['rows'][0]['status']);
        $this->assertSame('2020-01-03 08:15:00', $result['rows'][0]['check_in_at']);
        $this->assertSame(['imported' => 0, 'updated' => 1], (new AttendanceModel())->importEntries($result['entries'], 1));
        $updated = (new AttendanceModel())->getEntry((int) $created['id']);
        $this->assertSame((int) $created['version'] + 1, (int) $updated['version']);
        $this->assertSame('Catatan laporan', $updated['admin_note']);
        $this->assertSame('updated', $db->table('attendance_logs')->orderBy('id', 'DESC')->get()->getRowArray()['action']);
        $freshData = AttendanceRules::normalize(['attendance_date' => '2020-01-04', 'type' => 'leave', 'status' => 'pending', 'reason' => 'Sakit'], true, false);
        (new AttendanceModel())->createEntry(3, 1, $freshData, true);
        $fresh = CsvReport::download(response(), 'laporan-baru.csv', AttendanceExport::HEADERS, AttendanceExport::rows(AttendanceExport::filters(['date_from' => '2020-01-04', 'date_to' => '2020-01-04'])))->getBody();
        $freshResult = AttendanceImport::inspect($fresh);
        $this->assertTrue($freshResult['valid']);
        $this->assertCount(1, $freshResult['rows'], 'Belum Absen placeholder is skipped in report parsing');
        $this->assertTrue($freshResult['rows'][0]['existing']);
        $this->assertSame('leave', $freshResult['rows'][0]['type']);
        $this->assertSame('pending', $freshResult['rows'][0]['status']);
    }

    public function testUpdateExistingAttendanceAppliesFallbackNoteAndResetsReviewer(): void
    {
        $db = Database::connect();
        $approved = AttendanceRules::normalize(['attendance_date' => '2020-01-07', 'type' => 'leave', 'status' => 'approved', 'reason' => 'Sakit', 'admin_note' => 'Lama'], true, false);
        $created = (new AttendanceModel())->createEntry(2, 1, $approved, true);
        $rows = [[
            'user_id' => 2,
            'existing_id' => (int) $created['id'],
            'data' => AttendanceRules::normalize(['attendance_date' => '2020-01-07', 'type' => 'leave', 'status' => 'pending', 'reason' => 'Kontrol'], true, false),
        ]];
        $this->assertSame(['imported' => 0, 'updated' => 1], (new AttendanceModel())->importEntries($rows, 1));
        $updated = (new AttendanceModel())->getEntry((int) $created['id']);
        $this->assertSame('pending', $updated['status']);
        $this->assertSame('Kontrol', $updated['reason']);
        $this->assertSame('Diperbarui melalui impor CSV.', $updated['admin_note']);
        $this->assertNull($updated['reviewed_by']);
        $this->assertNull($updated['reviewed_at']);
        $this->assertSame(2, (int) $updated['version']);
        $mismatch = [[
            'user_id' => 3,
            'existing_id' => (int) $created['id'],
            'data' => AttendanceRules::normalize(['attendance_date' => '2020-01-07', 'type' => 'leave', 'status' => 'pending', 'reason' => 'Salah'], true, false),
        ]];
        try {
            (new AttendanceModel())->importEntries($mismatch, 1);
            $this->fail('Mismatched existing row must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame(409, $exception->getCode());
        }
        $this->assertSame('Kontrol', (new AttendanceModel())->getEntry((int) $created['id'])['reason']);
    }

    public function testLegacyExportedReportLabelsRoundTripIntoEmptyDatabase(): void
    {
        $report = static function (array $values): array {
            return array_map(static fn ($header) => $values[$header] ?? '', AttendanceExport::HEADERS);
        };
        $rows = [
            $report(['Tanggal' => '2020-02-03', 'Username' => 'test2', 'Jenis' => 'Masuk', 'Status' => 'Hadir Terkonfirmasi', 'Waktu Masuk (WIB)' => '2020-02-03 08:00:00', 'Alasan' => 'Terjebak macet']),
            $report(['Tanggal' => '2020-02-03', 'Username' => 'test3', 'Jenis' => 'Sakit', 'Status' => 'Sakit Terkonfirmasi', 'Alasan' => 'Demam']),
            $report(['Tanggal' => '2020-02-04', 'Username' => 'test2', 'Jenis' => 'Masuk', 'Status' => 'Ditolak', 'Waktu Masuk (WIB)' => '2020-02-04 08:00:00', 'Alasan' => 'Terlambat', 'Catatan Pengurus' => 'Ditolak pengurus']),
            $report(['Tanggal' => '2020-02-05', 'Username' => 'test3', 'Jenis' => 'Izin', 'Status' => 'Izin Terkonfirmasi', 'Alasan' => "'=SUM(A1)", 'Catatan Pengurus' => "'=1+1"]),
        ];
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, AttendanceExport::HEADERS, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(CsvReport::cell(...), $row), ',', '"', '');
        }
        rewind($stream);
        $result = AttendanceImport::inspect((string) stream_get_contents($stream));
        fclose($stream);
        $this->assertTrue($result['valid']);
        $this->assertCount(4, $result['rows']);
        $this->assertSame('present', $result['rows'][0]['type']);
        $this->assertSame('Terjebak macet', $result['rows'][0]['admin_note']);
        $this->assertSame('', $result['rows'][0]['reason']);
        $this->assertSame('leave', $result['rows'][1]['type']);
        $this->assertSame('approved', $result['rows'][1]['status']);
        $this->assertSame('leave', $result['rows'][2]['type']);
        $this->assertSame('rejected', $result['rows'][2]['status']);
        $this->assertSame('=SUM(A1)', $result['rows'][3]['reason']);
        $this->assertSame('=1+1', $result['rows'][3]['admin_note']);
        $this->assertSame(['imported' => 4, 'updated' => 0], (new AttendanceModel())->importEntries($result['entries'], 1));
        $this->assertSame(4, Database::connect()->table('attendances')->countAllResults());
    }

    public function testCanonicalTemplateRowsAcceptExportLabelsAndOmittedTrailingCells(): void
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, AttendanceExport::HEADERS, ',', '"', '');
        fputcsv($stream, ['2020-02-06', '', 'test2', 'Siswa Uji Satu', '', 'Ya', 'Masuk', 'Hadir Terkonfirmasi', '2020-02-06 07:30:00', '', 'Catatan impor'], ',', '"', '');
        fputcsv($stream, ['2020-02-06', '', 'test3', 'Siswa Uji Dua', '', 'Ya', 'Izin', 'Izin Disetujui', '', 'Kunjungan dokter', ''], ',', '"', '');
        rewind($stream);
        $result = AttendanceImport::inspect((string) stream_get_contents($stream));
        fclose($stream);
        $this->assertTrue($result['valid']);
        $this->assertCount(2, $result['rows']);
        $this->assertSame('present', $result['rows'][0]['type']);
        $this->assertSame('approved', $result['rows'][0]['status']);
        $this->assertSame('2020-02-06 07:30:00', $result['rows'][0]['check_in_at']);
        $this->assertSame('Catatan impor', $result['rows'][0]['admin_note']);
        $this->assertSame('leave', $result['rows'][1]['type']);
        $this->assertSame('approved', $result['rows'][1]['status']);
        $this->assertSame('Kunjungan dokter', $result['rows'][1]['reason']);
        $this->assertSame(['imported' => 2, 'updated' => 0], (new AttendanceModel())->importEntries($result['entries'], 1));
    }

    public function testCsvAcceptsMoreThan500RowsForMultiMonthImport(): void
    {
        $rows = [];
        $start = new DateTimeImmutable('2020-01-01');
        for ($day = 0; $day < 251; $day++) {
            $date = $start->modify('+' . $day . ' days')->format('Y-m-d');
            foreach (['test2', 'test3'] as $username) {
                $rows[] = [$username, $date, 'leave', 'approved', '', 'Sakit', 'Impor multi bulan'];
            }
        }
        $this->assertCount(502, $rows);
        $result = AttendanceImport::inspect($this->csv($rows));
        $this->assertTrue($result['valid']);
        $this->assertCount(502, $result['rows']);
        $this->assertCount(502, $result['entries']);
        $this->assertSame(['imported' => 502, 'updated' => 0], (new AttendanceModel())->importEntries($result['entries'], 1));
        $this->assertSame(502, Database::connect()->table('attendances')->countAllResults());
        $this->assertSame(502, Database::connect()->table('attendance_logs')->countAllResults());
    }

    public function testCsvFileBoundsAndHeaders(): void
    {
        foreach (['', "bad,header\na,b\n", "\xFF", str_repeat('a', AttendanceImport::MAX_BYTES + 1)] as $content) {
            try {
                AttendanceImport::inspect($content);
                $this->fail('Invalid CSV accepted');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }
}
