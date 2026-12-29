<?php

namespace IonBazan\ComposerDiff\Lock;

/**
 * Converts pico.lock to the structure of composer.lock. Pico only writes a small subset of YAML, so no YAML parser is needed.
 *
 * @see https://picophp.dev/files
 */
class PicoLockParser
{
    const FORMAT = '2';
    const UNKNOWN_TYPE = 'unknown';
    const SECTIONS = ['packages' => 'packages', 'dev' => 'packages-dev'];
    const LINK_FIELDS = ['require', 'conflict', 'provide', 'replace'];
    const ORIGIN_TYPES = ['source' => 'git', 'dist' => 'zip'];

    const QUOTED = '"(?:[^"\\\\]|\\\\.)*"';
    const LINE_PATTERN = '{^((?:  ){0,3})('.self::QUOTED.'|[^"\s].*?):(?: (.+))?$}';
    const LINK_PATTERN = '/('.self::QUOTED.'|[^",{}\s][^,{}]*?): ('.self::QUOTED.'|[^,{}]+)/';

    public function supports(string $contents): bool
    {
        return 1 === preg_match('{^format: }m', $contents);
    }

    /**
     * Pico stores a digest of composer.lock it has written or imported together with pico.lock.
     */
    public function isInSync(string $picoLock, string $composerLock): bool
    {
        $digest = base64_encode(hash('sha256', str_replace("\r\n", "\n", $composerLock), true));

        return false !== strpos($picoLock, "\ncomposer-lock: sha256-".$digest);
    }

    /**
     * @return array<string, array<array<string, mixed>>>
     */
    public function parse(string $contents): array
    {
        $section = $name = $field = $format = '';
        $packages = $links = [];

        foreach (explode("\n", str_replace("\r\n", "\n", $contents)) as $index => $line) {
            if ('' === $line || '#' === $line[0]) {
                continue;
            }

            if (!preg_match(self::LINE_PATTERN, $line, $matches)) {
                throw new \RuntimeException(sprintf('Unexpected content in line %d', $index + 1));
            }

            $key = $this->unquote($matches[2]);
            $value = $matches[3] ?? '';

            switch (strlen($matches[1])) {
                case 0:
                    $section = $key;
                    $format = 'format' === $key ? $value : $format;
                    break;
                case 2:
                    $name = $key;
                    break;
                case 4:
                    $field = $key;

                    if (in_array($field, self::LINK_FIELDS, true)) {
                        $links[$section][$name][$field] = $this->parseLinks($value);
                    } else {
                        $packages[$section][$name][$field] = $this->unquote($value);
                    }

                    break;
                default:
                    $links[$section][$name][$field][$key] = $this->unquote($value);
            }
        }

        if (self::FORMAT !== $format) {
            throw new \RuntimeException(sprintf('Format "%s" is not supported', $format));
        }

        $lock = [];

        foreach (self::SECTIONS as $section => $lockKey) {
            $lock[$lockKey] = [];

            foreach ($packages[$section] ?? [] as $name => $fields) {
                $lock[$lockKey][] = $this->getPackage($name, $fields) + ($links[$section][$name] ?? []);
            }
        }

        return $lock;
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<string, mixed>
     */
    private function getPackage(string $name, array $fields): array
    {
        // pico.lock does not store package types and Composer would assume it is a library
        $package = ['name' => $name, 'type' => self::UNKNOWN_TYPE, 'version' => $fields['version'] ?? null];

        foreach (self::ORIGIN_TYPES as $origin => $defaultType) {
            if (!isset($fields[$origin])) {
                continue;
            }

            // Only the URL is stored for the default type, "type url" otherwise
            $parts = explode(' ', $fields[$origin], 2);
            $package[$origin] = [
                'type' => isset($parts[1]) ? $parts[0] : $defaultType,
                'url' => $parts[1] ?? $parts[0],
                'reference' => $fields[$origin.'-ref'] ?? $fields['ref'] ?? '',
                'shasum' => $fields['shasum'] ?? '',
            ];
        }

        return $package;
    }

    /**
     * @return array<string, string>
     */
    private function parseLinks(string $value): array
    {
        $links = [];
        preg_match_all(self::LINK_PATTERN, $value, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $links[$this->unquote($match[1])] = $this->unquote($match[2]);
        }

        return $links;
    }

    private function unquote(string $value): string
    {
        if (0 !== strpos($value, '"')) {
            return $value;
        }

        $string = \json_decode($value);

        if (!is_string($string)) {
            throw new \RuntimeException(sprintf('Invalid string %s', $value));
        }

        return $string;
    }
}
