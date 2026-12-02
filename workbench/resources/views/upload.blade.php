<!DOCTYPE html>
<html>
<head><title>Upload</title></head>
<body>
    <form method="POST" action="/upload-result" enctype="multipart/form-data">
        @csrf
        <input type="file" id="document" name="document">
        <button type="submit" id="submit">Submit</button>
    </form>
</body>
</html>
