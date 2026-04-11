<!DOCTYPE html>
<html>
<head><title>Form</title></head>
<body>
    <h1>Say Hello</h1>

    <form method="POST" action="/form">
        @csrf
        <label for="name">Your name</label>
        <input type="text" id="name" name="name" placeholder="Enter your name">
        <button type="submit" id="submit">Submit</button>
    </form>
</body>
</html>
