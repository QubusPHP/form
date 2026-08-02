<?php

declare(strict_types=1);

namespace Qubus\Form\Tests;

use PHPUnit\Framework\TestCase;
use Qubus\Exception\Data\TypeException;
use Qubus\Form\FormBuilder\FileInput;
use Qubus\Form\FormBuilder\ImageInput;

final class FileInputTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testAllowedMimeTypesGenerateAcceptAttribute(): void
    {
        $input = new FileInput([
            'name' => 'document',
            'mime-types' => ['application/pdf', 'image/png'],
        ]);

        self::assertSame('application/pdf,image/png', $input->getAttr('accept'));
    }

    public function testExtensionsGenerateAcceptWhenMimeTypesAreAbsent(): void
    {
        $input = new FileInput(['name' => 'document', 'extensions' => ['pdf', '.docx']]);
        self::assertSame('.pdf,.docx', $input->getAttr('accept'));
    }

    public function testExplicitAcceptAttributeTakesPrecedence(): void
    {
        $input = new FileInput(
            ['name' => 'document', 'mime-types' => ['application/pdf']],
            ['accept' => '.custom']
        );

        self::assertSame('.custom', $input->getAttr('accept'));
    }

    public function testImageInputUsesConfiguredMimeTypesForAccept(): void
    {
        $input = new ImageInput(['mime-types' => ['image/jpeg', 'image/webp']]);
        self::assertSame('image/jpeg,image/webp', $input->getAttr('accept'));
    }

    public function testOptionalEmptyUploadIsValid(): void
    {
        $input = new FileInput(['name' => 'document']);
        $input->setValue(['error' => UPLOAD_ERR_NO_FILE]);

        self::assertNull($input->getValue());
        self::assertTrue($input->isValid());
    }

    public function testRequiredEmptyUploadIsInvalid(): void
    {
        $input = new FileInput(['name' => 'document', 'required' => true]);
        $input->setValue(['error' => UPLOAD_ERR_NO_FILE]);

        self::assertFalse($input->isValid());
    }

    public function testMaximumSizeUsesActualTemporaryFileSize(): void
    {
        $file = $this->temporaryFile('12345');
        $input = new FileInput(['name' => 'document', 'max-size' => 4]);
        $input->setValue($this->upload($file, 'small.txt', 1));

        self::assertFalse($input->isValid());
        self::assertStringContainsString('4 bytes', (string) $input->getError());
    }

    public function testMimeTypeIsDetectedFromFileContents(): void
    {
        $file = $this->temporaryFile('plain text');

        $allowed = new FileInput(['name' => 'document', 'mime-types' => ['text/plain']]);
        $allowed->setValue($this->upload($file, 'document.bin'));
        self::assertTrue($allowed->isValid());

        $rejected = new FileInput(['name' => 'document', 'mime-types' => ['application/pdf']]);
        $rejected->setValue($this->upload($file, 'document.pdf'));
        self::assertFalse($rejected->isValid());
    }

    public function testExtensionAllowListIsCaseInsensitive(): void
    {
        $file = $this->temporaryFile('plain text');
        $input = new FileInput(['name' => 'document', 'extensions' => ['TXT']]);
        $input->setValue($this->upload($file, 'NOTES.txt'));

        self::assertTrue($input->isValid());
    }

    public function testDisallowedExtensionFailsValidation(): void
    {
        $file = $this->temporaryFile('plain text');
        $input = new FileInput(['name' => 'document', 'extensions' => ['pdf']]);
        $input->setValue($this->upload($file, 'notes.txt'));

        self::assertFalse($input->isValid());
    }

    public function testInvalidMaximumSizeConfigurationIsRejected(): void
    {
        $this->expectException(TypeException::class);
        new FileInput(['max-size' => 0]);
    }

    private function temporaryFile(string $contents): string
    {
        $file = tempnam(sys_get_temp_dir(), 'qubus-form-');
        self::assertIsString($file);
        file_put_contents($file, $contents);
        $this->temporaryFiles[] = $file;

        return $file;
    }

    /** @return array{name: string, type: string, size: int, tmp_name: string, error: int} */
    private function upload(string $file, string $name, ?int $reportedSize = null): array
    {
        return [
            'name' => $name,
            'type' => 'application/octet-stream',
            'size' => $reportedSize ?? (int) filesize($file),
            'tmp_name' => $file,
            'error' => UPLOAD_ERR_OK,
        ];
    }
}
