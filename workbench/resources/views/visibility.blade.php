<!DOCTYPE html>
<html>
<head><title>Visibility</title></head>
<body>
    <p id="shown">Shown</p>

    {{-- Collapsed like an accordion, so the paragraph has a size but is clipped out of view. --}}
    <div style="height: 0; overflow: hidden;">
        <p id="clipped">Clipped</p>
    </div>

    <div style="opacity: 0;">
        <p id="transparent">Transparent</p>
    </div>

    <button type="button" id="reveal" onclick="document.querySelector('#clipped').parentElement.style.height = 'auto'">Reveal clipped text</button>
</body>
</html>
