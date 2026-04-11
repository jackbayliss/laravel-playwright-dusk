<!DOCTYPE html>
<html>
<head><title>Playwright Dusk Test App</title></head>
<body>
    <h1>Welcome</h1>

    @if(session('message'))
        <p id="message">{{ session('message') }}</p>
    @endif

    <a href="/form" id="go-to-form">Fill out form</a>
</body>
</html>
