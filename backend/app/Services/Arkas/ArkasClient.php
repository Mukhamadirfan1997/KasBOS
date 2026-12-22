<?php

namespace App\Services\Arkas;

use App\Services\Security\SecretStore;
use FFI;
use RuntimeException;
use InvalidArgumentException;

/**
 * ArkasClient
 *
 * Dedicated Read-Only client for ARKAS SQLite database encrypted with SQLCipher / SQLite3MC.
 * Communicates directly with the native 64-bit sqlite3.dll via PHP FFI.
 *
 * Strict Architectural Guarantees:
 * - NO write operations permitted (Enforced via SQLITE_OPEN_READONLY = 0x00000001).
 * - Reads directly from the original database file without copying or mirroring.
 * - Passphrase never logged, echoed, or exported.
 *
 * @method int SetDllDirectoryA(string $lpPathName)
 * @method string sqlite3mc_version()
 * @method string sqlite3_libversion()
 * @method int sqlite3_open_v2(string $filename, mixed &$ppDb, int $flags, ?string $zVfs)
 * @method int sqlite3_close_v2(mixed $pDb)
 * @method int sqlite3_key(mixed $pDb, string $pKey, int $nKey)
 * @method int sqlite3_key_v2(mixed $pDb, string $zDbName, string $pKey, int $nKey)
 * @method int sqlite3_exec(mixed $pDb, string $sql, mixed $callback, mixed $arg, mixed &$errmsg)
 * @method int sqlite3_prepare_v2(mixed $pDb, string $zSql, int $nByte, mixed &$ppStmt, mixed &$pzTail)
 * @method int sqlite3_step(mixed $pStmt)
 * @method int sqlite3_finalize(mixed $pStmt)
 * @method int sqlite3_column_count(mixed $pStmt)
 * @method string sqlite3_column_name(mixed $pStmt, int $N)
 * @method int sqlite3_column_type(mixed $pStmt, int $iCol)
 * @method int sqlite3_column_int(mixed $pStmt, int $iCol)
 * @method int sqlite3_column_int64(mixed $pStmt, int $iCol)
 * @method float sqlite3_column_double(mixed $pStmt, int $iCol)
 * @method string sqlite3_column_text(mixed $pStmt, int $iCol)
 * @method string sqlite3_errmsg(mixed $pDb)
 * @method int sqlite3_errcode(mixed $pDb)
 */
class ArkasClient
{
    private const SQLITE_OPEN_READONLY = 0x00000001;
    private const SQLITE_OK            = 0;
    private const SQLITE_READONLY      = 8;
    private const SQLITE_NOTADB        = 26;
    private const SQLITE_ROW           = 100;
    private const SQLITE_DONE          = 101;

    private const SQLITE_INTEGER = 1;
    private const SQLITE_FLOAT   = 2;
    private const SQLITE_TEXT    = 3;
    private const SQLITE_BLOB    = 4;
    private const SQLITE_NULL    = 5;

    /** @var object|FFI|null */
    private mixed $ffi = null;
    private mixed $db = null;
    private bool $connected = false;

    private string $dbPath;
    private string $password;
    private string $dllPath;

    /** @var array<int, string> */
    private array $passwordCandidates = [];

    private string $authError = 'Autentikasi SQLCipher gagal: passphrase salah atau file bukan database terenkripsi yang sesuai.';

    /** @var array<string, string> */
    private static array $verifiedKeys = [];

    public function __construct(?string $dbPath = null, ?string $password = null, ?string $dllPath = null)
    {
        $this->dbPath   = $dbPath   ?? (string) config('arkas.path');
        $this->dllPath  = $dllPath  ?? (string) config('arkas.dll');

        if ($password !== null) {
            $this->passwordCandidates = [$password];
        } else {
            try {
                /** @var SecretStore $secrets */
                $secrets = app(SecretStore::class);
                $primary = $secrets->getArkasPassword();
                $this->passwordCandidates = $primary !== ''
                    ? [$primary]
                    : $secrets->getArkasPasswordCandidates();
            } catch (\Throwable) {
                $legacy = (string) config('arkas.password');
                $this->passwordCandidates = $legacy !== '' ? [$legacy] : [];
            }
        }

        $this->password = $this->passwordCandidates[0] ?? '';

        if ($password === null) {
            $cacheKey = $this->cacheKey();
            if (isset(self::$verifiedKeys[$cacheKey])) {
                $this->passwordCandidates = [self::$verifiedKeys[$cacheKey]];
                $this->password = $this->passwordCandidates[0];
            }
        }
    }

