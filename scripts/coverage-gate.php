<?php

declare(strict_types=1);

final class CoverageGate
{
    private const float THRESHOLD = 95.0;

    public static function run(string $cloverPath): int
    {
        if (false === is_file($cloverPath)) {
            fwrite(STDERR, sprintf('Clover file not found: %s%s', $cloverPath, PHP_EOL));

            return 1;
        }

        libxml_use_internal_errors(true);

        $document = new DOMDocument();

        if (false === $document->load($cloverPath)) {
            fwrite(STDERR, sprintf('Clover XML is not valid: %s%s', $cloverPath, PHP_EOL));

            return 1;
        }

        $result = (new DOMXPath($document))->query('/coverage/project/metrics');
        $metrics = false === $result ? null : $result->item(0);

        if (!$metrics instanceof DOMElement) {
            fwrite(STDERR, sprintf('Project-level metrics not found: %s%s', $cloverPath, PHP_EOL));

            return 1;
        }

        $total = (int) $metrics->getAttribute('statements');
        $covered = (int) $metrics->getAttribute('coveredstatements');

        if ($total <= 0 || $covered > $total) {
            fwrite(STDERR, sprintf('Corrupted clover metrics: statements=%d, coveredstatements=%d%s', $total, $covered, PHP_EOL));

            return 1;
        }

        $lines = $covered / $total * 100.0;

        if (self::THRESHOLD <= $lines) {
            printf('Lines %.2f%% PASS (threshold %.2f%%)%s', $lines, self::THRESHOLD, PHP_EOL);

            return 0;
        }

        printf('Lines %.2f%% FAIL (threshold %.2f%%)%s', $lines, self::THRESHOLD, PHP_EOL);

        return 1;
    }
}

$cloverPath = $argv[1] ?? 'coverage.xml';

exit(CoverageGate::run($cloverPath));
