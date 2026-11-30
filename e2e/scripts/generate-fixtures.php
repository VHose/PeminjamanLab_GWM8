<?php

/**
 * Generator otomatis file dummy & sampel uji untuk Playwright E2E Testing.
 * Menghasilkan file binary valid (PDF, PNG, JPG, DOCX, XLSX, CSV) serta file invalid/oversized
 * di dalam folder e2e/fixtures/.
 */

require __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$fixturesDir = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'fixtures';
if (!is_dir($fixturesDir)) {
    mkdir($fixturesDir, 0777, true);
}

// 1. Valid PDF (minimal %PDF-1.4 structure)
$minimalPdf = "%PDF-1.4\n"
    . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
    . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
    . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R >>\nendobj\n"
    . "4 0 obj\n<< /Length 44 >>\nstream\nBT /F1 12 Tf 20 100 Td (Surat Izin Kegiatan E2E) Tj ET\nendstream\nendobj\n"
    . "xref\n0 5\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000192 00000 n \n"
    . "trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n286\n%%EOF\n";

file_put_contents($fixturesDir . '/valid-document.pdf', $minimalPdf);
for ($i = 1; $i <= 6; $i++) {
    file_put_contents($fixturesDir . "/valid-extra-{$i}.pdf", $minimalPdf);
}

// 2. Valid PNG (1x1 transparent PNG binary)
$validPng = base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
);
file_put_contents($fixturesDir . '/valid-image.png', $validPng);

// 3. Valid JPG (1x1 valid JPEG binary)
if (function_exists('imagecreatetruecolor')) {
    $im = imagecreatetruecolor(10, 10);
    $bg = imagecolorallocate($im, 37, 99, 235);
    imagefill($im, 0, 0, $bg);
    ob_start();
    imagejpeg($im, null, 85);
    $jpgBytes = ob_get_clean();
    imagedestroy($im);
    file_put_contents($fixturesDir . '/valid-photo.jpg', $jpgBytes);
} else {
    $minimalJpg = base64_decode(
        '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='
    );
    file_put_contents($fixturesDir . '/valid-photo.jpg', $minimalJpg);
}

// 4. Valid DOCX (real OpenXML ZIP container so PHP fileinfo detects genuine DOCX MIME)
if (class_exists('ZipArchive')) {
    $docxPath = $fixturesDir . '/valid-proposal.docx';
    if (file_exists($docxPath)) {
        unlink($docxPath);
    }
    $zip = new ZipArchive();
    if ($zip->open($docxPath, ZipArchive::CREATE) === true) {
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body><w:p><w:r><w:t>Proposal Kegiatan Peminjaman Lab E2E</w:t></w:r></w:p></w:body>'
            . '</w:document>');
        $zip->close();
    }
}

// 5. Invalid Extension / Binary (.exe with MZ PE header & .txt for booking attachment rejection)
file_put_contents($fixturesDir . '/invalid-script.exe', "MZ\x90\x00\x03\x00\x00\x00DummyExecutableForNegativeTest");
file_put_contents($fixturesDir . '/invalid-notes.txt', "Berkas teks biasa yang tidak boleh diterima sebagai lampiran peminjaman.\n");

// 6. Oversized files for max upload boundary negative tests:
// - Booking attachment max: 5120 KB (5 MB) -> generate ~5.5 MB PDF
$oversizedPdfPath = $fixturesDir . '/oversized-6mb.pdf';
if (!file_exists($oversizedPdfPath) || filesize($oversizedPdfPath) < 5600000) {
    $fh = fopen($oversizedPdfPath, 'wb');
    fwrite($fh, "%PDF-1.4\n%");
    $chunk = str_repeat('A', 1024 * 256); // 256 KB
    for ($i = 0; $i < 23; $i++) { // ~5.75 MB
        fwrite($fh, $chunk);
    }
    fwrite($fh, "\n%%EOF\n");
    fclose($fh);
}

// - Staff upload max: 2048 KB (2 MB) -> generate ~2.3 MB CSV
$oversizedStaffCsvPath = $fixturesDir . '/oversized-3mb.csv';
if (!file_exists($oversizedStaffCsvPath) || filesize($oversizedStaffCsvPath) < 2300000) {
    $fh = fopen($oversizedStaffCsvPath, 'wb');
    fwrite($fh, "NIK,Nama,Email,Peran,KodeProdi\n");
    $line = "STF999,Staf Dummy Ukuran Besar,staf999@example.com,Staf_Lab,72\n";
    $block = str_repeat($line, 1000);
    while (ftell($fh) < 2350000) {
        fwrite($fh, $block);
    }
    fclose($fh);
}