    private function cacheKey(): string
    {
        return hash('sha256', $this->dbPath . '|' . $this->dllPath . '|' . ($this->passwordCandidates[0] ?? ''));
    }

    /**
     * Initialize FFI bindings for SQLite3 Multiple Ciphers C API.
     */
    private function initFfi(): void
    {
        if ($this->ffi !== null) {
            return;
        }

        if (!extension_loaded('ffi')) {
            throw new RuntimeException('PHP FFI extension is not loaded. Enable "extension=ffi" and "ffi.enable=true" in php.ini.');
        }

        if (!file_exists($this->dllPath)) {
            throw new RuntimeException("SQLite3 DLL not found at: {$this->dllPath}");
        }

        $dllDir = dirname($this->dllPath);

        // Ensure Windows DLL loader finds dependent libraries (libcrypto, libssl)
        $currentPath = getenv('PATH') ?: '';
        if (!str_contains($currentPath, $dllDir)) {
            putenv('PATH=' . $dllDir . ';' . $currentPath);
        }

        try {
            // Also call SetDllDirectoryA via kernel32 if on Windows
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                /** @var object $kernel32 */
                $kernel32 = FFI::cdef('int SetDllDirectoryA(const char* lpPathName);', 'kernel32.dll');
                $kernel32->SetDllDirectoryA($dllDir);
            }
        } catch (\Throwable) {
            // Fallback to putenv PATH
        }

        $cdef = <<<'CDEF'
                const char *sqlite3mc_version(void);
                const char *sqlite3_libversion(void);
                int sqlite3_open_v2(const char *filename, void **ppDb, int flags, const char *zVfs);
                int sqlite3_close_v2(void *pDb);
                int sqlite3_key(void *pDb, const void *pKey, int nKey);
                int sqlite3_key_v2(void *pDb, const char *zDbName, const void *pKey, int nKey);
                int sqlite3_exec(void *pDb, const char *sql, int (*callback)(void*,int,char**,char**), void *arg, char **errmsg);
                int sqlite3_prepare_v2(void *pDb, const char *zSql, int nByte, void **ppStmt, const char **pzTail);
                int sqlite3_step(void *pStmt);
                int sqlite3_finalize(void *pStmt);
                int sqlite3_column_count(void *pStmt);
                const char *sqlite3_column_name(void *pStmt, int N);
                int sqlite3_column_type(void *pStmt, int iCol);
                int sqlite3_column_int(void *pStmt, int iCol);
                int64_t sqlite3_column_int64(void *pStmt, int iCol);
                double sqlite3_column_double(void *pStmt, int iCol);
                const char *sqlite3_column_text(void *pStmt, int iCol);
                const char *sqlite3_errmsg(void *pDb);
                int sqlite3_errcode(void *pDb);
CDEF;

