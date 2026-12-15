<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f9f8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>TillSync — Financial clarity for your business</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app" data-business-id="{{ $business->id }}" data-business-name="{{ $business->name }}" data-user-name="{{ $user->name }}" data-user-role="{{ $business->pivot->role }}" data-csrf-token="{{ csrf_token() }}"></div>
</body>
</html>
