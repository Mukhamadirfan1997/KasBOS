<?php

namespace App\Services\Arkas;

use RuntimeException;

/**
 * Stable identity of the currently configured ARKAS database.
 *
 * The identity is derived from the school master row (NPSN + nama), not from
 * file metadata, so normal ARKAS writes do not invalidate a session. Swapping
 * in another school's arkas.db changes the identity and therefore invalidates
 * the Sanctum token issued for the previous database.
 */
class ArkasDbIdentity
{
    public const ABILITY_PREFIX = 'arkas-db:';

    public function __construct(protected ArkasClient $client) {}

    /**
     * Read the school identity directly from the live ARKAS database.
     *
     * @return array{sekolah_id: string, npsn: string, nama: string}
     */
    public function current(): array
    {
        $this->client->connect();

        // Some school databases leave soft_delete NULL or 1 on their only row.
        // Prefer an active row, but still accept the first available school row.
        $sekolah = $this->client->selectOne(
            "SELECT sekolah_id, nama, npsn FROM mst_sekolah ORDER BY (soft_delete = 0) DESC LIMIT 1"
        ) ?? [];

        $npsn = trim((string) ($sekolah['npsn'] ?? ''));
        $nama = trim((string) ($sekolah['nama'] ?? ''));

        if ($npsn === '' || $nama === '') {
            throw new RuntimeException('Identitas sekolah pada database ARKAS tidak lengkap.');
        }

        return [
            'sekolah_id' => trim((string) ($sekolah['sekolah_id'] ?? '')),
            'npsn' => $npsn,
            'nama' => $nama,
        ];
    }

    /**
     * Build the Sanctum ability bound to one ARKAS database identity.
     *
     * @param array{sekolah_id?: string, npsn: string, nama: string}|null $identity
     */
    public function ability(?array $identity = null): string
    {
        $identity ??= $this->current();

        $canonical = preg_replace('/\s+/u', ' ', trim(
            strtolower((string) ($identity['sekolah_id'] ?? '')) . '|'
            . strtolower($identity['npsn']) . '|'
            . strtolower($identity['nama'])
        ));

        return self::ABILITY_PREFIX . hash('sha256', (string) $canonical);
    }
}
