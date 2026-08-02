<?php

/**
 * Qubus\Form
 *
 * @link       https://github.com/QubusPHP/form
 * @copyright  2023
 * @author     Joshua Parker <joshua@joshuaparker.dev>
 * @license    https://opensource.org/licenses/mit-license.php MIT License
 *
 * @since      1.0.0
 */

declare(strict_types=1);

namespace Qubus\Form\FormBuilder;

use Closure;
use DateTimeInterface;
use JsonException;
use Qubus\Exception\Data\TypeException;
use Qubus\Exception\Exception;
use Qubus\Form\Form;
use Qubus\Form\FormBuilder;
use Random\RandomException;

use function array_merge;
use function bin2hex;
use function is_a;
use function is_array;
use function is_string;
use function method_exists;
use function preg_replace;
use function preg_replace_callback;
use function sprintf;
use function str_replace;
use function strtr;
use function substr;
use function trigger_error;
use function trim;
use function ucwords;
use function random_bytes;

use const E_USER_WARNING;

/**
 * Base class for HTML elements.
 *
 * @option id    Element id
 * @option name  Element name
 */
abstract class Element
{
    /**
     * Element to use as factory
     *
     * @var Element|null
     */
    protected ?Element $builder = null;

    /**
     * Overwrite element types for factory method.
     * Only if this is the builder element.
     *
     * @var array<string, array{
     *      0: string,
     *      1?: array<string, mixed>,
     *      2?: array<string, mixed>
     *  }>
     */
    protected array $customTypes = [];

    /**
     * Element of which this is a component of.
     */
    protected ?Element $componentOf = null;

    /**
     * Parent element
     */
    protected ?Group $parent = null;

    /**
     * Decorators
     *
     * @var list<Decorator>
     */
    protected array $decorators = [];

    /**
     * Element options
     *
     * @var array<string, mixed>
     */
    protected array $options = [];

    /**
     * Error message
     *
     * @var null|string
     */
    protected ?string $error = null;

    /**
     * HTML attributes
     */
    public Attr $attr;

    /**
     * The HTML content
     *
     * @var string|Closure|null
     */
    protected string|Closure|null $content = null;

    /**
     * @param array<string, mixed> $options Element options
     * @param array<string, mixed> $attr    HTML attributes
     */
    public function __construct(array $options = [], array $attr = [])
    {
        if (! array_key_exists('id', $attr)) {
            $attr['id'] = fn (): ?string => $this->getOption('id') === false ? null : $this->getId();
        }

        $this->options = array_merge(
            ['decorate' => true],
            $this->options,
            $options
        );

        foreach ($this->options as $key => $value) {
            if (! isset($value)) {
                unset($this->options[$key]);
            }
        }

        $existingAttributes = isset($this->attr)
        ? $this->attr->getArrayCopy()
        : [];

        $this->attr = new Attr(array_merge($existingAttributes, $attr));
    }

    /**
     * Add a decorator to the element.
     *
     * @param string|Decorator $decorator Decorator object or name
     * @param mixed $args Additional arguments passed to the decorator factory.
     * @return static
     * @throws TypeException
     */
    public function addDecorator(string|Decorator $decorator, mixed ...$args): static
    {
        if (!$decorator instanceof Decorator) {
            $decorator = FormBuilder::decorator($decorator, ...$args);
        }

        $decorator->apply($this, false);
        $this->decorators[] = $decorator;

        return $this;
    }

    /**
     * Apply decorators from parent
     *
     * @param Element $parent
     */
    protected function applyDeepDecorators(Element $parent): void
    {
        if ($this->getOption('decorate') === false) {
            return;
        }

        foreach ($parent->getDecorators() as $decorator) {
            if ($decorator->isDeep()) {
                $decorator->apply($this, true);
            }
        }
    }

    /**
     * Get all decorators
     *
     * @return list<Decorator>
     */
    public function getDecorators(): array
    {
        $decorators = $this->decorators;

        if ($this->getOption('decorate') !== false && $this->parent !== null) {
            foreach ($this->parent->getDecorators() as $decorator) {
                if ($decorator->isDeep()) {
                    $decorators[] = $decorator;
                }
            }
        }

        return $decorators;
    }

