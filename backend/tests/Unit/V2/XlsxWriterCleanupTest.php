<?php

namespace Tests\Unit\V2;

use App\Services\V2\Export\XlsxWriter;
use JsonSerializable;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class XlsxWriterCleanupTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bi-xlsx-cleanup-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_it_removes_the_temporary_xlsx_after_a_successful_write(): void
    {
        $binary = (new XlsxWriter($this->directory))->write(
            [['Laporan', 'Nilai'], ['RPT-01', 1000]],
            [['Detail'], ['Baris-1']],
        );

        $this->assertNotSame('', $binary);
        $this->assertSame([], $this->remainingFiles());
    }

    public function test_it_removes_the_temporary_xlsx_when_generation_fails(): void
    {
        $unserializable = new class implements JsonSerializable {
            public function jsonSerialize(): mixed
            {
                throw new RuntimeException('Kegagalan uji XLSX.');
            }
        };

        try {
            (new XlsxWriter($this->directory))->write(
                [['Laporan']],
                [['Detail', $unserializable]],
            );
            $this->fail('Ekspor seharusnya gagal.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Kegagalan uji XLSX.', $exception->getMessage());
        }

        $this->assertSame([], $this->remainingFiles());
    }

    /**
     * @return list<string>
     */
    private function remainingFiles(): array
    {
        return array_values(glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: []);
    }
}
