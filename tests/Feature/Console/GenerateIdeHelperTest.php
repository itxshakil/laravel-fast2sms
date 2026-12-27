<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature\Console;

use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Tests\TestCase;

class GenerateIdeHelperTest extends TestCase
{
    private string $outputPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outputPath = sys_get_temp_dir() . '/' . uniqid('_ide_helper_fast2sms_', true) . '.php';
    }

    protected function tearDown(): void
    {
        if (file_exists($this->outputPath)) {
            unlink($this->outputPath);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_generates_ide_helper_file_at_default_path(): void
    {
        $defaultPath = base_path('_ide_helper_fast2sms.php');

        $this->artisan('fast2sms:ide-helper')
            ->assertExitCode(0);

        $this->assertFileExists($defaultPath);

        if (file_exists($defaultPath)) {
            unlink($defaultPath);
        }
    }

    #[Test]
    public function it_generates_ide_helper_file_at_custom_path(): void
    {
        $this->artisan('fast2sms:ide-helper', ['--path' => $this->outputPath])
            ->assertExitCode(0);

        $this->assertFileExists($this->outputPath);
    }

    #[Test]
    public function it_generates_file_with_fast2sms_facade_class(): void
    {
        $this->artisan('fast2sms:ide-helper', ['--path' => $this->outputPath])
            ->assertExitCode(0);

        $contents = file_get_contents($this->outputPath);

        $this->assertStringContainsString('class Fast2sms', $contents);
        $this->assertStringContainsString('namespace Shakil\Fast2sms\Facades', $contents);
    }

    #[Test]
    public function it_outputs_success_message_with_path(): void
    {
        $this->artisan('fast2sms:ide-helper', ['--path' => $this->outputPath])
            ->expectsOutputToContain($this->outputPath)
            ->assertExitCode(0);
    }

    #[Test]
    public function it_generates_file_containing_key_method_stubs(): void
    {
        $this->artisan('fast2sms:ide-helper', ['--path' => $this->outputPath])
            ->assertExitCode(0);

        $contents = file_get_contents($this->outputPath);

        $this->assertStringContainsString('public static function fake()', $contents);
        $this->assertStringContainsString('public static function send()', $contents);
        $this->assertStringContainsString('public static function checkBalance(', $contents);
        $this->assertStringContainsString('public static function viaWhatsApp(', $contents);
    }

    #[Test]
    public function it_lists_the_same_methods_as_the_facade_and_all_of_them_exist(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ide');
        $this->artisan('fast2sms:ide-helper', ['--path' => $path])->assertExitCode(0);
        $stub = (string) file_get_contents((string) $path);
        unlink((string) $path);

        preg_match_all('/public static function (\w+)\(/', $stub, $inStub);
        preg_match_all('/@method static .+? (\w+)\(/', (string) (new ReflectionClass(Fast2sms::class))->getDocComment(), $onFacade);

        $this->assertSame([], array_diff($onFacade[1], $inStub[1]), 'Missing from the IDE helper.');
        $this->assertSame([], array_diff($inStub[1], $onFacade[1]), 'Missing from the facade.');
        $this->assertSame([], array_filter($inStub[1], static fn (string $method): bool => ! method_exists(\Shakil\Fast2sms\Fast2sms::class, $method)));
    }
}