    /**
     * Convert custom (form specific) type to general factory type.
     *
     * @param string $type Element type
     * @param array<string, mixed> $options Element options
     * @param array<string, mixed> $attr HTML attributes
     */
    protected function convertCustomType(string &$type, array &$options, array &$attr = []): void
    {
        if ($this->builder !== null) {
            $this->builder->convertCustomType($type, $options, $attr);
            return;
        }

        if (!isset($this->customTypes[$type])) {
            return;
        }

        $custom = $this->customTypes[$type];
        $type = $custom[0];

        if (isset($custom[1])) {
            $options = $custom[1] + $options;
        }

        if (isset($custom[2])) {
            $attr = $custom[2] + $attr;
        }
    }

    /**
     * Factory method
     *
     * @param string $type Element type
     * @param array<string, mixed> $options Element options
     * @param array<string, mixed> $attr HTML attributes
     * @return Element
     * @throws TypeException
     * @throws Exception
     */
    public function build(string $type, array $options = [], array $attr = []): Element
    {
        if ($this->builder !== null) {
            return $this->builder->build($type, $options, $attr);
        }

        $this->convertCustomType($type, $options, $attr);

        if ($type !== '' && $type[0] === ':') {
            $methodSuffix = preg_replace('/[^a-zA-Z0-9]/', ' ', substr($type, 1)) ?? '';
            $method = 'build' . str_replace(' ', '', ucwords($methodSuffix));

            if (!method_exists($this, $method)) {
                throw new Exception(
                    sprintf('Unknown field `%s`.', substr($type, 1))
                );
            }

            /** @var Element $built */
            $built = $this->{$method}(null, $options, $attr);
            return $built;
        }

        $element = FormBuilder::element($type, $options, $attr);
        $element->builder = $this;

        return $element;
    }

    /**
     * Get the form to which this element is added.
     *
     * @return Form|null
     */
    public function getForm(): ?Form
    {
        $parent = $this->componentOf ?? $this->parent;

        while ($parent !== null && !$parent instanceof Form) {
            $parent = $parent->getParent();
        }

        return $parent;
    }

    /**
     * Set element of which this a component of
     *
     * @param Element $element
     * @return static
     */
    protected function asComponentOf(Element $element): static
    {
        $this->componentOf = $element;

        if ($this->builder === null) {
            $this->builder = $element->builder ?? $element;
        }

        return $this;
    }

    /**
     * Check if element is used as a component
     *
     * @return bool
     */
    public function isComponent(): bool
    {
        return $this->componentOf !== null;
    }

    /**
     * Set parent element
     *
     * @param Group $parent
     * @return static
     * @throws Exception
     * @throws RandomException
     */
    protected function setParent(Group $parent): static
    {
        if ($parent === $this) {
            throw new Exception(
                sprintf(
                    "Parent can't be element itself for `%s`.",
                    $this->getName() ?? ''
                )
            );
        }

        $this->parent?->remove($this);

        $this->parent = $parent;

        if ($this->builder === null) {
            $this->builder = $parent->builder ?? $parent;
        }

        return $this;
    }

    /**
     * Return parent element
     *
     * @return Element|Group|null
     */
    public function getParent(): Element|Group|null
    {
        return $this->parent;
    }

    /**
     * Get parent or element of which this is an component.
     *
     * @return Element|null
     */
    public function end(): Element|null
    {
        return $this->componentOf ?: $this->getParent();
    }

    /**
     * Get element id.
     *
     * @return string
     * @throws RandomException
     */
    public function getId(): string
    {
        if (!array_key_exists('id', $this->options)) {
            $form = $this->getForm();

            if ($form !== null) {
                $name = $this->getName();

                if ($name !== null && $name !== '') {
                    $sanitized = preg_replace('/[^\w-]/', '', strtr($name, '[.', '--')) ?? '';
                    $id = $form->getId() . '-' . $sanitized;
                } else {
                    $id = 'field-' . bin2hex(random_bytes(6));
                }
            } else {
                $id = 'field-' . bin2hex(random_bytes(6));
            }

            $this->options['id'] = $id;
        }

        return (string) $this->options['id'];
    }

    /**
     * Return the name of the control.
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        $name = $this->getOption('name');

        return is_string($name) ? $name : null;
    }

    /**
     * Set HTML attribute(s).
     *
     * @param array<string, mixed>|string $attr   Attribute name or assoc array with attributes
     * @param mixed|null $value
     * @return static
     */
    final public function setAttr(array|string $attr, mixed $value = null): static
    {
        $this->attr->set($attr, $value);
        return $this;
    }

