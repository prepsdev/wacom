<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Wacom Signature Form</title>
    <script src="{{ asset('js/q.js') }}" charset="UTF-8"></script>
    <script src="{{ asset('js/wgssStuSdk.js') }}" charset="UTF-8"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <div id="app"></div>
</body>

</html>
