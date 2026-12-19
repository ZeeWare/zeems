<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Redirecting…</title>
    <meta name="robots" content="noindex">
    <link rel="canonical" href="{{ $url }}">
    <meta http-equiv="refresh" content="0; url={{ $url }}">
</head>
<body>
    <p><a href="{{ $url }}">{{ $url }}</a></p>
    <script>location.replace(@js($url));</script>
</body>
</html>
