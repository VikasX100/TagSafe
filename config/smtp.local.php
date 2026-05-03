<?php
declare(strict_types=1);

// Local SMTP config for OTP emails (development-friendly).
// Fill these values with your SMTP provider credentials.
// Example Gmail SMTP:
// host = smtp.gmail.com, port = 587, secure = tls
// username = your full Gmail address
// password = your 16-char Google App Password (not Gmail login password)

return [
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'secure' => 'tls', // tls | ssl | none
    'username' => 'your_email@example.com',
    'password' => 'YOUR_SMTP_APP_PASSWORD',
    'from_address' => 'your_email@example.com',
    'from_name' => 'TagSafe',
];
