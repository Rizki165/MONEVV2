<?php

namespace App\Support;

/**
 * Penulis arsip ZIP sederhana (deflate) untuk membuat file .docx.
 * Dipakai sebagai ganti ZipArchive karena ekstensi zip PHP tidak selalu aktif di server.
 */
class ZipFile
{
    /** @var array<string, string> */
    private array $files = [];

    public function add(string $name, string $contents): static
    {
        $this->files[$name] = $contents;

        return $this;
    }

    public function contents(): string
    {
        [$time, $date] = $this->dosTimestamp();
        $body = '';
        $directory = '';

        foreach ($this->files as $name => $contents) {
            $compressed = gzdeflate($contents, 6);
            $sizes = [crc32($contents), strlen($compressed), strlen($contents), strlen($name)];
            $offset = strlen($body);

            // Header per file: versi 2.0, flag nama UTF-8, metode 8 (deflate)
            $body .= pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, 8, $time, $date, ...$sizes, ...[0]).$name.$compressed;
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0x0800, 8, $time, $date, ...$sizes, ...[0, 0, 0, 0, 0, $offset]).$name;
        }

        $count = count($this->files);

        return $body.$directory.pack('VvvvvVVv', 0x06054B50, 0, 0, $count, $count, strlen($directory), strlen($body), 0);
    }

    /**
     * @return array{int, int}
     */
    private function dosTimestamp(): array
    {
        $now = now();

        return [
            ($now->hour << 11) | ($now->minute << 5) | intdiv($now->second, 2),
            (($now->year - 1980) << 9) | ($now->month << 5) | $now->day,
        ];
    }
}
