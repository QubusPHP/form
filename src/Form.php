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

namespace Qubus\Form;

use JsonException;
use Qubus\Exception\Data\TypeException;
use Qubus\Exception\Exception;
use Qubus\Form\FormBuilder\Group;
use Random\RandomException;

use function bin2hex;
use function random_bytes;
use function strtolower;

/**
 * Representation of an HTML <form>.
 *
 * @option method  Form method attribute
 * @option action  Form action attribute
 */
class Form extends Group
{
    /** @var string */
    public const string TAGNAME = 'form';

    private ?string $csrfToken = null;

    private string $csrfField = '_token';

    /**
     * @param array $options Element options
     * @param array $attr    HTML attributes
     */
    public function __construct(array $options = [], array $attr = [])
    {
        if (isset($options['method'])) {
            $attr['method'] = $options['method'];
        }
        $attr += ['method' => 'post'];

        if (isset($options['action'])) {
            $attr['action'] = $options['action'];
        }

        unset($options['method'], $options['action']);
        parent::__construct($options, $attr);
    }

    /**
     * Get unique identifier.
     *
     * @throws RandomException
     */
    public function getId(): string
    {
        if (! isset($this->options['id'])) {
            $this->options['id'] = isset($this->options['name']) ?
            $this->options['name'] . '-form' :
            'form-' . bin2hex(random_bytes(6));
        }

        return $this->options['id'];
    }

    /**
     * Check if method matches and apply $_POST or $_GET parameters.
     *
     * @param bool $apply Set values using $_POST or $_GET parameters
     * @param array|null $server
     * @param array|null $query
     * @param array|null $body
     * @param array|null $files
     * @return bool
     * @throws JsonException
     */
    public function isSubmitted(
        bool $apply = true,
        ?array $server = null,
        ?array $query = null,
        ?array $body = null,
        ?array $files = null
    ): bool {
        $server ??= $_SERVER;
        $method = strtolower((string) ($server['REQUEST_METHOD'] ?? ''));
        $formMethod = strtolower((string) $this->getAttr('method'));

        if ($method === '' || ! in_array($formMethod, ['get', 'post'], true) || $method !== $formMethod) {
            return false;
        }

        $csrfData = $method === 'get' ? ($query ?? $_GET) : ($body ?? $_POST);
        if (
            $this->csrfToken !== null
            && ! hash_equals($this->csrfToken, (string) ($csrfData[$this->csrfField] ?? ''))
        ) {
            return false;
        }

        if ($apply) {
            $query ??= $_GET;
            $body ??= $_POST;
            $files ??= $_FILES;
            $this->setValues($method === 'get' ? $query : array_replace($body, $files));
        }
        return true;
    }

    /**
     * @throws TypeException
     * @throws RandomException
     * @throws Exception
     */
    public function csrf(string $token, string $field = '_token'): static
    {
        if ($token === '' || $field === '') {
            throw new \InvalidArgumentException('CSRF token and field name must not be empty.');
        }

        $this->csrfToken = $token;
        $this->csrfField = $field;
        $existing = $this->get($field);
        if ($existing instanceof \Qubus\Form\FormBuilder\Control) {
            $existing->setValue($token);
        } else {
            $control = $this->field('hidden', $field);
            assert($control instanceof \Qubus\Form\FormBuilder\Control);
            $control->setValue($token);
        }

        return $this;
    }
}
