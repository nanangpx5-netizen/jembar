<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class FileModelTest extends TestCase
{
    private PDO $pdo;
    private FileModel $fm;

    protected function setUp(): void
    {
        if (PHP_SAPI !== 'cli') {
            $this->markTestSkipped('CLI only');
        }
        try {
            $this->pdo = jembar_db();
        } catch (Throwable $e) {
            $this->markTestSkipped('Database tidak tersedia: ' . $e->getMessage());
        }
        $this->fm = new FileModel($this->pdo);
    }

    public function testSanitizeFileNameRejectsEmpty(): void
    {
        $this->assertSame('', $this->fm->sanitizeFileName(''));
        $this->assertSame('', $this->fm->sanitizeFileName('.'));
        $this->assertSame('', $this->fm->sanitizeFileName('..'));
    }

    public function testSanitizeFileNameRemovesDangerousChars(): void
    {
        $this->assertSame('berkas_baru.pdf', $this->fm->sanitizeFileName('berkas_baru.pdf'));
        $this->assertSame('file__nama.txt', $this->fm->sanitizeFileName('file  nama.txt'));
    }

    public function testIsAllowedExtensionRejectsPhp(): void
    {
        $this->assertFalse($this->fm->isAllowedExtension('evil.php'));
        $this->assertFalse($this->fm->isAllowedExtension('evil.phtml'));
        $this->assertFalse($this->fm->isAllowedExtension('script.js'));
        $this->assertTrue($this->fm->isAllowedExtension('dokumen.pdf'));
        $this->assertTrue($this->fm->isAllowedExtension('laporan.xlsx'));
    }

    public function testValidateUploadRejectsDoubleExtension(): void
    {
        $r = $this->fm->validateUpload(['name' => 'evil.php.jpg', 'size' => 100, 'error' => UPLOAD_ERR_OK, 'tmp_name' => '/nonexistent'], 26214400);
        $this->assertFalse($r['ok'] ?? true);
    }

    public function testValidateUploadHasNoAppSizeLimitByDefault(): void
    {
        // Tanpa batas ukuran aplikasi: berkas puluhan GB lolos tahap ukuran
        // (berhenti di cek is_uploaded_file karena tmp_name bukan upload sungguhan).
        $r = $this->fm->validateUpload(['name' => 'big.pdf', 'size' => 53687091200, 'error' => UPLOAD_ERR_OK, 'tmp_name' => '/nonexistent']);
        $this->assertSame('File upload tidak valid', $r['error'] ?? '');

        // Batas eksplisit >0 tetap dihormati bila pemanggil menetapkannya.
        $r = $this->fm->validateUpload(['name' => 'big.pdf', 'size' => 30000000, 'error' => UPLOAD_ERR_OK, 'tmp_name' => '/nonexistent'], 26214400);
        $this->assertFalse($r['ok'] ?? true);
        $this->assertStringStartsWith('Ukuran file melebihi batas maksimal', (string)($r['error'] ?? ''));
    }

    public function testResolveExistingFileRejectsPathTraversal(): void
    {
        $baseDir = jembar_resolve_folder_base('Umum');
        if ($baseDir === null) {
            $this->markTestSkipped('Folder Umum tidak tersedia di storage');
        }
        $this->assertNull($this->fm->resolveExistingFile($baseDir, '../etc'));
        $this->assertNull($this->fm->resolveExistingFile($baseDir, "a\0b"));
        $this->assertNull($this->fm->resolveExistingFile($baseDir, 'php://filter/read=convert.base64-encode/resource=x'));
    }
}
