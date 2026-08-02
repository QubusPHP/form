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
use Random\RandomException;

use function array_merge;
use function htmlspecialchars;
use function implode;
use function in_array;
use function is_array;

/**
 * Representation of a set of radio buttons or checkboxes in a form.
 *
 * @option bool single-line  Put all items on a single line
 * @option bool add-hidden   Add hidden input so a value is send when nothing is checked
 */
class ChoiceList extends Choice
{
    /**
     * @param array $options Element options
     * @param array $attr HTML attributes
     * @throws TypeException
     * @throws Exception
     */
    public function __construct(array $options = [], array $attr = [])
    {
        parent::__construct($options, $attr);
        $this->addClass('choicelist');

        unset($this->attr['name'], $this->attr['multiple'], $this->attr['required']);
    }

    /**
     * Render the content of the HTML element.
     *
     * @return string
     * @throws RandomException
     */
    protected function renderContent(): string
    {
        $this->getId();
        $name = (string) $this->getName();
        $value = $this->getValue();
        $items = $this->getItems();
        $required = $this->getOption('required');
        $type = $this->getOption('multiple') ? 'checkbox' : 'radio';
        if ($type === 'checkbox' && ! str_ends_with($name, '[]')) {
            $name .= '[]';
        }

        $selectedFirst = (bool) $this->getOption('selected-first');
        $singleLine = (bool) $this->getOption('single-line');

        // Build inputs
        $inputs = $inputsFirst = [];

        foreach ($items as $key => $val) {
            $selected = ! is_array($value)
            ? (string) $key === (string) $value
            : in_array((string) $key, array_map('strval', $value), true);

            $escapedName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $escapedKey = htmlspecialchars((string) $key, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $escapedLabel = htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $htmlAttrs = 'type="' . $type . '" name="' . $escapedName . '"'
            . ' value="' . $escapedKey . '"' . ($selected ? ' checked' : '') . ($required ? ' required' : '');
            $input = "<label><input $htmlAttrs> " . $escapedLabel . "</label>";

            if (! $singleLine) {
                $input = '<div>' . $input . '</div>';
            }

            if ($selected && $selectedFirst) {
                $inputsFirst[] = $input;
            } else {
                $inputs[] = $input;
            }
        }

        $hidden = $type === 'checkbox' && $this->getOption('add-hidden') ?
        '<input type="hidden" name="'
        . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" value="">' . "\n" : '';

        return $hidden . implode("\n", array_merge($inputsFirst, $inputs));
    }

    /**
     * Render the input control to HTML.
     *
     * @return string
     * @throws JsonException
     */
    public function renderElement(): string
    {
        if ($this->getOption('single-line')) {
            $this->addClass('choicelist-single-line');
        }

        // Build html control
        $attributes = $this->attr->render();
        return '<div' . ($attributes !== '' ? ' ' . $attributes : '') . ">\n"
        . $this->getContent() . "\n"
        . "</div>";
    }
}
