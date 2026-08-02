<?php

declare(strict_types=1);

namespace Qubus\Form\FormBuilder;

use Qubus\Exception\Data\TypeException;
use RuntimeException;

use const DIRECTORY_SEPARATOR;
use const FILEINFO_MIME_TYPE;
use const PATHINFO_EXTENSION;
use const UPLOAD_ERR_NO_FILE;
use const UPLOAD_ERR_OK;

class FileInput extends Input
{
    public function __construct(array $options = [], array $attributes = [])
    {
        $this->validateConfiguration($options);
        $options['type'] = 'file';

        if (! isset($attributes['accept'])) {
            $accept = $this->buildAcceptAttribute($options);
            if ($accept !== null) {
                $attributes['accept'] = $accept;
            }
        }

        parent::__construct($options, $attributes);
    }

    public function setValue(mixed $value): static
    {
        if (is_array($value) && ($value['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
            return parent::setValue(null);
        }

        return parent::setValue($value);
    }

    public function validate(): bool
    {
        if (! $this->validateRequired()) {
            return false;
        }

        $upload = $this->getValue();
        if ($upload === null || $upload === '') {
            return true;
        }

        if (! is_array($upload) || ! $this->validateUpload()) {
            return false;
        }

        $tmpName = $upload['tmp_name'] ?? null;
        if (! is_string($tmpName) || ! is_file($tmpName)) {
            $this->setError($this->getOption('error:upload')[UPLOAD_ERR_NO_FILE]);
            return false;
        }

        $maxSize = $this->getOption('max-size');
        $actualSize = filesize($tmpName);
        if (is_int($maxSize) && ($actualSize === false || $actualSize > $maxSize)) {
            $this->setError($this->getOption('error:max-size'));
            return false;
        }

        $mimeTypes = $this->normalizedList($this->getOption('mime-types'));
        if ($mimeTypes !== [] && ! $this->mimeTypeAllowed($this->detectMimeType($tmpName), $mimeTypes)) {
            $this->setError($this->getOption('error:mime-type'));
            return false;
        }

        $extensions = $this->normalizedList($this->getOption('extensions'));
        $extension = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
        if ($extensions !== [] && ! in_array($extension, $extensions, true)) {
            $this->setError($this->getOption('error:extension'));
            return false;
        }

        return true;
    }

    public function isUploaded(): bool
    {
        $value = $this->getValue();

        return is_array($value)
        && ($value['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
        && isset($value['tmp_name'])
        && is_string($value['tmp_name'])
        && is_uploaded_file($value['tmp_name']);
    }

    public function moveUploadedFile(string $destination, bool $overwrite = false): string
    {
        if (! $this->isUploaded()) {
            throw new RuntimeException('No valid uploaded file is available.');
        }

        $upload = $this->getValue();
        if (is_dir($destination)) {
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) $upload['name']));
            $destination = rtrim($destination, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeName;
        }

        $directory = dirname($destination);
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create upload directory `%s`.', $directory));
        }

        if (file_exists($destination) && ! $overwrite) {
            throw new RuntimeException(sprintf('Destination `%s` already exists.', $destination));
        }

        if (! move_uploaded_file($upload['tmp_name'], $destination)) {
            throw new RuntimeException('Unable to move the uploaded file.');
        }

        return $destination;
    }

    protected function detectMimeType(string $filename): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($filename);

        return is_string($mimeType) ? strtolower($mimeType) : 'application/octet-stream';
    }

    /** @param list<string> $allowed */
    private function mimeTypeAllowed(string $actual, array $allowed): bool
    {
        foreach ($allowed as $mimeType) {
            if ($actual === $mimeType) {
                return true;
            }

            if (str_ends_with($mimeType, '/*') && str_starts_with($actual, substr($mimeType, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function normalizedList(mixed $value): array
    {
        if ($value === null || $value === false || $value === '') {
            return [];
        }

        $values = is_array($value) ? $value : [$value];
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $item): string => strtolower(ltrim(trim((string) $item), '.')),
            $values
        ), static fn (string $item): bool => $item !== '')));
    }

    /**
     * @param array $options
     * @return void
     * @throws TypeException
     */
    private function validateConfiguration(array $options): void
    {
        if (isset($options['max-size']) && (! is_int($options['max-size']) || $options['max-size'] <= 0)) {
            throw new TypeException('The `max-size` option must be a positive integer measured in bytes.');
        }

        foreach (['mime-types', 'extensions'] as $option) {
            if (isset($options[$option]) && ! is_string($options[$option]) && ! is_array($options[$option])) {
                throw new TypeException(sprintf('The `%s` option must be a string or array.', $option));
            }
        }
    }

    private function buildAcceptAttribute(array $options): ?string
    {
        $mimeTypes = $this->normalizedList($options['mime-types'] ?? null);
        if ($mimeTypes !== []) {
            return implode(',', $mimeTypes);
        }

        $extensions = $this->normalizedList($options['extensions'] ?? null);
        return $extensions === [] ? null : implode(',', array_map(
            static fn (string $extension): string => '.' . $extension,
            $extensions
        ));
    }
}
