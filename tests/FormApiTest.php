<?php

declare(strict_types=1);

namespace Qubus\Form\Tests;

use PHPUnit\Framework\TestCase;
use Qubus\Form\Form;
use Qubus\Form\FormBuilder;
use Qubus\Form\FormBuilder\Input;
use Qubus\Form\FormBuilder\Textarea;

final class FormApiTest extends TestCase
{
    public function testFluentFactoryBuildsAndReturnsToParent(): void
    {
        $form = FormBuilder::create(['id' => 'account']);
        $field = $form->field('email', 'user[email]')
            ->classes('wide')
            ->attributes(['autocomplete' => 'email'])
            ->option('required', true);

        self::assertInstanceOf(Input::class, $field);
        self::assertSame($form, $field->end());
        self::assertStringContainsString('name="user[email]"', $form->toHtml());
        self::assertStringContainsString('class="wide"', $form->toHtml());
    }

    public function testNestedSubmittedValuesAreApplied(): void
    {
        $form = new Form(['id' => 'profile']);
        $field = $form->field('text', 'user[address][city]');

        self::assertTrue($form->isSubmitted(true, ['REQUEST_METHOD' => 'POST'], [], [
            'user' => ['address' => ['city' => 'Seattle']],
        ], []));
        self::assertSame('Seattle', $field->getValue());
    }

    public function testTextareaUsesAndEscapesItsValue(): void
    {
        $textarea = new Textarea(['name' => 'bio']);
        $textarea->setValue('<script>alert("x")</script>');

        self::assertStringContainsString(
            '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;',
            $textarea->renderElement()
        );
        self::assertStringNotContainsString('value=', $textarea->renderElement());
    }

    public function testPasswordDoesNotRepopulateByDefault(): void
    {
        $password = new Input(['type' => 'password', 'name' => 'password']);
        $password->setValue('top-secret');

        self::assertStringNotContainsString('top-secret', $password->renderElement());
        self::assertStringNotContainsString('value=', $password->renderElement());
    }

    public function testCheckboxRendersItsDescriptionInsideLabel(): void
    {
        $form = FormBuilder::create(['id' => 'terms']);
        $form->field('boolean', 'terms', ['description' => 'I accept the terms']);

        self::assertStringContainsString('I accept the terms</label>', $form->toHtml());
    }

    public function testRequiredFieldDisplaysDefaultSuffixOnlyInLabel(): void
    {
        $form = FormBuilder::create(['id' => 'account']);
        $form->field('email', 'email', [
            'description' => 'Email address',
            'required' => true,
            'label' => false,
        ]);

        $html = $form->toHtml();
        self::assertStringNotContainsString('Email address *', $html);

        $form->get('email')?->option('label', true);
        $html = $form->toHtml();
        self::assertStringContainsString('Email address *</label>', $html);
        self::assertStringNotContainsString('placeholder="Email address *"', $html);
    }

    public function testRequiredSuffixCanBeCustomized(): void
    {
        $form = FormBuilder::create(['id' => 'account']);
        $form->field('text', 'name', [
            'required' => true,
            'required-suffix' => ' (required)',
        ]);

        self::assertStringContainsString('Name (required)</label>', $form->toHtml());
    }

    public function testRequiredCheckboxDisplaysSuffixInsideLabel(): void
    {
        $form = FormBuilder::create(['id' => 'terms']);
        $form->field('boolean', 'terms', [
            'description' => 'I accept the terms',
            'required' => true,
        ]);

        self::assertStringContainsString('I accept the terms *</label>', $form->toHtml());
    }

    public function testCsrfProtectsSubmissionAndRendersHiddenField(): void
    {
        $form = FormBuilder::create(['id' => 'secure'])->csrf('known-token');

        self::assertStringContainsString('value="known-token"', $form->toHtml());
        self::assertFalse($form->isSubmitted(false, ['REQUEST_METHOD' => 'POST'], [], ['_token' => 'wrong'], []));
        self::assertTrue($form->isSubmitted(false, ['REQUEST_METHOD' => 'POST'], [], ['_token' => 'known-token'], []));
    }
}
