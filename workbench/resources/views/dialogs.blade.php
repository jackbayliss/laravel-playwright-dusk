<!DOCTYPE html>
<html>
<head><title>Dialogs</title></head>
<body>
    <button type="button" id="alert" onclick="alert('Hello'); document.querySelector('#result').textContent = 'alerted'">Alert</button>
    <button type="button" id="confirm" onclick="document.querySelector('#result').textContent = confirm('Sure?') ? 'confirmed' : 'cancelled'">Confirm</button>
    <button type="button" id="prompt" onclick="document.querySelector('#result').textContent = prompt('Name?') ?? 'no name'">Prompt</button>

    <p id="result"></p>
</body>
</html>
