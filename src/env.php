<?php
declare(strict_types=1);

/** Legge un semplice file .env senza dipendenze esterne. */
function sid_env_unescape(string $value): string
{
    $out = '';
    $length = strlen($value);
    for ($i = 0; $i < $length; $i++) {
        if ($value[$i] !== '\\' || $i + 1 >= $length) {
            $out .= $value[$i];
            continue;
        }
        $next = $value[++$i];
        $out .= match ($next) {
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            '"' => '"',
            '\\' => '\\',
            default => '\\' . $next,
        };
    }
    return $out;
}

function sid_env_file_read(string $path): array
{
    if (!is_file($path)) return [];

    $values = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException("Impossibile leggere $path.");
    }

    foreach ($lines as $i => $line) {
        if ($i === 0) $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (str_starts_with($line, 'export ')) $line = ltrim(substr($line, 7));

        $pos = strpos($line, '=');
        if ($pos === false) continue;
        $key = trim(substr($line, 0, $pos));
        if (!preg_match('/^[A-Z_][A-Z0-9_]*$/i', $key)) continue;

        $raw = trim(substr($line, $pos + 1));
        if (strlen($raw) >= 2 && $raw[0] === '"' && $raw[strlen($raw) - 1] === '"') {
            $raw = substr($raw, 1, -1);
            $raw = sid_env_unescape($raw);
        } elseif (strlen($raw) >= 2 && $raw[0] === "'" && $raw[strlen($raw) - 1] === "'") {
            $raw = substr($raw, 1, -1);
        } else {
            $raw = preg_replace('/\s+#.*$/', '', $raw) ?? $raw;
        }
        $values[$key] = $raw;
    }
    return $values;
}

function sid_env_value(array $fileValues, string $key, ?string $default = null): ?string
{
    $system = getenv($key);
    return $system !== false ? $system : ($fileValues[$key] ?? $default);
}

function sid_env_quote(string $value): string
{
    return '"' . str_replace(
        ['\\', '"', "\n", "\r", "\t"],
        ['\\\\', '\\"', '\\n', '\\r', '\\t'],
        $value
    ) . '"';
}

/** Salva tutte le chiavi indicate nel file .env con lock esclusivo. */
function sid_env_file_write(string $path, array $values): void
{
    $lines = [
        '# Generato dalla pagina Settings di SIDEREAL.',
        '# Contiene segreti: non aggiungere questo file al controllo versione.',
    ];
    foreach ($values as $key => $value) {
        if (!preg_match('/^[A-Z_][A-Z0-9_]*$/i', (string)$key)) {
            throw new InvalidArgumentException("Chiave .env non valida: $key");
        }
        $lines[] = $key . '=' . sid_env_quote((string)$value);
    }
    $contents = implode(PHP_EOL, $lines) . PHP_EOL;
    if (file_put_contents($path, $contents, LOCK_EX) === false) {
        throw new RuntimeException('Impossibile salvare il file .env.');
    }
    @chmod($path, 0600);
}
