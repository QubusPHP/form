<?php

declare(strict_types=1);

namespace Qubus\Form\FormBuilder;

final class ImageInput extends FileInput
{
    public function __construct(array $options = [], array $attributes = [])
    {
        $options['type'] = 'file';
        if (
            ! isset($attributes['accept'])
            && ! isset($options['mime-types'])
            && ! isset($options['extensions'])
        ) {
            $attributes['accept'] = 'image/*';
        }
        parent::__construct($options, $attributes);
    }

    public function imageInfo(): ?array
    {
        $value = $this->getValue();
        if (! is_array($value) || ($value['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $tmpName = $value['tmp_name'] ?? null;
        if (! is_string($tmpName) || ! is_uploaded_file($tmpName)) {
            return null;
        }

        $info = getimagesize($tmpName);
        return $info === false ? null : $info;
    }

    public function validate(): bool
    {
        return parent::validate() && ($this->getValue() === null || $this->imageInfo() !== null);
    }
}
