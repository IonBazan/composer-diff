<?php

namespace IonBazan\ComposerDiff\Tests\Lock;

use IonBazan\ComposerDiff\Lock\PicoLockParser;
use IonBazan\ComposerDiff\Tests\TestCase;

class PicoLockParserTest extends TestCase
{
    const LOCK = <<<'LOCK'
# pico.lock: written by Pico. Do not edit.
# Another comment
format: 2
hash: cda2add6397422fb1a2eb5b9207f1575

packages:
  acme/library:
    version: 1.0.0
    ref: abc
    dist: https://example.com/library.zip
    source: https://example.com/library.git
    integrity: sha256-z4d36/0YYFUVutObwZDZJk4blfyahvQHb4ZTyOtkGmM=
    require: {"@acme/quoted": "^1.0, <1.5", acme/other: ^1.0 || ^2.0, ext-json: "*", php: ">=7.2"}
    conflict: {acme/old: <1.0}
    provide: {acme/contract: "1.0"}
    shasum: def
  acme/path:
    version: dev-main
    dist: path ../my path
    require: {}
    transport-options: {"symlink": false, "nested": ["a", "b"]}

dev:
  acme/tool:
    version: 2.0.0
    ref: ghi
    dist-ref: abc
    source-ref: def
    dist: "tar https://example.com/tool \"1\".tar"
    source: hg https://example.com/tool
    require:
      php: ^8.2
      "?quoted": "*"
    replace:
      acme/old-tool: self.version
LOCK;

    const EXPECTED = [
        'packages' => [
            [
                'name' => 'acme/library',
                'type' => 'unknown',
                'version' => '1.0.0',
                'source' => ['type' => 'git', 'url' => 'https://example.com/library.git', 'reference' => 'abc', 'shasum' => 'def'],
                'dist' => ['type' => 'zip', 'url' => 'https://example.com/library.zip', 'reference' => 'abc', 'shasum' => 'def'],
                'require' => ['@acme/quoted' => '^1.0, <1.5', 'acme/other' => '^1.0 || ^2.0', 'ext-json' => '*', 'php' => '>=7.2'],
                'conflict' => ['acme/old' => '<1.0'],
                'provide' => ['acme/contract' => '1.0'],
            ],
            [
                'name' => 'acme/path',
                'type' => 'unknown',
                'version' => 'dev-main',
                'dist' => ['type' => 'path', 'url' => '../my path', 'reference' => '', 'shasum' => ''],
                'require' => [],
            ],
        ],
        'packages-dev' => [
            [
                'name' => 'acme/tool',
                'type' => 'unknown',
                'version' => '2.0.0',
                'source' => ['type' => 'hg', 'url' => 'https://example.com/tool', 'reference' => 'def', 'shasum' => ''],
                'dist' => ['type' => 'tar', 'url' => 'https://example.com/tool "1".tar', 'reference' => 'abc', 'shasum' => ''],
                'require' => ['php' => '^8.2', '?quoted' => '*'],
                'replace' => ['acme/old-tool' => 'self.version'],
            ],
        ],
    ];

    public function testParse(): void
    {
        $parser = new PicoLockParser();
        $lock = str_replace("\r\n", "\n", self::LOCK); // Git may convert line endings on Windows

        $this->assertSame(self::EXPECTED, $parser->parse($lock));
        $this->assertSame(self::EXPECTED, $parser->parse(str_replace("\n", "\r\n", $lock)));
    }

    public function testParseWithoutPackages(): void
    {
        $this->assertSame(['packages' => [], 'packages-dev' => []], (new PicoLockParser())->parse("format: 2\nhash: abc\n"));
    }

    public function testSupports(): void
    {
        $parser = new PicoLockParser();

        $this->assertTrue($parser->supports(self::LOCK));
        $this->assertFalse($parser->supports('{}'));
        $this->assertFalse($parser->supports('{"description": "format: 2"}'));
    }

    public function testIsInSync(): void
    {
        $parser = new PicoLockParser();
        $picoLock = "format: 2\nhash: abc\ncomposer-lock: sha256-2RQXb9UL1/VlcAAGoxqpe3nTrRfO4gyOX/IGHVy3SBc=\n";

        $this->assertTrue($parser->isInSync($picoLock, "{\n}\n"));
        $this->assertTrue($parser->isInSync(str_replace("\n", "\r\n", $picoLock), "{\r\n}\r\n"));
        $this->assertFalse($parser->isInSync($picoLock, "{\n}"));
        $this->assertFalse($parser->isInSync("format: 2\nhash: abc\n", "{\n}\n"));
        $this->assertFalse($parser->isInSync(str_replace('composer-lock', 'composer-json', $picoLock), "{\n}\n"));
    }

    /**
     * @dataProvider invalidLockProvider
     */
    public function testInvalidLock(string $message, string $contents): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);
        (new PicoLockParser())->parse($contents);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public function invalidLockProvider(): iterable
    {
        return [
            'newer format' => ['Format "3" is not supported', "format: 3\nhash: abc\n"],
            'missing format' => ['Format "" is not supported', "hash: 2\n"],
            'merge conflict' => ['Unexpected content in line 2', "format: 2\n<<<<<<< HEAD\nhash: abc\n"],
            'unsupported indentation' => ['Unexpected content in line 2', "format: 2\n   hash: abc\n"],
            'nesting too deep' => ['Unexpected content in line 2', "format: 2\n        hash: abc\n"],
            'unterminated string' => ['Invalid string "1.0', "format: 2\npackages:\n  acme/package:\n    version: \"1.0\n"],
        ];
    }
}
