<?php

namespace App\Services\Security;

use RuntimeException;

/**
 * Reads the ARKAS database passphrase from the locally installed ARKAS Desktop.
 *
 * ARKAS embeds the shared database passphrase as a Delphi UnicodeString inside
 * printarkas.exe (FF FF FF FF + length + UTF-16LE chars + NUL). By resolving it
 * at runtime from the user's own ARKAS installation, so the secret never needs to be shipped.
 * display, or ask anyone to type the passphrase.
 */
class ArkasInstalledSecret
{
    private const MARKER = "\xFF\xFF\xFF\xFF";

    private const LABELS = ['Password', 'Passphrase', 'Kata Sandi', 'Password DB'];

    /**
     * @return array<int, string>
     */
    public function candidates(): array
    {
        $blobs = [];
        foreach ($this->executablePaths() as $path) {
            $bytes = @file_get_contents($path);
            if ($bytes !== false) {
                $blobs[] = $bytes;
            }
        }

        $labelled = [];
        foreach ($blobs as $bytes) {
            foreach ($this->labelledCandidates($bytes) as $candidate) {
                $labelled[$candidate] = true;
            }
        }

        $strong = [];
        $weak = [];
        $labels = array_map('strtolower', self::LABELS);

        foreach ($labelled as $candidate => $_) {
            if (strlen($candidate) >= 10 && ! in_array(strtolower($candidate), $labels, true)) {
                $strong[$candidate] = true;
            } else {
                $weak[$candidate] = true;
            }
        }

        // The first labelled, real-looking value is the ARKAS password.
        // Keeping it to one candidate avoids expensive wrong-key DB opens.
        if ($strong !== []) {
            return [array_key_first($strong)];
        }

        if ($weak !== []) {
            return [array_key_first($weak)];
        }

        $generic = [];
        foreach ($blobs as $bytes) {
            foreach ($this->scanCandidates($bytes) as $candidate) {
                $generic[$candidate] = true;
            }
        }

        return array_keys($generic);
    }

    /**
     * @return array<int, string>
     */
    private function executablePaths(): array
    {
        $paths = [];

        $override = (string) config('arkas.print_exe');
        if ($override !== '') {
            $paths[] = $override;
        }

        $dll = (string) config('arkas.dll');
        if ($dll !== '') {
            $dir = dirname($dll);
            $paths[] = $dir . DIRECTORY_SEPARATOR . 'printarkas.exe';

            $parent = dirname($dir);
            $paths[] = $parent . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'printarkas.exe';
            $paths[] = $parent . DIRECTORY_SEPARATOR . 'app-x64' . DIRECTORY_SEPARATOR . 'printarkas.exe';
        }

        foreach (['C:\\Program Files\\Arkas', 'C:\\Program Files (x86)\\Arkas'] as $root) {
            $base = $root . '\\resources\\app\\.webpack\\main\\print';
            $paths[] = $base . '\\app-x64\\printarkas.exe';
            $paths[] = $base . '\\app\\printarkas.exe';
        }

        return array_values(array_unique(array_filter($paths, 'is_file')));
    }

    /**
     * @return array<int, string>
     */
    private function labelledCandidates(string $bytes): array
    {
        $out = [];

        foreach (self::LABELS as $label) {
            $needle = mb_convert_encoding($label, 'UTF-16LE', 'UTF-8');
            $offset = 0;

            while (($position = strpos($bytes, $needle, $offset)) !== false) {
                $after = $position + strlen($needle);
                $window = substr($bytes, $after, 64);

                $marker = strpos($window, self::MARKER);
                if ($marker !== false) {
                    $candidate = $this->decodeAt($bytes, $after + $marker);
                    if ($candidate !== null) {
                        $out[] = $candidate;
                    }
                }

                $offset = $after;
            }
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    private function scanCandidates(string $bytes): array
    {
        $out = [];
        $offset = 0;

        while (($position = strpos($bytes, self::MARKER, $offset)) !== false) {
            $candidate = $this->decodeAt($bytes, $position);
            if ($candidate !== null) {
                $out[] = $candidate;
            }
            $offset = $position + strlen(self::MARKER);
        }

        return array_slice($out, 0, 80);
    }

    private function decodeAt(string $bytes, int $position): ?string
    {
        if ($position + 12 > strlen($bytes)) {
            return null;
        }

        $unpacked = unpack('V', substr($bytes, $position + 4, 4));
        $length = $unpacked[1] ?? 0;

        if ($length < 6 || $length > 64) {
            return null;
        }

        $raw = substr($bytes, $position + 8, $length * 2);
        if (strlen($raw) !== $length * 2) {
            return null;
        }

        if (substr($bytes, $position + 8 + $length * 2, 2) !== "\x00\x00") {
            return null;
        }

        $candidate = mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
        if (! preg_match('/^[\x21-\x7E]+$/', $candidate)) {
            return null;
        }

        // Skip obvious padding/repetition artefacts from the binary scan.
        if (preg_match('/(.)\1{5,}/', $candidate)) {
            return null;
        }

        return $candidate;
    }
}
