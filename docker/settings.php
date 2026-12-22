<?php

declare(strict_types=1);

use Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

// Compose resolves variables before the first .env exists. Bootstrap both
// images from files so a clean checkout needs only one compose up.
$contents = file_get_contents('.env');
$settings = Dotenv::parse($contents);
foreach (['DB_PASSWORD' => '/run/filedrop/mysql', 'RABBITMQ_PASSWORD' => '/run/broker/rabbitmq'] as $name => $file) {
    $password = $settings[$name] ?? '';
    if ($password === '') {
        $password = bin2hex(random_bytes(24));
        $contents = preg_replace("/^{$name}=.*$/m", '', $contents);
        $contents = rtrim($contents)."\n{$name}={$password}\n";
    }

    file_put_contents($file, $password);
}

if (! is_file('/run/filedrop/root')) {
    file_put_contents('/run/filedrop/root', bin2hex(random_bytes(32)));
}

if ($contents !== file_get_contents('.env')) {
    file_put_contents('.env', $contents);
}
