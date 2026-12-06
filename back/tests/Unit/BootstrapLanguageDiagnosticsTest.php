<?php

declare(strict_types=1);

namespace SymSvel\Module\Languages\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SymSvel\Module\Languages\Command\BootstrapLanguageCommand;

final class BootstrapLanguageDiagnosticsTest extends TestCase
{
    public function testNativeBootstrapDiagnosticsAreEnglish(): void
    {
        $path = (new \ReflectionClass(BootstrapLanguageCommand::class))->getFileName();
        self::assertIsString($path);
        $source = file_get_contents($path);
        self::assertIsString($source);
        self::assertStringContainsString('<error>Invalid or already initialized primary language.</error>', $source);
        self::assertStringContainsString('Primary language configured.', $source);
    }
}