    public function attributes(array $attributes): static
    {
        return $this->setAttr($attributes);
    }

    public function option(string $name, mixed $value): static
    {
        return $this->setOption($name, $value);
    }

    public function options(array $options): static
    {
        return $this->setOption($options);
    }

    public function classes(array|string $classes): static
    {
        return $this->addClass($classes);
    }

    /**
     * Get an HTML attribute(s).
     * All attributes will be cased to their string representation.
     *
     * @param string|null $attr Attribute name, omit to get all attributes
     * @return array|string
     * @throws JsonException
     */
    final public function getAttr(?string $attr = null): array|string
    {
        return $this->attr->get($attr);
    }

    /**
     * Check if class is present
     *
     * @param string $class
     * @return bool
     * @throws JsonException
     */
    final public function hasClass(string $class): bool
    {
        return $this->attr->hasClass($class);
    }

    /**
     * Add a class
     *
     * @param array<int, string>|string $class  Multiple classes may be specified as array or using a space
     * @return static
     */
    final public function addClass(array|string $class): static
    {
        $this->attr->addClass($class);
        return $this;
    }

    /**
     * Remove a class
     *
     * @param array<int, string>|string $class Multiple classes may be specified as array or using a space
     * @return static
     * @throws JsonException
     */
    public function removeClass(array|string $class): static
    {
        $this->attr->removeClass($class);
        return $this;
    }

    /**
     * Set an option or array with options
     *
     * @param array<string, mixed>|string $option  Option name or array with options
     * @param mixed|null $value
     * @return static
     */
    public function setOption(array|string $option, mixed $value = null): static
    {
        if ($option === 'decorate' && $this->parent !== null) {
            $name = $this->getName();

            trigger_error(
                sprintf(
                    "You should set the 'decorate' option before adding %s to a form or group.",
                    $name !== null && $name !== '' ? "element '$name'" : 'an element'
                ),
                E_USER_WARNING
            );
        }

        if (is_array($option)) {
            foreach ($option as $key => $optionValue) {
                if ($optionValue === null) {
                    unset($this->options[$key]);
                } else {
                    $this->options[$key] = $optionValue;
                }
            }

            return $this;
        }

        if ($value === null) {
            unset($this->options[$option]);
        } else {
            $this->options[$option] = $value;
        }

        return $this;
    }

    /**
     * Get an option.
     *
     * @param string $option
     * @return mixed
     */
    public function getOption(string $option): mixed
    {
        if (array_key_exists($option, $this->options)) {
            return $this->options[$option];
        }

        if ($this->parent !== null) {
            return $this->parent->getOption($option);
        }

        return FormBuilder::$options[$option] ?? null;
    }

    /**
     * Get all options.
     * Bubbles to combine options of parent/ancestors.
     *
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        $defaults = $this->parent !== null
        ? $this->parent->getOptions()
        : FormBuilder::$options;

        return array_merge($defaults, $this->options);
    }

    /**
     * Validate the element.
     */
    final public function isValid(): bool
    {
        if ($this->getOption('validate') === false) {
            return true;
        }

        $valid = $this->validate();

        foreach ($this->getDecorators() as $decorator) {
            $valid = $decorator->validate($this, $valid);
        }

        return $valid;
    }

    /**
     * Standard validation for the element
     *
     * @return bool
     */
    protected function validate(): bool
    {
        return true;
    }

    /**
     * Set element content
     *
     * @param Closure|string|null $content Content as HTML
     * @return static
     */
    public function setContent(Closure|string|null $content = null): static
    {
        $this->content = $content;
        return $this;
    }

    /**
     * Get the element content
     *
     * @return string|null
     */
    final public function getContent(): ?string
    {
        $content = $this->renderContent() ?? '';

        foreach ($this->getDecorators() as $decorator) {
            $content = $decorator->renderContent($this, $content);
        }

        return $content;
    }

    /**
     * Render the element content
     *
     * @return string|null
     */
    protected function renderContent(): ?string
    {
        if ($this->content === null) {
            return null;
        }

        $content = $this->content;

        if ($content instanceof Closure) {
            $content = $content();
        }

        return (string) $content;
    }

