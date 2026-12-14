<?php

// Keep the established public checks; never log response bodies, cookies or secrets.
// Base URL: first argument, then SMOKE_BASE_URL, then the staging default.
// SMOKE_EXPECT_MAINTENANCE=true (production KEEP_DOWN): every page must answer 503;
// with MAINTENANCE_SECRET set, the bypass cookie must then give 200.
$base = rtrim($argv[1] ?? (getenv('SMOKE_BASE_URL') ?: 'https://ebtest.dekor26.hu'), '/');
if (!preg_match('~^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?$~D', $base)) {
    fwrite(STDERR, "Invalid smoke base URL.\n");
    exit(1);
}
$maintenance = getenv('SMOKE_EXPECT_MAINTENANCE') === 'true';
$secret = (string) getenv('MAINTENANCE_SECRET');
$paths = ['/', '/contact', '/login'];

$request = static function (string $url, ?string $cookieJar = null): array {
    $handle = curl_init($url);
    $options = [
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_WRITEFUNCTION => static fn ($curl, $body) => strlen($body),
    ];
    if ($cookieJar !== null) {
        $options[CURLOPT_COOKIEFILE] = $cookieJar;
        $options[CURLOPT_COOKIEJAR] = $cookieJar;
    }
    curl_setopt_array($handle, $options);
    $success = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);

    return [$success !== false, $status];
};

$expect = static function (string $label, int $expected, callable $send): void {
    $status = 0;
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        [$ok, $status] = $send();
        if ($ok && $status === $expected) {
            echo "Verified $label (HTTP $status).\n";

            return;
        }
        if ($attempt < 3) {
            sleep(5);
        }
    }
    fwrite(STDERR, "Smoke check failed for $label (HTTP $status, expected $expected). Inspect the server logs.\n");
    exit(1);
};

foreach ($paths as $path) {
    $expect($path, $maintenance ? 503 : 200, static fn () => $request($base.$path));
}

if ($maintenance && $secret !== '') {
    if (!preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $secret)) {
        fwrite(STDERR, "Invalid maintenance secret (not printed).\n");
        exit(1);
    }
    $jar = tempnam(sys_get_temp_dir(), 'smoke');
    try {
        // The secret URL sets the bypass cookie and redirects; the label hides the secret.
        $expect('maintenance bypass link', 302, static fn () => $request($base.'/'.$secret, $jar));
        foreach ($paths as $path) {
            $expect("$path with bypass cookie", 200, static fn () => $request($base.$path, $jar));
        }
    } finally {
        @unlink($jar);
    }
}
