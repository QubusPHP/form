<?php

declare(strict_types=1);

namespace Qubus\Form\Tests;

use PHPUnit\Framework\TestCase;
use Qubus\Exception\Data\TypeException;
use Qubus\Form\FormBuilder\Attr;
use Qubus\Form\FormBuilder\Input;
use Qubus\Form\FormBuilder\Select;

final class ValidationSecurityTest extends TestCase
{
    public function testAttributeValuesAreEscapedWithQuotes(): void
    {
        $attr = new Attr(['title' => '" onmouseover="alert(1)']);
        self::assertSame('title="&quot; onmouseover=&quot;alert(1)"', $attr->render());
    }

    public function testNumericAttributeValuesAreRendered(): void
    {
        self::assertSame('maxlength="160"', new Attr(['maxlength' => 160])->render());
    }

    public function testInvalidAttributeNamesAreRejected(): void
    {
        $this->expectException(TypeException::class);
        new Attr(['x onclick' => 'bad'])->render();
    }

    public function testMinimumAndMaximumLengthValidation(): void
    {
        $input = new Input(['name' => 'code', 'minlength' => 3, 'maxlength' => 5]);
        self::assertFalse($input->setValue('ab')->isValid());
        self::assertTrue($input->setValue('abcd')->isValid());
        self::assertFalse($input->setValue('abcdef')->isValid());
    }

    public function testEmailUsesStandardsBasedValidation(): void
    {
        $input = new Input(['name' => 'email', 'type' => 'email']);
        self::assertTrue($input->setValue('person+tag@example.com')->isValid());
        self::assertFalse($input->setValue('not-an-email')->isValid());
    }

    public function testNumberAcceptsDecimalsAndNegativesButNotJunk(): void
    {
        $input = new Input(['name' => 'amount', 'type' => 'number']);
        self::assertTrue($input->setValue('-12.50')->isValid());
        self::assertFalse($input->setValue('12px')->isValid());
    }

    public function testDateValidationRejectsOverflowDates(): void
    {
        $input = new Input(['name' => 'date', 'type' => 'date']);
        self::assertTrue($input->setValue('2026-08-01')->isValid());
        self::assertFalse($input->setValue('2026-02-31')->isValid());
    }

    public function testSelectRejectsValuesOutsideConfiguredChoices(): void
    {
        $select = new Select(['name' => 'role', 'items' => ['user' => 'User', 'admin' => 'Admin']]);
        self::assertTrue($select->setValue('user')->isValid());
        self::assertFalse($select->setValue('root')->isValid());
    }

    public function testClassArraysCanBeRemoved(): void
    {
        $attr = new Attr(['class' => 'one two three']);
        $attr->removeClass(['one', 'three']);
        self::assertSame('two', $attr->get('class'));
    }
}
