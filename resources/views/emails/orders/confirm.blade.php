<!doctype html>
<html>
  <body style="font-family: Arial, sans-serif;">
    <h2>Потвърди поръчката си</h2>
    <p>Поръчка #{{ $order->id }} е създадена и чака потвърждение.</p>

    <p>
      <a href="{{ $confirmUrl }}"
         style="display:inline-block;padding:12px 18px;background:#0ea5e9;color:#fff;text-decoration:none;border-radius:10px;">
        Потвърди поръчката
      </a>
    </p>

    <p style="color:#666;font-size:12px;">
      Ако не си правил/а тази поръчка – игнорирай email-а.
    </p>
  </body>
</html>
