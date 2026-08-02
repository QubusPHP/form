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

use JsonException;
use Qubus\Exception\Data\TypeException;
use Qubus\Exception\Exception;

use function htmlspecialchars;

/**
 * Base class for a link or button.
 */
abstract class Action extends Element implements WithComponents
{
    use Components;

    public const string TAGNAME = '';

    /**
     * @param array $options Element options
     * @param array $attrs HTML attributes
     * @throws TypeException
     * @throws Exception
     */
    public function __construct(array $options = [], array $attrs = [])
    {
        $options += ['label' => false, 'escape' => true];
        parent::__construct($options, $attrs);

        $this->initComponents();
    }

    /**
     * Get the description of the element.
     *
     * @return string
     */
    public function getDescription(): string
    {
        return (string) ($this->getOption('description') ?? '');
    }

    /**
     * Validate the element.
     *
     * @return bool
     */
    public function validate(): bool
    {
        return true;
    }

    /**
     * Render the content of the element.
     *
     * @return string
     */
    protected function renderContent(): string
    {
        $content = $this->getDescription();
        if ($this->getOption('escape')) {
            $content = htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return $content;
    }

    /**
     * Render the element.
     *
     * @return string
     * @throws JsonException
     */
    public function renderElement(): string
    {
        $tagname = $this::TAGNAME;
        $attributes = $this->attr->render();
        return '<' . $tagname . ($attributes !== '' ? ' ' . $attributes : '') . '>'
        . $this->getContent() . '</' . $tagname . '>';
    }
}