// - Schedule import max: 10240 KB (10 MB) -> generate ~10.6 MB CSV
$oversizedSchedCsvPath = $fixturesDir . '/oversized-11mb.csv';
if (!file_exists($oversizedSchedCsvPath) || filesize($oversizedSchedCsvPath) < 10700000) {
    $fh = fopen($oversizedSchedCsvPath, 'wb');
    fwrite($fh, "Semester,Kode MK,Mata Kuliah,NIK,Dosen,Kode Kelas,Hari,Jam Awal,Jam Akhir,Ruang\n");
    $line = "1,INF999,Mata Kuliah Dummy Besar,720999,Dosen Dummy,A,Senin,07.00,09.00,Lab ADV 1\n";
    $block = str_repeat($line, 2000);
    while (ftell($fh) < 10800000) {
        fwrite($fh, $block);
    }
    fclose($fh);
}

// 7. Staff Upload CSV & XLSX fixtures
$staffCsv = "NIK,Nama,Email,Peran,KodeProdi\n"
    . "STFE2E1,Staf E2E Satu,staf.e2e1@maranatha.ac.id,Staf_Lab,72\n"
    . "729901,Dosen E2E Upload,729901@maranatha.ac.id,Dosen,72\n";
file_put_contents($fixturesDir . '/staff-valid.csv', $staffCsv);

$staffMalformedCsv = "# Komentar saja\nBarisTanpaKoma\nHanyaDua,Kolom\n";
file_put_contents($fixturesDir . '/staff-malformed.csv', $staffMalformedCsv);

$staffSheet = new Spreadsheet();
$sActive = $staffSheet->getActiveSheet();
$sActive->fromArray([
    ['NIK', 'Nama', 'Email', 'Peran', 'KodeProdi'],
    ['STFE2E2', 'Staf E2E Excel', 'staf.e2e2@maranatha.ac.id', 'Staf_Lab', '72'],
]);
(new Xlsx($staffSheet))->save($fixturesDir . '/staff-sample.xlsx');

// 8. Schedule Import CSV & XLSX baseline fixtures (fallback jika user tidak melampirkan file khusus)
$scheduleRows = [
    ['Semester', 'Kode MK', 'Mata Kuliah', 'NIK', 'Dosen', 'Kode Kelas', 'Hari', 'Jam Awal', 'Jam Akhir', 'Ruang'],
    ['1', 'INFE2E01', 'Pemrograman E2E (Teori)', '729910', 'Dr. Dosen E2E, M.T.', 'A', 'Sabtu', '18.00', '19.30', 'Lab ADV 4'],
    ['1', 'INFE2E01', 'Pemrograman E2E (Praktikum)', '729910', 'Dr. Dosen E2E, M.T.', 'A', 'Sabtu', '19.30', '21.00', 'Lab ADV 4'],
    ['1', 'MKUE2E01', 'Mata Kuliah Ruang Teori (Dilewati)', '320099', 'Dosen Umum', 'A', 'Senin', '08.00', '10.00', 'H02A08'],
];

$csvFp = fopen($fixturesDir . '/schedule-sample.csv', 'wb');
foreach ($scheduleRows as $r) {
    fputcsv($csvFp, $r);
}
fclose($csvFp);

$schedSheet = new Spreadsheet();
$schedSheet->getActiveSheet()->fromArray($scheduleRows);
(new Xlsx($schedSheet))->save($fixturesDir . '/schedule-sample.xlsx');

$nonLabCsv = "Semester,Kode MK,Mata Kuliah,NIK,Dosen,Kode Kelas,Hari,Jam Awal,Jam Akhir,Ruang\n"
    . "1,MKU999,Pancasila Umum,320001,Dosen MKU,A,Senin,08.00,10.00,H04A10\n"
    . "1,BROKEN,,,Dosen Tanpa Ruang,A,Minggu,99.99,99.99,Ruang Tidak Ada\n";
file_put_contents($fixturesDir . '/schedule-nonlab-only.csv', $nonLabCsv);

echo "Generated fixtures successfully in: {$fixturesDir}\n";
foreach (scandir($fixturesDir) as $f) {
    if ($f === '.' || $f === '..') continue;
    $sizeKb = round(filesize($fixturesDir . '/' . $f) / 1024, 2);
    echo " - {$f} ({$sizeKb} KB)\n";
}
