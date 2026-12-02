<!DOCTYPE html>
<html lang="bg">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TURITECH - Абонамент</title>
</head>

<body style="margin:0; padding:0; background-color:#f4f4f5; font-family:Arial,Helvetica,sans-serif; color:#18181b;">

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f4f4f5;">
        <tr>
            <td align="center" style="padding:40px 15px;">

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px; background-color:#ffffff; border:1px solid #e4e4e7; border-radius:12px;">

                    <!-- Header -->
                    <tr>
                        <td align="center" style="background-color:#111111; padding:35px 20px; border-radius:12px 12px 0 0;">
                            <div style="font-size:30px; font-weight:bold; letter-spacing:4px; color:#ffffff;">
                                TURITECH
                            </div>
                            <div style="font-size:11px; letter-spacing:3px; color:#a1a1aa; margin-top:8px;">
                                DIGITAL SOLUTIONS
                            </div>
                        </td>
                    </tr>

                    <!-- Content -->
                    <tr>
                        <td style="padding:35px 30px;">

                            <h1 style="font-size:25px; line-height:1.4; text-align:center; margin:0 0 30px; color:#111111;">
                                Абонаментът ви изтича скоро
                            </h1>

                            <p style="font-size:15px; line-height:1.7;">
                                Здравейте, <strong>{{ $customerName }}</strong>!
                            </p>

                            <p style="font-size:15px; line-height:1.7; color:#52525b;">
                                Напомняме ви, че абонаментът за вашата дигитална визитка TURITECH наближава своя край.
                            </p>

                            <!-- Expiration card -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f4f4f5; border:1px solid #e4e4e7; border-radius:10px; margin:28px 0;">
                                <tr>
                                    <td align="center" style="padding:28px 20px;">

                                        <div style="font-size:13px; color:#71717a;">
                                            ОСТАВАЩО ВРЕМЕ
                                        </div>

                                        <div style="font-size:44px; font-weight:bold; color:#111111; margin:12px 0;">
                                            {{ $daysRemaining }} {{ $daysRemaining === 1 ? 'ден' : 'дни' }}
                                        </div>

                                        <div style="border-top:1px solid #d4d4d8; margin:20px 0;"></div>

                                        <div style="font-size:13px; color:#71717a;">
                                            ВАЛИДЕН ДО
                                        </div>

                                        <div style="font-size:20px; font-weight:bold; color:#111111; margin-top:10px;">
                                            {{ $expirationDate }}
                                        </div>

                                    </td>
                                </tr>
                            </table>

                            <p style="font-size:15px; line-height:1.7; color:#52525b;">
                                За да продължите да използвате вашата дигитална визитка без прекъсване, подновете абонамента си преди крайната дата.
                            </p>

                            <h2 style="font-size:18px; margin-top:28px; color:#111111;">
                                Как да подновите?
                            </h2>

                            <p style="font-size:15px; line-height:1.7; color:#52525b;">
                                Свържете се с екипа на TURITECH за съдействие и информация относно подновяването на вашия абонамент.
                            </p>

                            <!-- Important notice -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#fafafa; border-left:4px solid #111111; margin:25px 0;">
                                <tr>
                                    <td style="padding:18px; font-size:13px; line-height:1.7; color:#52525b;">
                                        <strong style="color:#111111;">Важно:</strong><br>
                                        При изтичане на абонамента публичната ви дигитална визитка ще стане недостъпна. Вашите данни ще останат запазени, а достъпът ще бъде възстановен след подновяване.
                                    </td>
                                </tr>
                            </table>

                            <p style="font-size:15px; line-height:1.7;">
                                Благодарим ви, че избрахте TURITECH!
                            </p>

                            <p style="font-size:15px; line-height:1.7; margin-top:25px;">
                                Поздрави,<br>
                                <strong>Екипът на TURITECH</strong>
                            </p>

                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td align="center" style="background-color:#fafafa; border-top:1px solid #e4e4e7; padding:25px 15px; border-radius:0 0 12px 12px;">
                            <p style="font-size:12px; color:#71717a; margin:0 0 8px;">
                                &copy; {{ date('Y') }} TURITECH. Всички права запазени.
                            </p>
                            <p style="font-size:11px; color:#a1a1aa; margin:0;">
                                Това е автоматично системно известие.
                            </p>
                        </td>
                    </tr>

                </table>

            </td>
        </tr>
    </table>

</body>

</html>