<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Восстановление пароля</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f4f4f4;
        }

        .container {
            background-color: #ffffff;
            border-radius: 8px;
            padding: 40px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: #2c3e50;
            margin: 0;
            font-size: 24px;
        }

        .content {
            margin-bottom: 30px;
        }

        .content p {
            margin-bottom: 15px;
            color: #555;
        }

        .button-container {
            text-align: center;
            margin: 30px 0;
        }

        .button {
            display: inline-block;
            padding: 12px 30px;
            background-color: #3498db;
            color: #ffffff;
            text-decoration: none;
            border-radius: 5px;
            font-weight: 600;
            transition: background-color 0.3s;
        }

        .button:hover {
            background-color: #2980b9;
        }

        .token-info {
            background-color: #f8f9fa;
            border-left: 4px solid #3498db;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }

        .token-info p {
            margin: 5px 0;
            font-size: 14px;
            color: #666;
        }

        .footer {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
            text-align: center;
            font-size: 12px;
            color: #999;
        }

        .warning {
            background-color: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }

        .warning p {
            margin: 5px 0;
            color: #856404;
            font-size: 14px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>Восстановление пароля</h1>
        </div>

        <div class="content">
            <p>Здравствуйте!</p>

            <p>Вы получили это письмо, потому что был запрошен сброс пароля для вашей учетной записи.</p>

            <p>Для восстановления пароля перейдите по ссылке ниже или используйте токен:</p>

            <div class="button-container">
                <a href="{{ $url }}?token={{ $token }}&email={{ urlencode($user->email) }}"
                    class="button">
                    Восстановить пароль
                </a>
            </div>

            <div class="warning">
                <p><strong>Важно:</strong></p>
                <p>Если вы не запрашивали восстановление пароля, просто проигнорируйте это письмо. Токен действителен в
                    течение 60 минут.</p>
            </div>
        </div>

        <div class="footer">
            <p>Это автоматическое письмо, пожалуйста, не отвечайте на него.</p>
            <p>&copy; {{ date('Y') }} Все права защищены.</p>
        </div>
    </div>
</body>

</html>
