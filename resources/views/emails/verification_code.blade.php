<!doctype html>
<html lang="en">
<body style="font-family:Arial,sans-serif;line-height:1.6;color:#262522;background:#f5f5f5;padding:24px">
    <main style="max-width:560px;margin:auto;background:#fff;padding:32px;border-radius:12px">
        <h1 style="font-size:24px">{{ $brand }}</h1>
        <p>{{ filled($name) ? 'Hello '.$name.',' : 'Hello,' }}</p>
        <p>Use this code to complete your {{ $purpose }} verification:</p>
        <p style="font-size:32px;font-weight:bold;letter-spacing:6px">{{ $code }}</p>
        <p>This code expires in 10 minutes. Do not share it with anyone.</p>
        <p>If you did not request this code, you can ignore this email.</p>
        <p>Regards,<br>{{ $brand }}</p>
        <small>© {{ now()->year }} {{ $brand }}. All rights reserved.</small>
    </main>
</body>
</html>
