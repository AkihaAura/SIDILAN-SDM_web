<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>503 - Pemeliharaan Sistem | SIDILAN-SDM</title>
</head>
<body>
    <h1>503 — Sistem Sedang Dalam Pemeliharaan</h1>
    <p>
        {{ $exception?->getMessage() && strcasecmp($exception->getMessage(), 'Service Unavailable') !== 0
            ? $exception->getMessage()
            : 'SIDILAN-SDM sedang dalam jadwal pemeliharaan sistem. Silakan coba beberapa saat lagi.' }}
    </p>
</body>
</html>