    /**
     * Render the element
     *
     * @return string
     * @throws JsonException
     * @throws TypeException
     */
    protected function render(): string
    {
        /** @phpstan-ignore-next-line */
        $tagname = $this::TAGNAME;

        $attributes = $this->attr->render();
        return '<' . $tagname . ($attributes !== '' ? ' ' . $attributes : '') . '>'
        . $this->getContent() . '</' . $tagname . '>';
    }

    /**
     * Render the element to HTML.
     *
     * @return string
     * @throws JsonException
     * @throws TypeException
     */
    final public function toHtml(): string
    {
        $html = $this->render();

        foreach ($this->getDecorators() as $decorator) {
            $html = $decorator->render($this, $html);
        }

        return $html;
    }

    /**
     * Render the element to HTML.
     *
     * @return string
     * @throws JsonException
     */
    final public function __toString()
    {
        return $this->toHtml();
    }

    /**
     * Parse a message, inserting values for placeholders.
     *
     * @param string $message
     * @return string
     */
    public function parse(string $message): string
    {
        $result = preg_replace_callback(
            '/{{\s*([^}]+)\s*}}/',
            [$this, 'resolvePlaceholder'],
            $message
        );

        return $result ?? $message;
    }

    /**
     * Get a value for a placeholder
     *
     * @param array<int, string>|string $var
     * @return string
     * @throws JsonException
     */
    protected function resolvePlaceholder(string|array $var): string
    {
        if (is_array($var)) {
            $var = $var[1] ?? '';
        }

        $value = $this->getOption($var);

        if ($value === null) {
            $value = $this->getAttr($var);
        }

        if ($value instanceof Control) {
            return (string) $value->getValue();
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }

    /**
     * Convert an element to another type.
     * Simply returns $this if element is already of correct type.
     *
     * @param string $type
     * @return Element
     * @throws Exception
     * @throws TypeException
     * @throws JsonException
     */
    public function convertTo(string $type): Element|static
    {
        $options = [];
        $attr = [];
        $this->convertCustomType($type, $options, $attr);

        if (
                isset(FormBuilder::$elements[$type]) &&
                isset(FormBuilder::$elements[$type][0]) &&
                is_string(FormBuilder::$elements[$type][0]) &&
                is_a($this, FormBuilder::$elements[$type][0])
        ) {
            return $this;
        }

        $new = $this->build($type);

        foreach (get_object_vars($this) as $prop => $value) {
            $new->{$prop} = $value;
        }

        $new->setOption($options);
        $new->setAttr($attr);
        $new->onClone();

        if ($this->parent !== null) {
            foreach ($this->parent->children as &$child) {
                if ($child === $this) {
                    $child = $new;
                    break;
                }
            }
            unset($child);
        }

        return $new;
    }

    /**
     * Set the error message.
     *
     * @param string $error  The error message
     * @return void
     */
    public function setError(string $error): void
    {
        $this->error = trim($this->parse($error));
    }

    /**
     * Get the error message (after validation).
     *
     * @return string|null
     */
    public function getError(): string|null
    {
        return $this->error;
    }

    /**
     * Magic method called after cloning element.
     *
     * @throws JsonException
     */
    public function __clone()
    {
        $this->onClone();
    }

    /**
     * Method called after cloning on copying element.
     *
     * @throws JsonException
     */
    protected function onClone(): void
    {
        foreach (get_object_vars($this) as $prop => $value) {
            if ($value instanceof Closure) {
                $this->{$prop} = $value->bindTo($this, static::class) ?? $value;
            }
        }

        foreach ($this->attr as $key => $value) {
            if ($value instanceof Closure) {
                $this->attr[$key] = $value->bindTo($this, static::class) ?? $value;
            }
        }

        $classes = $this->attr->get('class') ?: null;
        if (is_array($classes)) {
            foreach ($classes as $index => $value) {
                if ($value instanceof Closure) {
                    $classes[$index] = $value->bindTo($this, static::class) ?? $value;
                }
            }

            $this->attr['class'] = $classes;
        }
    }

    /**
     * Add a child to the group.
     *
     * @param string|Element $child
     * @param array $options Element options
     * @param array $attr HTML attributes
     * @return static
     */
    public function add(Element|string $child, array $options = [], array $attr = []): static
    {
        return $this;
    }
}
