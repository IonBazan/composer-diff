<?php

namespace IonBazan\ComposerDiff\Tests\Command;

use Composer\Composer;
use Composer\Config;
use IonBazan\ComposerDiff\Command\CommandProvider;
use IonBazan\ComposerDiff\Command\DiffCommand;
use IonBazan\ComposerDiff\PackageDiff;
use IonBazan\ComposerDiff\Tests\TestCase;

class CommandProviderTest extends TestCase
{
    public function testProvider(): void
    {
        $this->assertProvidesCommand(new PackageDiff());
    }

    /**
     * @runInSeparateProcess To define the class available only when running with Pico
     */
    public function testProviderPrefersPicoLockWhenRunningWithPico(): void
    {
        class_alias(self::class, CommandProvider::PICO_RUNTIME_CLASS);

        $this->assertProvidesCommand(new PackageDiff(true));
    }

    private function assertProvidesCommand(PackageDiff $packageDiff): void
    {
        $composer = $this->getMockBuilder(Composer::class)->getMock();
        $config = $this->getMockBuilder(Config::class)->disableOriginalConstructor()->getMock();
        $config->expects($this->once())
            ->method('get')
            ->with('gitlab-domains')
            ->willReturn([]);
        $composer->expects($this->once())->method('getConfig')->willReturn($config);
        $provider = new CommandProvider(['composer' => $composer]);
        $this->assertEquals([new DiffCommand($packageDiff, [], $composer)], $provider->getCommands());
    }
}
