<?php

namespace IonBazan\ComposerDiff\Command;

use Composer\Composer;
use Composer\Plugin\Capability\CommandProvider as BaseCommandProvider;
use IonBazan\ComposerDiff\PackageDiff;

class CommandProvider implements BaseCommandProvider
{
    const PICO_RUNTIME_CLASS = 'Pico\Bridge\ComposerHost';

    /**
     * @var Composer
     */
    private $composer;

    /**
     * @param array{composer:Composer} $args
     */
    public function __construct(array $args)
    {
        $this->composer = $args['composer'];
    }

    /**
     * {@inheritdoc}
     */
    public function getCommands()
    {
        return [new DiffCommand(new PackageDiff(class_exists(self::PICO_RUNTIME_CLASS)), $this->composer->getConfig()->get('gitlab-domains'), $this->composer)];
    }
}