            $this->ffi = FFI::cdef($cdef, $this->dllPath);
    }

    /**
     * Connect to the ARKAS encrypted database in strictly READ-ONLY mode.
     */
    public function connect(?string $overridePassword = null): self
    {
        if ($this->connected) {
            return $this;
        }

        $this->initFfi();

        if (!file_exists($this->dbPath)) {
            throw new RuntimeException("ARKAS database file does not exist at: {$this->dbPath}");
        }

        $keys = $overridePassword !== null ? [$overridePassword] : $this->passwordCandidates;
        $keys = array_values(array_unique(array_filter(
            $keys,
            static fn (mixed $key): bool => is_string($key) && $key !== ''
        )));

        if ($keys === []) {
            throw new InvalidArgumentException('ARKAS database passphrase is empty. Pastikan ARKAS Desktop terpasang, atau simpan passphrase manual.');
        }

        $cacheKey = $overridePassword === null ? $this->cacheKey() : '';

        foreach ($keys as $key) {
            if ($this->tryConnectWithKey($key)) {
                if ($cacheKey !== '') {
                    self::$verifiedKeys[$cacheKey] = $key;
                }

                return $this;
            }
        }

        throw new RuntimeException($this->authError);
    }

    private function tryConnectWithKey(string $key): bool
    {
        $this->db = $this->ffi->new('void*');

        // Open strictly with SQLITE_OPEN_READONLY (0x00000001)
        $rc = $this->ffi->sqlite3_open_v2(
            $this->dbPath,
            FFI::addr($this->db),
            self::SQLITE_OPEN_READONLY,
            null
        );

        if ($rc !== self::SQLITE_OK) {
            $msg = $this->ffi->sqlite3_errmsg($this->db);
            $this->close();
            $this->authError = "Failed to open ARKAS database (code {$rc}): {$msg}";

            return false;
        }

        // Exact configuration required by ARKAS Desktop.
        $this->ffi->sqlite3_exec($this->db, "PRAGMA cipher = 'sqlcipher';", null, null, null);
        $this->ffi->sqlite3_exec($this->db, "PRAGMA legacy = 4;", null, null, null);

        $escapedKey = str_replace("'", "''", $key);
        $this->ffi->sqlite3_exec($this->db, "PRAGMA key = '{$escapedKey}';", null, null, null);
        $this->ffi->sqlite3_key($this->db, $key, strlen($key));

        $testStmt = $this->ffi->new('void*');
        $rcPrep = $this->ffi->sqlite3_prepare_v2(
            $this->db,
            'SELECT count(*) FROM sqlite_master;',
            -1,
            FFI::addr($testStmt),
            null
        );

        if ($rcPrep !== self::SQLITE_OK) {
            $errCode = $this->ffi->sqlite3_errcode($this->db);
            $errMsg  = $this->ffi->sqlite3_errmsg($this->db);
            $this->close();

            if ($errCode === self::SQLITE_NOTADB) {
                $this->authError = 'Autentikasi SQLCipher gagal: passphrase salah atau file bukan database terenkripsi yang sesuai.';
            } else {
                $this->authError = "Gagal menginisialisasi pembacaan schema ARKAS (code {$errCode}): {$errMsg}";
            }

            return false;
        }

        $this->ffi->sqlite3_finalize($testStmt);
        $this->connected = true;

        return true;
    }

    /**
     * Check if currently connected.
     */
    public function isConnected(): bool
    {
        return $this->connected;
    }

    /**
     * Get underlying engine versions (SQLite and SQLite3MC).
     */
    public function getEngineVersions(): array
    {
        $this->initFfi();

        return [
            'sqlite_version' => $this->ffi->sqlite3_libversion(),
            'sqlite3mc_version' => $this->ffi->sqlite3mc_version(),
        ];
    }

    /**
     * Execute a SELECT query and return all rows as associative arrays.
     */
    public function select(string $sql): array
    {
        if (!$this->connected) {
            $this->connect();
        }

        // Additional safety check: only SELECT or PRAGMA statements are permitted
        $trimmed = ltrim($sql);
        if (!preg_match('/^(SELECT|PRAGMA|EXPLAIN)\b/i', $trimmed)) {
            throw new RuntimeException('Operasi ditolak: ArkasClient hanya mengizinkan query SELECT, PRAGMA, atau EXPLAIN.');
        }

        $stmt = $this->ffi->new('void*');
        $rc = $this->ffi->sqlite3_prepare_v2($this->db, $sql, -1, FFI::addr($stmt), null);

        if ($rc !== self::SQLITE_OK) {
            $msg = $this->ffi->sqlite3_errmsg($this->db);
            throw new RuntimeException("Query preparation failed (code {$rc}): {$msg}");
        }

        $rows = [];
        try {
            $colCount = $this->ffi->sqlite3_column_count($stmt);
            $colNames = [];
            for ($i = 0; $i < $colCount; $i++) {
                $colNames[$i] = $this->ffi->sqlite3_column_name($stmt, $i);
            }

            while ($this->ffi->sqlite3_step($stmt) === self::SQLITE_ROW) {
                $row = [];
                for ($i = 0; $i < $colCount; $i++) {
                    $type = $this->ffi->sqlite3_column_type($stmt, $i);
                    $val = match ($type) {
                        self::SQLITE_INTEGER => $this->ffi->sqlite3_column_int64($stmt, $i),
                        self::SQLITE_FLOAT   => $this->ffi->sqlite3_column_double($stmt, $i),
                        self::SQLITE_TEXT    => $this->ffi->sqlite3_column_text($stmt, $i),
                        self::SQLITE_NULL    => null,
                        default              => $this->ffi->sqlite3_column_text($stmt, $i),
                    };
                    $row[$colNames[$i]] = $val;
                }
                $rows[] = $row;
            }
        } finally {
            $this->ffi->sqlite3_finalize($stmt);
        }

        return $rows;
    }

    /**
     * Execute a SELECT query and return the first row.
     */
    public function selectOne(string $sql): ?array
    {
        $rows = $this->select($sql);
        return $rows[0] ?? null;
    }

    /**
     * Get list of all tables in the ARKAS database.
     */
    public function getTables(): array
    {
        $rows = $this->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name ASC;");
        return array_column($rows, 'name');
    }

    /**
     * Get column structure of a specific table.
     */
    public function getTableColumns(string $table): array
    {
        // Whitelist table name characters
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new InvalidArgumentException("Invalid table name: {$table}");
        }

        return $this->select("PRAGMA table_info('{$table}');");
    }

    /**
     * Count total rows in a table.
     */
    public function getRowCount(string $table): int
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new InvalidArgumentException("Invalid table name: {$table}");
        }

        $row = $this->selectOne("SELECT COUNT(*) as total FROM \"{$table}\";");
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Get a sample of records from a table.
     */
    public function getSampleRecords(string $table, int $limit = 5): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new InvalidArgumentException("Invalid table name: {$table}");
        }

        $limit = max(1, min($limit, 50));
        return $this->select("SELECT * FROM \"{$table}\" LIMIT {$limit};");
    }

    /**
     * Technical verification that the database is strictly READ-ONLY.
     * Executes a write attempt and verifies that SQLite rejects it with SQLITE_READONLY (8).
     */
    public function verifyReadOnly(): array
    {
        if (!$this->connected) {
            $this->connect();
        }

        $testSql = 'CREATE TABLE IF NOT EXISTS _test_arkas_read_only_protection (id INT);';
        $rc = $this->ffi->sqlite3_exec($this->db, $testSql, null, null, null);
        $errCode = $this->ffi->sqlite3_errcode($this->db);
        $errMsg  = $this->ffi->sqlite3_errmsg($this->db);

        if ($rc === self::SQLITE_READONLY || $errCode === self::SQLITE_READONLY) {
            return [
                'status' => 'PROTECTED',
                'is_readonly' => true,
                'error_code' => $errCode,
                'engine_message' => $errMsg,
            ];
        }

        throw new RuntimeException("Peringatan Keamanan Kritis: Write protection gagal! Return code: {$rc}, Message: {$errMsg}");
    }

    /**
     * Get database file path.
     */
    public function getDbPath(): string
    {
        return $this->dbPath;
    }

    /**
     * Close the SQLite connection and release FFI pointers.
     */
    public function close(): void
    {
        if ($this->db !== null && $this->ffi !== null) {
            $this->ffi->sqlite3_close_v2($this->db);
            $this->db = null;
        }

        $this->connected = false;
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * Mask sensitive fields during debug or serialization.
     */
    public function __debugInfo(): array
    {
        return [
            'dbPath' => $this->dbPath,
            'dllPath' => $this->dllPath,
            'connected' => $this->connected,
            'password' => '****** (protected)',
        ];
    }
}
