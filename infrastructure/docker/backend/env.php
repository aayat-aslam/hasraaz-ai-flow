<?php

// Creates the .env files if they are missing, and fills in what must not be
// empty. A value that is set is never changed.

function value(string $file, string $key): string
{
    preg_match("/^{$key}=(.*)$/m", file_get_contents($file), $match);

    return trim($match[1] ?? '', " \t\r\"'");
}

function fill(string $file, string $key, string $value): void
{
    if (value($file, $key) !== '') {
        return;
    }

    $line = "{$key}={$value}";

    $content = preg_replace_callback(
        "/^{$key}=.*$/m",
        fn () => $line,
        file_get_contents($file),
        count: $found
    );

    if (! $found) {
        $content = rtrim($content)."\n{$line}\n";
    }

    file_put_contents($file, $content);

    echo "Set {$key} in {$file}\n";
}

$backend = '/app/.env';
$frontend = '/frontend/.env';

if (! file_exists($backend)) {
    copy('/app/.env.example', $backend);
    echo "Created {$backend}\n";
}

fill($backend, 'APP_KEY', 'base64:'.base64_encode(random_bytes(32)));
fill($backend, 'JWT_SECRET', bin2hex(random_bytes(32)));
fill($backend, 'DB_PASSWORD', '"'.addcslashes(getenv('POSTGRES_PASSWORD'), '"\\$').'"');
fill($backend, 'REVERB_APP_ID', (string) random_int(100000, 999999));
fill($backend, 'REVERB_APP_KEY', bin2hex(random_bytes(10)));
fill($backend, 'REVERB_APP_SECRET', bin2hex(random_bytes(20)));

if (! file_exists($frontend)) {
    file_put_contents($frontend, str_replace(
        'VITE_BROADCAST_DRIVER=none',
        'VITE_BROADCAST_DRIVER=reverb',
        file_get_contents('/frontend/.env.example')
    ));
    echo "Created {$frontend}\n";

    fill($frontend, 'VITE_REVERB_APP_KEY', value($backend, 'REVERB_APP_KEY'));
}
