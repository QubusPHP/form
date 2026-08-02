<?php

declare(strict_types=1);

namespace Qubus\Form\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qubus\Exception\Data\TypeException;
use Qubus\Form\FormBuilder;
use Qubus\Form\FormBuilder\Decorator\Bootstrap;

final class BootstrapTest extends TestCase
{
    public static function versions(): iterable
    {
        yield 'Bootstrap 4' => [4, 'form-group', 'form-control'];
        yield 'Bootstrap 5' => [5, 'mb-3', 'form-select'];
    }

    #[DataProvider('versions')]
    public function testVersionSpecificMarkup(int $version, string $containerClass, string $selectClass): void
    {
        $form = FormBuilder::create(['id' => 'profile'])->addDecorator(new Bootstrap($version));
        $form->field('select', 'role', ['items' => ['member' => 'Member']]);
        $html = $form->toHtml();

        self::assertStringContainsString($containerClass, $html);
        self::assertStringContainsString($selectClass, $html);
    }

    public function testBootstrapCanBeAddedByRegisteredName(): void
    {
        $form = FormBuilder::create(['id' => 'contact'])->addDecorator('bootstrap', 5);
        $form->field('email', 'email');
        self::assertStringContainsString('form-control', $form->toHtml());
    }

    public function testNamedDecoratorAppliesToExistingChildren(): void
    {
        $form = FormBuilder::create(['id' => 'contact']);
        $form->field('email', 'email');
        $form->addDecorator('bootstrap', 5);

        self::assertStringContainsString('form-control', $form->toHtml());
    }

    public function testUnsupportedBootstrapVersionIsRejected(): void
    {
        $this->expectException(TypeException::class);
        new Bootstrap(3);
    }

    public function testRequiredSuffixIsRenderedWithBootstrap(): void
    {
        $form = FormBuilder::create(['id' => 'contact'])->addDecorator(new Bootstrap(5));
        $form->field('email', 'email', ['required' => true]);

        self::assertStringContainsString('Email *</label>', $form->toHtml());
    }
}
