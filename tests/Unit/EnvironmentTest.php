<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Environment;
use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testDevIsParsedAndLoadsDemoAccounts(): void
    {
        $environment = Environment::fromEnvironment(['APP_ENV' => 'dev']);

        $this->assertSame(Environment::Dev, $environment);
        $this->assertTrue($environment->loadsDemoAccounts());
    }

    public function testProdIsParsedAndSkipsDemoAccounts(): void
    {
        $environment = Environment::fromEnvironment(['APP_ENV' => 'prod']);

        $this->assertSame(Environment::Prod, $environment);
        $this->assertFalse($environment->loadsDemoAccounts());
    }

    public function testUnknownValueIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);

        Environment::fromEnvironment(['APP_ENV' => 'production']);
    }

    public function testMissingVariableIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);

        Environment::fromEnvironment([]);
    }
}
