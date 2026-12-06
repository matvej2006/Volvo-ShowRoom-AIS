<?php
require_once __DIR__ . '/config/auth.php';
?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 — Страница не найдена | VolvoCarsBy</title>
    <link rel="stylesheet" href="/Volvo_Showroom/assets/css/style.css">
    <link rel="stylesheet" href="/Volvo_Showroom/assets/css/403_404_style.css">
</head>

<body>

    <header class="error-logo" id="header">
        <div class="container">
            <nav class="nav">
                <a href="/Volvo_Showroom/index.php"><img src="/Volvo_Showroom/assets/images/volvo_new_logo-freelogovectors.net_.png" alt="" class="nav-logo"></a>
            </nav>
        </div>
    </header>

    <div class="error-page">
        <div class="error-glass">
            <div class="error-code">404</div>
            <div class="error-icon">
                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="12" cy="12" r="10" />
                    <path d="M16 16s-1.5-2-4-2-4 2-4 2" />
                    <line x1="9" y1="9" x2="9.01" y2="9" stroke-width="3" stroke-linecap="round" />
                    <line x1="15" y1="9" x2="15.01" y2="9" stroke-width="3" stroke-linecap="round" />
                </svg>
            </div>
            <h1 class="error-title">Страница <strong>не найдена</strong></h1>
            <p class="error-text">Запрашиваемая страница не существует или была перемещена. Вернитесь на главную или выберите нужный раздел.</p>
            <div class="error-actions">
                <button onclick="location.href='/Volvo_Showroom/index.php'" class="btn btn-primary">На главную</button>
                <button onclick="history.back()" class="btn btn-outline">Назад</button>
            </div>
        </div>
    </div>

</body>

</html>