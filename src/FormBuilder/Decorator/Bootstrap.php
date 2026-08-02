<?php

declare(strict_types=1);

namespace Qubus\Form\FormBuilder\Decorator;

use JsonException;
use Qubus\Exception\Data\TypeException;
use Qubus\Exception\Exception;
use Qubus\Form\FormBuilder\Button;
use Qubus\Form\FormBuilder\Control;
use Qubus\Form\FormBuilder\Decorator;
use Qubus\Form\FormBuilder\Element;
use Qubus\Form\FormBuilder\Input;
use Qubus\Form\FormBuilder\Select;
use Qubus\Form\FormBuilder\Textarea;
use Qubus\Form\FormBuilder\WithComponents;

final class Bootstrap extends Decorator
{
    public const int VERSION_4 = 4;
    public const int VERSION_5 = 5;

    public static string $defaultFontset = 'fa';

    /**
     * @throws TypeException
     */
    public function __construct(private readonly int $version = self::VERSION_5)
    {
        if (! in_array($version, [self::VERSION_4, self::VERSION_5], true)) {
            throw new TypeException('Bootstrap version must be 4 or 5.');
        }

        $this->deep = true;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * @throws JsonException
     */
    public function apply(Element $element, bool $deep): void
    {
        if ($this->isButton($element)) {
            $styles = preg_split('/\s+/', (string) ($element->getOption('btn') ?: 'secondary')) ?: [];
            $element->addClass('btn');
            foreach ($styles as $style) {
                if ($style !== '') {
                    $element->addClass('btn-' . $style);
                }
            }
        } elseif ($element instanceof Select) {
            $element->addClass($this->version === self::VERSION_5 ? 'form-select' : 'form-control');
        } elseif (
            $element instanceof Textarea
            || ($element instanceof Input && ! in_array($element->getType(), ['checkbox', 'radio', 'hidden'], true))
        ) {
            $element->addClass('form-control');
        }

        if (! $element instanceof WithComponents) {
            return;
        }

        $container = $element->getComponent('container');
        $container?->addClass($this->version === self::VERSION_4 ? 'form-group' : 'mb-3');

        $label = $element->getComponent('label');
        if ($label !== null && $element->getOption('label') !== 'inside') {
            $label->addClass($this->version === self::VERSION_4 ? 'col-form-label' : 'form-label');
        }

        $element->newComponent('help', 'div', [], [
            'class' => $this->version === self::VERSION_4 ? 'form-text text-muted' : 'form-text',
        ])->setContent(
            fn (): string => htmlspecialchars(
                (string) ($element->getOption('help') ?? ''),
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            )
        );
    }

    /**
     * @param Element|WithComponents $element
     * @param string $html
     * @return string
     * @throws Exception
     * @throws TypeException
     * @throws JsonException
     */
    public function render(Element|WithComponents $element, string $html): string
    {
        if (! $element instanceof WithComponents || ! $element instanceof Control) {
            return $html;
        }

        $container = $element->getComponent('container');
        if ($container === null) {
            return $html;
        }

        $container->setContent(null);
        $label = $element->getComponent('label');
        $insideLabel = $element->getOption('label') === 'inside';

        if ($element instanceof Input && in_array($element->getType(), ['checkbox', 'radio'], true)) {
            $container->addClass($this->version === self::VERSION_4 ? 'form-check' : 'form-check');
            $element->addClass('form-check-input');
            $label?->addClass('form-check-label');
            $control = $element->renderElement();
            $container->add(
                $insideLabel && $label !== null
                    ? $label->setContent(
                        $control . ' '
                        . htmlspecialchars(
                            $element->getLabelDescription(),
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        )
                    )
                    : $control
            );
        } else {
            if ($element->getOption('label') && ! $insideLabel && $label !== null) {
                $container->add($label);
            }

            $control = $insideLabel && $label !== null
            ? $label->setContent($element->renderElement())
            : $element->renderElement();
            $prepend = $element->getOption('prepend');
            $append = $element->getOption('append');

            if (($prepend !== null && $prepend !== '') || ($append !== null && $append !== '')) {
                $group = $element->newComponent('input-group', 'div', [], ['class' => 'input-group']);
                if ($prepend !== null && $prepend !== '') {
                    $group->add($element->getComponent('prepend')->addClass('input-group-text'));
                }
                $group->add($control);
                if ($append !== null && $append !== '') {
                    $group->add($element->getComponent('append')->addClass('input-group-text'));
                }
                $container->add($group);
            } else {
                $container->add($control);
            }
        }

        $help = $element->getComponent('help');
        if ($help !== null && $element->getOption('help')) {
            $container->add($help);
        }

        if ($element->getError() !== null && $element->getError() !== '') {
            $element->addClass('is-invalid');
            $error = $element->getComponent('error');
            $error?->removeClass('error')->addClass('invalid-feedback');
            if ($error !== null) {
                $container->add($error);
            }
        }

        $script = $element->getValidationScript();
        if ($script !== '') {
            $container->add($script);
        }

        return (string) $container;
    }

    /**
     * @throws JsonException
     */
    private function isButton(Element $element): bool
    {
        return $element instanceof Button
        || ($element instanceof Input && in_array($element->getType(), ['button', 'submit', 'reset'], true))
        || $element->hasClass('btn')
        || (bool) $element->getOption('btn');
    }

    public static function icon(string $icon, ?string $fontset = null): string
    {
        $fontset ??= self::$defaultFontset;
        $class = trim($fontset . ' ' . $fontset . '-' . $icon);

        return '<i class="' . htmlspecialchars($class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></i>';
    }
}
