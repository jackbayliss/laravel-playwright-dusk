<!DOCTYPE html>
<html>
<head><title>Select</title></head>
<body>
    <form method="POST" action="/select-result">
        @csrf
        <select id="colour" name="colour">
            <option value="red">Red</option>
            <option value="green">Green</option>
            <option value="blue">Blue</option>
        </select>
        <button type="submit" id="submit">Submit</button>
    </form>
</body>
</html>
