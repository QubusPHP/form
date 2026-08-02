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

namespace Qubus\Form\FormBuilder\Decorator;

use Qubus\Form\FormBuilder\Control;
use Qubus\Form\FormBuilder\Decorator;

use function call_user_func;

/**
 * Simple validation decorator
 */
class SimpleValidation extends Decorator
{
    /** @var callable */
    protected $callback;

    /**
     * @param callable $callback
     */
    public function __construct(callable $callback)
    {
        $this->callback = $callback;
        $this->deep = false;
    }

    /**
     * Modify the value
     *
     * @param Control $element
     * @param mixed $isValid
     * @return mixed
     */
    public function validation(Control $element, mixed $isValid): mixed
    {
        if (! $isValid) {
            return false;
        }

        $message = '';
        $isValid = call_user_func($this->callback, $message);

        if (! $isValid) {
            $element->setError($message);
        }
        return $isValid;
    }
}
