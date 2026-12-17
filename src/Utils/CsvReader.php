<?php

namespace App\Utils;

class CsvReader
{
    /**
     * Reads a file row by row: some are too large to be held in memory.
     *
     * @return \Generator<int, array<string, string>>
     */
    public function read(string $filePath): \Generator
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new \RuntimeException(sprintf('Cannot open "%s"', $filePath));
        }

        try {
            $header = null;
            while (($line = fgets($handle)) !== false) {
                // FDJ publishes both UTF-8 and Windows-1252 files.
                if (!mb_check_encoding($line, 'UTF-8')) {
                    $line = mb_convert_encoding($line, 'UTF-8', 'Windows-1252');
                }
                $data = array_map('trim', explode(';', $line));

                if ($header === null) {
                    $data[0] = preg_replace('/^\x{FEFF}/u', '', $data[0]);
                    $header = array_filter($data, static fn (string $name) => $name !== '');
                    continue;
                }
                if (implode('', $data) === '') {
                    continue;
                }

                $row = [];
                foreach ($header as $index => $name) {
                    $row[$name] = $data[$index] ?? '';
                }

                yield $row;
            }
        } finally {
            fclose($handle);
        }
    }
}
